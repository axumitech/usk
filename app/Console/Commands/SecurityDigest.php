<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Rapport quotidien de sécurité (lot C) : ce qui s'est passé en 24 h, envoyé hors du serveur. */
final class SecurityDigest extends Command
{
    protected $signature = 'usk:security-digest {--hours=24 : Période couverte}';

    protected $description = 'Résumer les événements de sécurité de la période et l’envoyer à l’équipe de sécurité.';

    public function handle(): int
    {
        $hours = max(1, (int) $this->option('hours'));
        $since = now()->subHours($hours);
        $events = fn () => DB::table('security_events')->where('security_events.created_at', '>=', $since);

        $lines = ['Rapport de sécurité — '.config('app.name').' — '.$hours.' h jusqu’au '.now()->toDateTimeString(), ''];
        $lines[] = 'Événements par type :';
        foreach ($events()->select('event', DB::raw('count(*) as total'))->groupBy('event')->orderByDesc('total')->get() as $row) {
            $lines[] = "- {$row->event} : {$row->total}";
        }
        if (count($lines) === 3) {
            $lines[] = '- aucun';
        }

        $lines[] = '';
        $lines[] = 'Adresses avec le plus d’échecs de connexion :';
        $top = $events()->whereIn('event', ['login_failed', 'two_factor_failed'])->whereNotNull('ip')
            ->select('ip', DB::raw('count(*) as total'), DB::raw('count(distinct identifier) as accounts'))->groupBy('ip')->orderByDesc('total')->limit(10)->get();
        foreach ($top as $row) {
            $lines[] = "- {$row->ip} : {$row->total} échec(s) sur {$row->accounts} compte(s)";
        }
        if ($top->isEmpty()) {
            $lines[] = '- aucune';
        }

        $lines[] = '';
        $lines[] = 'Connexions de comptes privilégiés depuis une nouvelle adresse :';
        $locations = $events()->where('security_events.event', 'new_location_alert')->join('users', 'users.id', '=', 'security_events.user_id')
            ->orderBy('security_events.created_at')->get(['users.email', 'security_events.ip', 'security_events.created_at']);
        foreach ($locations as $row) {
            $lines[] = "- {$row->created_at} {$row->email} depuis {$row->ip}";
        }
        if ($locations->isEmpty()) {
            $lines[] = '- aucune';
        }

        $lines[] = '';
        $lines[] = 'Changements de droits, de protections et opérations administratives sensibles :';
        $changes = $events()->whereIn('security_events.event', ['sensitive_change', 'administrative_operation', 'password_reset'])->leftJoin('users', 'users.id', '=', 'security_events.user_id')
            ->orderBy('security_events.created_at')->get(['security_events.created_at', 'security_events.event', 'security_events.context', 'users.email']);
        foreach ($changes as $row) {
            $context = json_decode((string) $row->context, true) ?: [];
            $lines[] = "- {$row->created_at} ".($row->email ?? 'exploitation').' : '.($context['action'] ?? $row->event).(isset($context['entity']) ? ' sur '.$context['entity'] : '');
        }
        if ($changes->isEmpty()) {
            $lines[] = '- aucun';
        }

        $body = implode("\n", $lines);
        $this->line($body);
        Log::channel('security')->info('security.digest', ['hours' => $hours]);

        $recipients = config('security.monitoring.alert_recipients', []);
        if ($recipients === []) {
            $this->warn('Aucun destinataire (SECURITY_ALERT_EMAILS) : le rapport n’a pas été envoyé.');

            return self::SUCCESS;
        }
        try {
            Mail::raw($body, fn ($message) => $message->to($recipients)->subject('[Sécurité] Rapport quotidien '.now()->toDateString()));
        } catch (Throwable $exception) {
            Log::error('security.digest_mail_failed', ['message' => $exception->getMessage()]);
            $this->error('Envoi du rapport impossible : '.$exception->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
