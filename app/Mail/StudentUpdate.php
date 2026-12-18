<?php

namespace App\Mail;

use App\Models\Student\AcademicEnrollment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** E-mail à l'étudiant aux trois moments où il doit agir ou est attendu : justificatif rejeté, inscription confirmée, résultats publiés. */
class StudentUpdate extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public AcademicEnrollment $entry, public string $kind, public array $context = []) {}

    /** Envoi après validation de la transaction ; un échec d'envoi est journalisé et ne bloque jamais la décision. */
    public static function dispatch(AcademicEnrollment $entry, string $kind, array $context = []): void
    {
        DB::afterCommit(function () use ($entry, $kind, $context) {
            $email = $entry->profile?->user?->email;
            if (! $email) {
                return;
            }
            try {
                Mail::to($email)->send(new self($entry, $kind, $context));
            } catch (Throwable $error) {
                Log::error('Échec d’envoi de l’e-mail étudiant', ['academic_enrollment_id' => $entry->id, 'kind' => $kind, 'error' => $error->getMessage()]);
            }
        });
    }

    private function wording(): array
    {
        $year = $this->entry->academicYear?->title;

        return match ($this->kind) {
            'proof_rejected' => ['Votre justificatif de paiement n’a pas été accepté', 'Un justificatif est à renvoyer.',
                'La comptabilité a examiné votre justificatif de paiement et ne peut pas le valider. Le motif est indiqué ci-dessous. Envoyez un nouveau justificatif lisible depuis votre espace.',
                'Renvoyer un justificatif', '/app/dashboard/student/fees', 'Vos versements',
                'Votre paiement n’est compté qu’après validation du justificatif. En cas de doute, présentez-vous au service financier avec votre bordereau.', 'Le service financier'],
            'enrollment_confirmed' => ['Votre inscription est confirmée', 'Votre inscription est confirmée.',
                'Votre paiement a été validé : votre inscription'.($year ? " pour l’année {$year}" : '').' est confirmée. Vous avez maintenant accès à vos cours, à votre horaire et à vos documents.',
                'Accéder à mon espace étudiant', '/app/dashboard/student', 'La suite',
                'Le reste des frais se paie selon l’échéancier affiché dans votre espace, rubrique Finances.', 'Le service des inscriptions'],
            'results_published' => ['Vos résultats sont publiés', 'Vos résultats sont disponibles.',
                'Le jury a délibéré et le doyen a publié les résultats. Consultez vos notes et la décision du jury dans votre espace.',
                'Voir mes résultats', '/app/dashboard/student/results', 'En cas de désaccord',
                'Vous pouvez introduire un recours depuis votre espace, pendant le délai indiqué à côté de vos résultats.', 'Le secrétariat académique'],
        };
    }

    public function envelope(): Envelope
    {
        return new Envelope(from: new Address(config('mail.from.address'), 'Université Simon Kimbangu'), subject: 'USK — '.$this->wording()[0]);
    }

    public function content(): Content
    {
        [$subject, $heading, $paragraph, $label, $path, $noticeTitle, $notice, $signature] = $this->wording();
        $details = array_filter([
            'Formation' => $this->entry->level?->title,
            'Année académique' => $this->entry->academicYear?->title,
        ]) + $this->context;

        return new Content(view: 'emails.transactional', text: 'emails.transactional-text', with: [
            'preheader' => $subject, 'eyebrow' => 'VOTRE ESPACE ÉTUDIANT', 'heading' => $heading,
            'recipientName' => TransactionalEmail::recipientName($this->entry->profile?->user ?? (object) []),
            'paragraphs' => [$paragraph], 'details' => $details,
            'actionUrl' => url($path), 'actionLabel' => $label,
            'noticeTitle' => $noticeTitle, 'notice' => $notice, 'signature' => $signature,
        ]);
    }
}
