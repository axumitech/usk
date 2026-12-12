<?php

namespace App\Modules\Platform\Application\Settings;

use App\Models\Platform\PlatformSetting;
use App\Models\User;
use App\Modules\Student\Application\Services\Audit;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Paramètres globaux non secrets (PR 10). Les valeurs par défaut viennent de config/* et du .env ; seules les valeurs
 * modifiées depuis la console sont stockées dans platform_settings, puis appliquées à la configuration au démarrage.
 * Les secrets ne sont jamais lus ni stockés ici : la console affiche seulement « configuré » ou « absent ».
 */
final class PlatformSettings
{
    public const CACHE = 'platform.settings.overrides';

    /**
     * Registre : identifiant => [clé de configuration, groupe, libellé, aide, type, minimum, maximum, unité].
     *
     * @var array<string, array{0: string, 1: string, 2: string, 3: string, 4: 'int'|'float'|'bool'|'emails', 5: int|float|null, 6: int|float|null, 7: string}>
     */
    public const SETTINGS = [
        'disk_percent' => ['operations.alerts.disk_percent', 'health', 'Disque occupé', 'Alerte « Disque presque plein » au-delà de ce taux.', 'int', 50, 99, '%'],
        'memory_percent' => ['operations.alerts.memory_percent', 'health', 'Mémoire occupée', 'Alerte « Mémoire saturée » au-delà de ce taux.', 'int', 50, 99, '%'],
        'error_rate_percent' => ['operations.alerts.error_rate_percent', 'health', 'Taux d’erreurs serveur', 'Part de réponses 5xx sur 5 minutes qui déclenche une alerte critique.', 'float', 0.5, 50, '%'],
        'error_rate_min_requests' => ['operations.alerts.error_rate_min_requests', 'health', 'Trafic minimal pour le taux d’erreurs', 'En dessous de ce nombre de requêtes sur 5 minutes, le taux n’est pas évalué.', 'int', 1, 10000, 'requêtes'],
        'scheduler_silence_minutes' => ['operations.alerts.scheduler_silence_minutes', 'health', 'Silence du planificateur', 'Alerte critique si le planificateur ne donne plus signe de vie depuis ce délai.', 'int', 2, 120, 'min'],
        'queue_stuck_minutes' => ['operations.alerts.queue_stuck_minutes', 'health', 'File de traitement bloquée', 'Alerte si une tâche attend depuis plus longtemps.', 'int', 2, 240, 'min'],
        'backup_max_age_hours' => ['backup.max_age_hours', 'health', 'Âge maximal de la sauvegarde', 'Au-delà, la sauvegarde est signalée absente ou ancienne.', 'int', 1, 168, 'h'],
        'http_slow_ms' => ['operations.http_slow_ms', 'health', 'Requête lente', 'Durée à partir de laquelle une requête est comptée comme lente.', 'int', 100, 30000, 'ms'],
        'failed_logins_per_ip' => ['security.monitoring.failed_logins_per_ip.count', 'security', 'Échecs de connexion par adresse', 'Nombre d’échecs en 15 minutes depuis une même adresse avant alerte.', 'int', 3, 100, 'échecs'],
        'failed_logins_per_account' => ['security.monitoring.failed_logins_per_account.count', 'security', 'Échecs de connexion par compte', 'Nombre d’échecs en 15 minutes sur un même compte avant alerte.', 'int', 3, 50, 'échecs'],
        'access_denied_per_actor' => ['security.monitoring.access_denied_per_actor.count', 'security', 'Refus d’accès par acteur', 'Nombre de refus en 10 minutes pour un même compte ou visiteur avant alerte.', 'int', 3, 100, 'refus'],
        'notify_account_holder' => ['security.monitoring.notify_account_holder', 'security', 'Prévenir le titulaire d’une connexion inhabituelle', 'Un courriel est envoyé au titulaire quand son compte se connecte depuis une nouvelle adresse.', 'bool', null, null, ''],
        'alert_recipients' => ['security.monitoring.alert_recipients', 'recipients', 'Destinataires des alertes de sécurité', 'Une adresse par ligne (10 au plus). Le changement est signalé aux destinataires actuels.', 'emails', 0, 10, ''],
        'anchor_recipients' => ['security.audit.anchor_recipients', 'recipients', 'Destinataires de l’ancre quotidienne du journal d’audit', 'Une adresse par ligne (10 au plus), de préférence hors de l’établissement.', 'emails', 0, 10, ''],
    ];

    public const GROUPS = [
        'health' => 'Seuils des alertes de santé',
        'security' => 'Détection d’intrusion',
        'recipients' => 'Destinataires des notifications',
    ];

