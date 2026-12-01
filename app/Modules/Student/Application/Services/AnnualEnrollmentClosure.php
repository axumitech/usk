<?php

namespace App\Modules\Student\Application\Services;

use App\Models\Enrollment;
use App\Models\Student\AcademicDeliberation;
use App\Models\Student\AcademicEnrollment;
use App\Models\Student\StudentPayment;
use App\Models\Student\StudentPaymentProof;

/** What still prevents an academic year from being closed, with the place where each situation is handled. */
final class AnnualEnrollmentClosure
{
    private const SAMPLES = 5;

    public function report(int $yearId): array
    {
        $query = AcademicEnrollment::where('academic_year_id', $yearId);
        $statuses = (clone $query)->selectRaw('enrollment_status, COUNT(*) as total')->groupBy('enrollment_status')->pluck('total', 'enrollment_status');
        $unresolved = $statuses->except(['completed', 'cancelled', 'transferred', 'withdrawn'])->sum();
        $blockers = $this->blockers($yearId);

        return [
            'total' => (int) $statuses->sum(), 'statuses' => $statuses, 'unresolved' => (int) $unresolved,
            'without_curriculum' => (clone $query)->whereNull('curriculum_version_id')->count(),
            'without_group' => (clone $query)->whereNull('class_id')->count(),
            'drafts' => Enrollment::where('academic_year_id', $yearId)->where('status', 'draft')->count(),
            // Admitted candidates who never enrolled: a final decision exists, so it informs without blocking.
            'not_enrolled' => Enrollment::where('academic_year_id', $yearId)->where('status', 'validated')->whereDoesntHave('academicEnrollment')->count(),
            'blockers' => $blockers,
            'can_close' => $blockers === [],
        ];
    }

    /** @return list<array{key: string, label: string, count: int, action: string, samples: list<string>, url: string}> */
    private function blockers(int $yearId): array
    {
        $blockers = [];
        $add = function (string $key, $query, string $label, string $action, callable $name, string $url) use (&$blockers) {
            $count = (clone $query)->count();
            if ($count > 0) {
                $blockers[] = compact('key', 'label', 'count', 'action') + [
                    'samples' => $query->limit(self::SAMPLES)->get()->map($name)->filter()->values()->all(), 'url' => $url,
                ];
            }
        };
        $student = fn (AcademicEnrollment $entry) => trim($entry->profile->user->full_name.' '.($entry->profile->matricule ?? $entry->matricule));
        $applications = Enrollment::where('academic_year_id', $yearId)->orderBy('id');
        $inYear = fn ($entry) => $entry->where('academic_year_id', $yearId);

        $add('applications_submitted', (clone $applications)->where('status', 'submitted'), 'candidature(s) transmise(s) et non examinée(s)',
            'Examinez puis décidez, ou demandez au candidat de retirer son dossier.', fn ($entry) => $entry->reference,
            route('dashboard.admin.enrollments.index', ['status' => 'submitted', 'year_id' => $yearId], false));
        $add('applications_pending', (clone $applications)->where('status', 'pending'), 'candidature(s) en analyse sans décision',
            'Enregistrez l’admission ou le refus motivé.', fn ($entry) => $entry->reference,
            route('dashboard.admin.enrollments.index', ['status' => 'pending', 'year_id' => $yearId], false));
        $add('enrollments', AcademicEnrollment::with('profile.user')->where('academic_year_id', $yearId)
            ->whereNotIn('enrollment_status', ['completed', 'cancelled', 'transferred', 'withdrawn'])->orderBy('id'),
            'inscription(s) annuelle(s) sans issue administrative', 'Terminez, transférez, retirez ou annulez chaque inscription avec son motif.', $student,
            route('dashboard.admin.student-academic.administration', ['year' => $yearId], false));
        $add('payment_proofs', StudentPaymentProof::with('enrollment.profile.user')->where('status', 'pending')->whereHas('enrollment', $inYear)->orderBy('id'),
            'justificatif(s) de paiement à vérifier', 'Acceptez ou refusez chaque justificatif.', fn ($proof) => $proof->reference,
            route('dashboard.admin.finance.proofs.index', [], false));
        $add('payments', StudentPayment::where('status', 'pending')->whereHas('enrollment', $inYear)->orderBy('id'),
            'versement(s) en attente de confirmation', 'Confirmez ou annulez chaque versement.', fn ($payment) => $payment->reference,
            route('dashboard.admin.finance.confirmations', [], false));
        $add('deliberations', AcademicDeliberation::whereNotIn('state', ['published', 'abandoned'])
            ->whereHas('rule.version', $inYear)->orderBy('id'),
            'délibération(s) non publiée(s)', 'Publiez ou abandonnez la session du jury.', fn ($run) => $run->context['program'] ?? null,
            route('dashboard.admin.results.index', [], false));

        return $blockers;
    }
}
