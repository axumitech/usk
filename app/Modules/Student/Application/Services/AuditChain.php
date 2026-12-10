<?php

namespace App\Modules\Student\Application\Services;

use App\Models\Student\AcademicAudit;
use Illuminate\Support\Facades\DB;

/**
 * Journal d'audit scellé (lot B) : chaque ligne porte un numéro d'ordre, l'empreinte de la précédente et sa propre
 * empreinte HMAC-SHA256 (clé dérivée d'APP_KEY, absente de la base). Toute modification, suppression ou insertion
 * rétroactive casse la chaîne ; sans la clé, une ligne falsifiée ne peut pas être rescellée.
 */
final class AuditChain
{
    public const TABLE = 'academic_audits';

    public const HEAD = 'academic_audit_chain';

    /** Champs couverts par l'empreinte, dans cet ordre. */
    private const FIELDS = ['chain_sequence', 'previous_hash', 'actor_id', 'action', 'entity_type', 'entity_id', 'reason', 'data', 'ip', 'user_agent', 'created_at'];

    /** Scelle une nouvelle ligne avant son insertion ; l'appelant est dans la transaction qui l'insère. */
    public static function sealNew(AcademicAudit $audit): void
    {
        $now = $audit->freshTimestamp();
        $audit->setCreatedAt($now);
        $audit->setUpdatedAt($now);
        if (! array_key_exists('ip', $audit->getAttributes()) && self::inHttpRequest()) {
            $audit->setAttribute('ip', request()->ip());
            $audit->setAttribute('user_agent', mb_substr((string) request()->userAgent(), 0, 255) ?: null);
        }
        [$sequence, $previous] = self::lockHead();
        $audit->setAttribute('chain_sequence', $sequence + 1);
        $audit->setAttribute('previous_hash', $previous);
        $audit->setAttribute('hash', self::hash($audit->getAttributes()));
    }

    public static function advance(AcademicAudit $audit): void
    {
        DB::table(self::HEAD)->where('id', 1)->update(['sequence' => $audit->chain_sequence, 'hash' => $audit->hash, 'updated_at' => now()]);
    }

    /**
     * Scelle les lignes écrites sans chaîne (déploiement en cours, ancienne version, insertion directe en base).
     * À n'exécuter qu'en connaissance de cause : chaque scellement est lui-même journalisé.
     *
     * @return list<int> identifiants scellés
     */
    public static function sealPending(): array
    {
        return DB::transaction(function () {
            [$sequence, $previous] = self::lockHead();
            $sealed = [];
            foreach (DB::table(self::TABLE)->whereNull('chain_sequence')->orderBy('id')->get() as $row) {
                $row = (array) $row;
                $row['chain_sequence'] = ++$sequence;
                $row['previous_hash'] = $previous;
                $previous = self::hash($row);
                DB::table(self::TABLE)->where('id', $row['id'])->update(['chain_sequence' => $sequence, 'previous_hash' => $row['previous_hash'], 'hash' => $previous]);
                $sealed[] = (int) $row['id'];
            }
            DB::table(self::HEAD)->where('id', 1)->update(['sequence' => $sequence, 'hash' => $previous, 'updated_at' => now()]);

            return $sealed;
        });
    }

    /**
     * Vérifie toute la chaîne.
     *
     * @return array{rows: int, sealed: int, pending: list<int>, breaks: list<string>, head: array{sequence: int, hash: ?string}}
     */
    public static function verify(): array
    {
        $breaks = [];
        $expected = 1;
        $previous = null;
        $sealed = 0;
        DB::table(self::TABLE)->whereNotNull('chain_sequence')->lazyById(500, 'chain_sequence')
            ->each(function ($row) use (&$breaks, &$expected, &$previous, &$sealed) {
                $row = (array) $row;
                $sequence = (int) $row['chain_sequence'];
                if ($sequence !== $expected) {
                    $breaks[] = "Rupture de séquence : attendu {$expected}, trouvé {$sequence} (ligne {$row['id']}) — ligne(s) supprimée(s) ?";
                }
                if ($row['previous_hash'] !== $previous) {
                    $breaks[] = "Chaînage rompu à la séquence {$sequence} (ligne {$row['id']}).";
                }
                if (! self::matches($row)) {
                    $breaks[] = "Contenu modifié à la séquence {$sequence} (ligne {$row['id']}, action {$row['action']}).";
                }
                $previous = $row['hash'];
                $expected = $sequence + 1;
                $sealed++;
            });
        $head = DB::table(self::HEAD)->where('id', 1)->first();
        $headState = ['sequence' => (int) ($head->sequence ?? 0), 'hash' => $head->hash ?? null];
        if ($headState['sequence'] !== $expected - 1 || $headState['hash'] !== $previous) {
            $breaks[] = 'La tête de chaîne ne correspond pas à la dernière ligne scellée — dernière(s) ligne(s) supprimée(s) ?';
        }

        return [
            'rows' => DB::table(self::TABLE)->count(),
            'sealed' => $sealed,
            'pending' => DB::table(self::TABLE)->whereNull('chain_sequence')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all(),
            'breaks' => $breaks,
            'head' => $headState,
        ];
    }

    public static function hashAt(int $sequence): ?string
    {
        return DB::table(self::TABLE)->where('chain_sequence', $sequence)->value('hash');
    }

    public static function hash(array $row, ?string $key = null): string
    {
        return hash_hmac('sha256', self::payload($row), $key ?? self::keys()[0]);
    }

    /** @return array{0: int, 1: ?string} */
    private static function lockHead(): array
    {
        $head = DB::table(self::HEAD)->where('id', 1)->lockForUpdate()->first();
        if (! $head) {
            DB::table(self::HEAD)->insert(['id' => 1, 'sequence' => 0, 'hash' => null, 'updated_at' => now()]);
            $head = DB::table(self::HEAD)->where('id', 1)->lockForUpdate()->first();
        }

        return [(int) $head->sequence, $head->hash];
    }

    private static function matches(array $row): bool
    {
        foreach (self::keys() as $key) {
            if (hash_equals(self::hash($row, $key), (string) $row['hash'])) {
                return true;
            }
        }

        return false;
    }

    /** Clé courante puis anciennes clés (APP_PREVIOUS_KEYS) : une rotation d'APP_KEY ne casse pas la vérification. */
    private static function keys(): array
    {
        return array_map(fn ($key) => 'usk-audit-chain|'.$key, array_values(array_filter([config('app.key'), ...(array) config('app.previous_keys', [])])));
    }

    private static function payload(array $row): string
    {
        $values = [];
        foreach (self::FIELDS as $field) {
            $value = $row[$field] ?? null;
            if ($value instanceof \DateTimeInterface) {
                $value = $value->format('Y-m-d H:i:s');
            }
            if ($field === 'created_at' && is_string($value)) {
                $value = substr($value, 0, 19);
            }
            $values[] = $value === null ? null : (string) $value;
        }

        return json_encode($values, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private static function inHttpRequest(): bool
    {
        return app()->bound('request') && (! app()->runningInConsole() || app()->runningUnitTests());
    }
}
