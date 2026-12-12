<?php

namespace App\Modules\Platform\Application;

use App\Models\Platform\PlatformIncident;
use App\Models\User;
use App\Modules\Student\Application\Services\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Incidents de sécurité : une alerte ouvre un incident, ou en incrémente un s'il est déjà ouvert ou pris en charge
 * pour la même empreinte. Le super administrateur le prend en charge puis le résout, avec une note inscrite dans l'audit.
 */
final class PlatformIncidents
{
    public const OPEN = 'open';

    public const ACKNOWLEDGED = 'acknowledged';

    public const RESOLVED = 'resolved';

    public const STATUSES = [self::OPEN, self::ACKNOWLEDGED, self::RESOLVED];

    /** Ouvre ou met à jour l'incident correspondant à une alerte. Ne lève jamais d'exception : la détection ne doit pas casser la requête. */
    public function raise(string $key, string $title, string $severity, string $source): void
    {
        try {
            $fingerprint = hash('sha256', $key);
            $now = now();
            $updated = DB::table('platform_incidents')->where('fingerprint', $fingerprint)->where('status', '!=', self::RESOLVED)
                ->update(['occurrences' => DB::raw('occurrences + 1'), 'last_seen_at' => $now, 'updated_at' => $now]);
            if ($updated === 0) {
                DB::table('platform_incidents')->insert([
                    'title' => mb_substr($title, 0, 255), 'severity' => $severity, 'status' => self::OPEN, 'source' => mb_substr($source, 0, 64),
                    'fingerprint' => $fingerprint, 'occurrences' => 1, 'opened_at' => $now, 'last_seen_at' => $now, 'created_at' => $now, 'updated_at' => $now,
                ]);
                // Un nouvel incident prévient la cloche des super administrateurs ; ses répétitions ne font que l'incrémenter.
                $health = $source === 'platform_health_alert';
                app(PlatformNotices::class)->toSuperAdmins(
                    ($severity === 'critical' ? 'Incident critique : ' : 'Incident : ').$title,
                    $health ? 'Monitoring' : 'Centre de sécurité',
                    $health ? '/app/dashboard/platform/monitoring' : '/app/dashboard/platform/security',
                );
            }
        } catch (\Throwable $exception) {
            report($exception);
        }
    }

    /** Un incident non résolu existe-t-il pour cette clé ? */
    public function isOpen(string $key): bool
    {
        return DB::table('platform_incidents')->where('fingerprint', hash('sha256', $key))->where('status', '!=', self::RESOLVED)->exists();
    }

    /** Résout automatiquement l'incident d'une règle de santé revenue à la normale (sans auteur). */
    public function clear(string $key, string $note): void
    {
        $now = now();
        $incident = DB::table('platform_incidents')->where('fingerprint', hash('sha256', $key))->where('status', '!=', self::RESOLVED)->first(['id', 'notes']);
        if ($incident === null) {
            return;
        }
        DB::table('platform_incidents')->where('id', $incident->id)->update([
            'status' => self::RESOLVED, 'resolved_at' => $now, 'resolved_by' => null, 'updated_at' => $now,
            'notes' => trim(($incident->notes ? $incident->notes."\n" : '').$now->copy()->setTimezone($this->timezone())->format('d/m/Y H:i').' — Système : '.$note),
        ]);
    }

    /** Prend en charge (acknowledged) ou résout (resolved) un incident, avec une note inscrite dans l'audit. */
    public function transition(PlatformIncident $incident, string $to, string $note, User $actor): void
    {
        DB::transaction(function () use ($incident, $to, $note, $actor) {
            $incident = PlatformIncident::lockForUpdate()->findOrFail($incident->id);
            $allowed = [self::OPEN => [self::ACKNOWLEDGED, self::RESOLVED], self::ACKNOWLEDGED => [self::RESOLVED]][$incident->status] ?? [];
            if (! in_array($to, $allowed, true)) {
                throw ValidationException::withMessages(['incident' => $incident->status === self::RESOLVED ? 'Cet incident est déjà résolu.' : 'Cet incident est déjà pris en charge.']);
            }
            $from = $incident->status;
            $now = now();
            $incident->forceFill([
                'status' => $to,
                // Heure de l'établissement dans la note (la base reste en UTC).
                'notes' => trim(($incident->notes ? $incident->notes."\n" : '').$now->copy()->setTimezone($this->timezone())->format('d/m/Y H:i').' — '.$actor->full_name.' : '.$note),
                ...($to === self::ACKNOWLEDGED ? ['acknowledged_at' => $now, 'acknowledged_by' => $actor->id] : ['resolved_at' => $now, 'resolved_by' => $actor->id]),
            ])->save();
            Audit::record($actor->id, 'platform_incident_updated', $incident, $note, ['from' => $from, 'to' => $to, 'title' => $incident->title]);
        });
    }

    private function timezone(): string
    {
        $zone = InstitutionContext::query()->value('timezone');

        return is_string($zone) && in_array($zone, \DateTimeZone::listIdentifiers(), true) ? $zone : 'Africa/Kinshasa';
    }
}
