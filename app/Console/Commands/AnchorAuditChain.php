<?php

namespace App\Console\Commands;

use App\Modules\Student\Application\Services\AuditChain;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Ancrage quotidien : la tête de chaîne part hors du serveur (courriel aux responsables désignés). Quelqu'un qui
 * réécrirait toute la chaîne, même avec la clé, serait trahi par les ancres déjà reçues (`usk:audit-verify --anchor`).
 */
final class AnchorAuditChain extends Command
{
    protected $signature = 'usk:audit-anchor';

    protected $description = 'Vérifier le journal d’audit et envoyer son ancre du jour aux responsables désignés.';

    public function handle(): int
    {
        $result = AuditChain::verify();
        $intact = $result['breaks'] === [] && $result['pending'] === [];
        $anchor = $result['head']['sequence'].':'.$result['head']['hash'];
        $body = implode("\n", [
            'Ancre du journal d’audit — '.config('app.name').' — '.now()->toIso8601String(),
            '',
            'Ancre : '.$anchor,
            'Lignes : '.$result['rows'].' (scellées : '.$result['sealed'].', non scellées : '.count($result['pending']).')',
            'État : '.($intact ? 'intègre' : 'ANOMALIE — exécuter php artisan usk:audit-verify sur le serveur'),
            ...array_map(fn ($break) => '- '.$break, $result['breaks']),
            '',
            'Conservez ce message hors du serveur. Pour contrôler plus tard :',
            'php artisan usk:audit-verify --anchor='.$anchor,
        ]);

        Log::info('security.audit_chain.anchor', ['anchor' => $anchor, 'rows' => $result['rows'], 'intact' => $intact]);
        $recipients = config('security.audit.anchor_recipients', []);
        if ($recipients === []) {
            $this->warn('Aucun destinataire (SECURITY_AUDIT_ANCHOR_EMAILS) : l’ancre reste uniquement dans les journaux du serveur.');
        } else {
            try {
                Mail::raw($body, fn ($message) => $message->to($recipients)->subject(($intact ? '' : '[ALERTE] ').'Ancre du journal d’audit '.now()->toDateString()));
            } catch (Throwable $exception) {
                Log::error('security.audit_chain.anchor_mail_failed', ['message' => $exception->getMessage()]);
                $this->error('Envoi de l’ancre impossible : '.$exception->getMessage());

                return self::FAILURE;
            }
        }
        $this->line($body);

        return $intact ? self::SUCCESS : self::FAILURE;
    }
}
