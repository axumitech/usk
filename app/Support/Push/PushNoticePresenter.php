<?php

namespace App\Support\Push;

use App\Notifications\AcademicAssessmentNotice;
use App\Notifications\AcademicEnrollmentChanged;
use App\Notifications\AcademicScheduleNotice;
use App\Notifications\AdmissionStatusNotice;
use App\Notifications\EnrollmentDocumentReplacement;
use App\Notifications\EnrollmentDocumentReviewed;
use App\Notifications\FinancialOperationNotice;
use App\Notifications\LearningContentNotice;
use App\Notifications\OfficialDocumentNotice;
use App\Notifications\OfficialResultNotice;
use App\Notifications\PromotionMessage;
use App\Notifications\StaffActionNotice;
use App\Notifications\StudentAdmissionActivated;
use App\Notifications\StudentAppointmentNotice;
use App\Notifications\StudentRequestAnswered;
use App\Notifications\TeacherAnnouncementNotice;

/**
 * Texte court d'une notification push, aligné sur les libellés de la cloche
 * (resources/js/components/notifications/noticePresentation.ts).
 *
 * Le contenu transite par les services push des navigateurs (Google, Mozilla, Apple) :
 * seuls un titre et une référence lisible y figurent, jamais un montant ni un identifiant technique.
 */
final class PushNoticePresenter
{
    private const ASSESSMENT = ['published' => 'Évaluation publiée', 'received' => 'Travail reçu', 'cancelled' => 'Évaluation annulée', 'feedback' => 'Correction disponible'];

    private const SCHEDULE = ['published' => 'Nouvelle séance publiée', 'changed' => 'Séance modifiée', 'cancelled' => 'Séance annulée',
        'rescheduled' => 'Séance reportée', 'absence_submitted' => 'Justification reçue', 'absence_accepted' => 'Justification acceptée',
        'absence_refused' => 'Justification refusée', 'absence_correction' => 'Justification à compléter', 'absence_in_review' => 'Justification en examen'];

    private const OFFICIAL_DOCUMENT = ['received' => 'Demande documentaire reçue', 'correction' => 'Demande documentaire à compléter',
        'refused' => 'Demande documentaire refusée', 'approved' => 'Demande documentaire approuvée', 'issued' => 'Document émis',
        'deliver' => 'Remise confirmée', 'revoke' => 'Document révoqué'];

    private const FINANCE = ['confirmed' => 'Votre versement a été confirmé', 'cancelled' => 'Une écriture de paiement a été annulée',
        'proof_rejected' => 'Votre justificatif de paiement a été refusé', 'refund_executed' => 'Un remboursement a été enregistré comme exécuté'];

    private const APPOINTMENT = ['appointment_confirmed' => 'Votre rendez-vous est confirmé', 'appointment_rescheduled' => 'Votre rendez-vous a été déplacé',
        'appointment_cancelled' => 'Votre rendez-vous a été annulé'];

    private const VERDICT = ['accepted' => 'Votre pièce a été acceptée', 'rejected' => 'Votre pièce a été refusée', 'correction_requested' => 'Une pièce est à corriger'];

    /** @return array{title: string, body: string}|null null : type de notification sans page d'ouverture, rien n'est poussé. */
    public function present(string $type, array $data): ?array
    {
        $status = (string) ($data['status'] ?? '');
        $title = match ($type) {
            TeacherAnnouncementNotice::class, PromotionMessage::class => $data['title'] ?? 'Nouvelle annonce de votre enseignant',
            StaffActionNotice::class => $data['title'] ?? 'Une intervention est attendue',
            AdmissionStatusNotice::class => $status === 'rejected' ? 'Une décision a été prise sur votre candidature' : 'Votre candidature a été mise à jour',
            StudentRequestAnswered::class => 'L’administration a répondu à votre demande',
            StudentAppointmentNotice::class => self::APPOINTMENT[$status] ?? 'Votre demande de scolarité a été mise à jour',
            OfficialDocumentNotice::class => self::OFFICIAL_DOCUMENT[$status] ?? 'Suivi documentaire',
            OfficialResultNotice::class => $status === 'appeal_decided' ? 'Votre recours a reçu une décision' : 'Résultats officiels publiés',
            AcademicAssessmentNotice::class => self::ASSESSMENT[$status] ?? 'Suivi d’évaluation',
            LearningContentNotice::class => 'Nouvelle ressource pédagogique',
            AcademicScheduleNotice::class => self::SCHEDULE[$status] ?? 'Planification mise à jour',
            FinancialOperationNotice::class => self::FINANCE[$status] ?? 'Votre situation financière a été mise à jour',
            AcademicEnrollmentChanged::class => $status === 'confirmed' ? 'Votre inscription académique est confirmée' : 'Votre situation administrative a été mise à jour',
            StudentAdmissionActivated::class => 'Bienvenue dans votre espace étudiant',
            EnrollmentDocumentReviewed::class => self::VERDICT[$data['verdict'] ?? ''] ?? 'Votre justificatif a été examiné',
            EnrollmentDocumentReplacement::class => 'Une pièce à réexaminer',
            default => null,
        };
        if ($title === null) {
            return null;
        }

        $body = array_filter([
            $type === EnrollmentDocumentReplacement::class ? ($data['student_name'] ?? null) : null,
            $this->reference($data),
            in_array($type, [TeacherAnnouncementNotice::class, PromotionMessage::class, StaffActionNotice::class], true) ? ($data['comment'] ?? null) : null,
        ], fn ($part) => is_string($part) && trim($part) !== '');

        $text = trim(strip_tags(implode(' — ', $body)));

        return [
            'title' => mb_strimwidth(trim(strip_tags((string) $title)), 0, 120, '…'),
            // Whasend refuse un corps vide (422) : la notification serait perdue.
            'body' => $text === '' ? 'Ouvrez USK pour voir le détail.' : mb_strimwidth($text, 0, 240, '…'),
        ];
    }

    /** Jamais d'identifiant technique (UUID) dans une notification. */
    private function reference(array $data): ?string
    {
        $reference = $data['reference'] ?? null;
        if (! is_string($reference) || preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-/i', $reference)) {
            return null;
        }

        return $reference;
    }
}