    /**
     * Secrets attendus dans le .env du serveur : libellé, variable, et condition d'utilisation (null = toujours requis).
     * Seule leur présence est testée ; aucune valeur ne quitte le serveur.
     *
     * @var list<array{0: string, 1: string, 2: string, 3: ?string}>
     */
    public const SECRETS = [
        ['Clé de chiffrement de l’application', 'APP_KEY', 'app.key', null],
        ['Mot de passe de la base de données', 'DB_PASSWORD', 'database.connections.pgsql.password', 'pgsql'],
        ['Mot de passe du serveur de courriel', 'MAIL_PASSWORD', 'mail.mailers.smtp.password', 'smtp'],
        ['Clé publique de chiffrement des sauvegardes', 'BACKUP_PUBLIC_KEY', 'backup.public_key', null],
        ['Clé de l’API Whasend (notifications)', 'WHASEND_API_KEY', 'services.whasend.key', null],
        ['Secret du temps réel (Reverb)', 'REVERB_APP_SECRET', 'reverb.apps.apps.0.secret', 'reverb'],
        ['Secret de connexion Google', 'GOOGLE_CLIENT_SECRET', 'services.google.client_secret', null],
        ['Secret de connexion Facebook', 'FACEBOOK_CLIENT_SECRET', 'services.facebook.client_secret', null],
    ];

    /** @var array<string, mixed> Valeurs de config/* avant application des surcharges. */
    private array $defaults = [];

    private bool $captured = false;

    /**
     * Applique les valeurs enregistrées à la configuration (au démarrage). Une valeur invalide est ignorée.
     * Rejouable : la configuration repart des valeurs de config/* relevées au premier appel.
     */
    public function apply(): void
    {
        if (! $this->captured) {
            $this->captured = true;
            foreach (self::SETTINGS as $id => $setting) {
                $this->defaults[$id] = config($setting[0]);
            }
        }
        foreach (self::SETTINGS as $id => $setting) {
            config([$setting[0] => $this->defaults[$id]]);
        }
        if (! config('platform.settings_overrides', true) || self::caching()) {
            return;
        }
        foreach ($this->overrides() as $id => $value) {
            if (isset(self::SETTINGS[$id]) && ($normalized = $this->normalize($id, $value, false)) !== null) {
                config([self::SETTINGS[$id][0] => $normalized]);
            }
        }
    }

    /** `config:cache` (et `optimize`) ne doivent figer que config/* : les surcharges restent réversibles sans redéploiement. */
    private static function caching(): bool
    {
        $argv = $_SERVER['argv'] ?? [];

        return app()->runningInConsole() && is_array($argv) && array_intersect($argv, ['config:cache', 'optimize']) !== [];
    }

    /** @return array<string, mixed> */
    public function overrides(): array
    {
        try {
            $cached = Cache::get(self::CACHE);
            if (is_array($cached)) {
                return $cached;
            }
            $overrides = PlatformSetting::query()->pluck('value', 'key')->all();
            // Rien n'est mis en cache tant qu'aucune valeur n'est modifiée : aucune clé laissée par les sondes.
            if ($overrides !== []) {
                Cache::forever(self::CACHE, $overrides);
            }

            return $overrides;
        } catch (Throwable) {
            return []; // Table absente (migration non jouée) ou cache indisponible : les valeurs de config/* s'appliquent.
        }
    }

    /** Révision des valeurs enregistrées, pour refuser l'écrasement d'une modification concurrente. */
    public function revision(): string
    {
        $overrides = PlatformSetting::query()->orderBy('key')->pluck('value', 'key')->all();

        return sha1(json_encode($overrides) ?: '');
    }

    /** @return list<array<string, mixed>> */
    public function describe(): array
    {
        $stored = PlatformSetting::query()->get()->keyBy('key');
        $names = User::query()->whereIn('id', $stored->pluck('updated_by')->filter())->get()->keyBy('id');
        $rows = [];
        foreach (self::SETTINGS as $id => [$path, $group, $label, $help, $type, $min, $max, $unit]) {
            $row = $stored->get($id);
            $rows[] = [
                'id' => $id, 'group' => $group, 'label' => $label, 'help' => $help, 'type' => $type, 'min' => $min, 'max' => $max, 'unit' => $unit,
                'value' => config($path), 'default' => $this->defaults[$id] ?? null,
                'overridden' => $row !== null && config('platform.settings_overrides', true),
                'updated_at' => $row?->updated_at?->toDateTimeString(),
                'by' => $row ? $names->get($row->updated_by)?->full_name : null,
            ];
        }

        return $rows;
    }

