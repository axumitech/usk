<?php

namespace App\Modules\Enrollment\Application\UseCases;

use App\Mail\EnrollmentReviewUpdated;
use App\Models\Enrollment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

final class NotifyEnrollmentReview
{
    public function afterCommit(int $id, string $kind, array $remarks = []): void
    {
        DB::afterCommit(function () use ($id, $kind, $remarks) {
            $enrollment = Enrollment::with(['student', 'level'])->find($id);
            if (! $enrollment?->student) {
                return;
            }
            if ($kind === 'rejected') {
                $enrollment->student->notify(new \App\Notifications\AdmissionStatusNotice([
                    'enrollment_id' => $enrollment->id, 'reference' => $enrollment->reference, 'status' => $kind,
                    'comment' => $remarks['Motif de la décision'] ?? null,
                ]));
            }
            // Mis en file : le worker journalise « email_sent » ou « email_failed » (RecordsEnrollmentDelivery).
            try {
                Mail::to($enrollment->student->email)->send(new EnrollmentReviewUpdated($enrollment, $kind, $remarks));
            } catch (\Throwable $exception) {
                Log::error('Échec de notification du dossier', ['enrollment_id' => $id, 'kind' => $kind]);
                $enrollment->events()->create(['event' => 'email_failed', 'payload' => ['notification' => $kind], 'occurred_at' => now()]);
            }
        });
    }
}
