<?php

namespace App\Modules\Assessment\Application;

use App\Models\Student\AcademicAssessment;
use App\Models\Student\AcademicResource;
use App\Models\Student\AcademicSession;
use App\Modules\Student\Application\Services\Audit;
use Illuminate\Validation\ValidationException;

/** Keeps an in-person assessment on the slot that really takes place. */
final class AssessmentSessions
{
    /** The slot was moved: its assessments that are not finished follow it. */
    public function moved(AcademicSession $from, AcademicSession $to, ?int $actor, string $reason): void
    {
        $this->linked($from)->get()->each(fn (AcademicAssessment $assessment) => $this->attach($assessment, $from, $to, $actor, $reason));
    }

    /** The published slot itself changed: the window shown to the students follows it. */
    public function retimed(AcademicSession $session, ?int $actor, string $reason): void
    {
        $this->linked($session)->get()->each(function (AcademicAssessment $assessment) use ($session, $actor, $reason) {
            if (! $assessment->resource->opens_at?->equalTo($session->starts_at) || ! $assessment->resource->closes_at?->equalTo($session->ends_at)) {
                $this->attach($assessment, $session, $session, $actor, $reason);
            }
        });
    }

    /** A slot that carries a published assessment is postponed, or the assessment is cancelled first. */
    public function assertCancellable(AcademicSession $session): void
    {
        $title = $this->linked($session)->where('state', 'published')->first()?->resource->title;
        if ($title !== null) {
            throw ValidationException::withMessages(['action' => 'L’évaluation « '.$title.' » se tient sur ce créneau : reportez la séance, ou annulez d’abord l’évaluation.']);
        }
    }

    /** Assessments left on a cancelled slot before this rule existed join its successor. */
    public function current(AcademicAssessment $assessment, AcademicResource $resource, ?int $actor): ?AcademicSession
    {
        $session = $resource->session()->sharedLock()->first();
        $latest = $session;
        while ($latest?->cancelled_at && ($next = $latest->successor()->first())) {
            $latest = $next;
        }
        if ($latest && ! $latest->is($session) && $assessment->modality === 'in_person' && ! $latest->cancelled_at) {
            $this->attach($assessment->setRelation('resource', $resource), $session, $latest, $actor, 'Rattachement au créneau de report.');

            return $latest;
        }

        return $session;
    }

    private function linked(AcademicSession $session)
    {
        return AcademicAssessment::with('resource')->where('modality', 'in_person')->whereIn('state', ['draft', 'published'])
            ->whereHas('resource', fn ($resource) => $resource->where('academic_session_id', $session->id))->orderBy('id')->lockForUpdate();
    }

    private function attach(AcademicAssessment $assessment, AcademicSession $from, AcademicSession $to, ?int $actor, string $reason): void
    {
        $assessment->resource->update(['academic_session_id' => $to->id, 'opens_at' => $to->starts_at, 'closes_at' => $to->ends_at]);
        $values = ['revision' => $assessment->revision + 1];
        if ($assessment->state === 'draft' && $assessment->scheduled_publish_at && $assessment->scheduled_publish_at->gte($to->starts_at)) {
            $values += ['scheduled_publish_error' => 'Le créneau a été avancé avant la date de publication programmée : choisissez une nouvelle date.'];
        }
        $assessment->update($values);
        Audit::record($actor, 'assessment_session_moved', $assessment, $reason, [
            'from_session' => $from->id, 'to_session' => $to->id, 'opens_at' => $to->starts_at->toISOString(), 'closes_at' => $to->ends_at->toISOString(),
        ]);
    }
}