    /** @return list<array{label: string, variable: string, configured: bool, required: bool}> */
    public function secrets(): array
    {
        $database = config('database.default');
        $mailer = config('mail.default');
        $broadcast = config('broadcasting.default');

        return array_map(fn (array $secret) => [
            'label' => $secret[0],
            'variable' => $secret[1],
            'configured' => filled(config($secret[2])),
            'required' => match ($secret[3]) {
                null => in_array($secret[1], ['APP_KEY', 'BACKUP_PUBLIC_KEY'], true),
                'pgsql' => $database === 'pgsql',
                'smtp' => $mailer === 'smtp',
                'reverb' => $broadcast === 'reverb',
            },
        ], self::SECRETS);
    }

    /**
     * Enregistre les valeurs modifiées. Une valeur égale à celle de config/* efface la surcharge (retour au défaut).
     *
     * @param  array<string, mixed>  $values
     * @return int nombre de paramètres modifiés
     */
    public function update(array $values, string $reason, User $actor, string $revision): int
    {
        $normalized = [];
        foreach ($values as $id => $value) {
            if (! isset(self::SETTINGS[$id])) {
                throw ValidationException::withMessages(['values' => 'Paramètre inconnu : '.$id.'.']);
            }
            $normalized[$id] = $this->normalize($id, $value, true);
        }

        return DB::transaction(function () use ($normalized, $reason, $actor, $revision) {
            PlatformSetting::query()->lockForUpdate()->get();
            if (! hash_equals($this->revision(), $revision)) {
                throw ValidationException::withMessages(['revision' => 'Les paramètres ont été modifiés entre-temps par un autre compte : rechargez la page avant de recommencer.']);
            }
            $changes = [];
            $entity = null;
            foreach ($normalized as $id => $value) {
                $current = config(self::SETTINGS[$id][0]);
                if ($this->same($value, $current)) {
                    continue;
                }
                $changes[$id] = ['from' => $current, 'to' => $value];
                if ($this->same($value, $this->defaults[$id] ?? null)) {
                    $row = PlatformSetting::query()->where('key', $id)->first();
                    $row?->delete();
                } else {
                    $row = PlatformSetting::query()->updateOrCreate(['key' => $id], ['value' => $value, 'updated_by' => $actor->id]);
                }
                $entity ??= $row;
            }
            if ($changes === []) {
                return 0;
            }
            // La configuration de cette requête garde les anciennes valeurs : l'alerte part aux destinataires actuels.
            Audit::record($actor->id, 'platform_settings_updated', $entity ?? (new PlatformSetting)->forceFill(['id' => null]), $reason, ['changes' => $changes]);
            DB::afterCommit(fn () => Cache::forget(self::CACHE));

            return count($changes);
        });
    }

    private function same(mixed $a, mixed $b): bool
    {
        return json_encode($a) === json_encode($b);
    }

    /** Valeur conforme au registre ; en mode strict une valeur invalide est refusée, sinon ignorée (null). */
    private function normalize(string $id, mixed $value, bool $strict): int|float|bool|array|null
    {
        [, , $label, , $type, $min, $max] = self::SETTINGS[$id];
        $fail = function (string $message) use ($strict, $id) {
            if ($strict) {
                throw ValidationException::withMessages(["values.{$id}" => $message]);
            }

            return null;
        };

        if ($type === 'bool') {
            return is_bool($value) ? $value : (in_array($value, [0, 1, '0', '1'], true) ? (bool) $value : $fail($label.' : valeur oui/non attendue.'));
        }
        if ($type === 'emails') {
            $list = is_string($value) ? preg_split('/[\s,;]+/', $value, -1, PREG_SPLIT_NO_EMPTY) : $value;
            if (! is_array($list)) {
                return $fail($label.' : liste d’adresses attendue.');
            }
            $emails = array_values(array_unique(array_map(fn ($email) => mb_strtolower(trim((string) $email)), $list)));
            foreach ($emails as $email) {
                if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 191) {
                    return $fail($label.' : adresse invalide « '.mb_substr($email, 0, 60).' ».');
                }
            }

            return count($emails) > $max ? $fail($label.' : '.$max.' adresses au plus.') : $emails;
        }
        if (! is_numeric($value) || ($type === 'int' && (string) (int) $value !== (string) $value && ! is_int($value))) {
            return $fail($label.' : nombre '.($type === 'int' ? 'entier ' : '').'attendu.');
        }
        $number = $type === 'int' ? (int) $value : round((float) $value, 2);
        if ($number < $min || $number > $max) {
            return $fail($label.' : entre '.$min.' et '.$max.'.');
        }

        return $number;
    }
}
