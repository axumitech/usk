<?php

use App\Modules\Student\Application\Services\AuditChain;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Journal d'audit inviolable (lot B).
 * 1. Colonnes ajoutées (IP, navigateur, numéro d'ordre, empreintes) ; aucune valeur existante n'est modifiée.
 * 2. Les lignes existantes sont scellées dans l'ordre : elles attestent l'état du journal au jour de la migration.
 * 3. La base refuse ensuite toute modification ou suppression (seul le scellement d'une ligne non scellée est permis).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academic_audits', function (Blueprint $table) {
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->unsignedBigInteger('chain_sequence')->nullable()->unique();
            $table->string('previous_hash', 64)->nullable();
            $table->string('hash', 64)->nullable();
        });
        Schema::create('academic_audit_chain', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->unsignedBigInteger('sequence')->default(0);
            $table->string('hash', 64)->nullable();
            $table->timestamp('updated_at')->nullable();
        });
        DB::table('academic_audit_chain')->insert(['id' => 1, 'sequence' => 0, 'hash' => null, 'updated_at' => now()]);

        AuditChain::sealPending();

        match (DB::getDriverName()) {
            'pgsql' => $this->postgresGuards(),
            'sqlite' => $this->sqliteGuards(),
            default => null,
        };
    }

    public function down(): void
    {
        match (DB::getDriverName()) {
            'pgsql' => DB::unprepared('DROP TRIGGER IF EXISTS academic_audits_append_only ON academic_audits; DROP TRIGGER IF EXISTS academic_audits_no_truncate ON academic_audits; DROP FUNCTION IF EXISTS academic_audits_append_only();'),
            'sqlite' => DB::unprepared('DROP TRIGGER IF EXISTS academic_audits_no_update; DROP TRIGGER IF EXISTS academic_audits_no_delete;'),
            default => null,
        };
        Schema::dropIfExists('academic_audit_chain');
        Schema::table('academic_audits', function (Blueprint $table) {
            $table->dropUnique(['chain_sequence']);
            $table->dropColumn(['ip', 'user_agent', 'chain_sequence', 'previous_hash', 'hash']);
        });
    }

    private function postgresGuards(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION academic_audits_append_only() RETURNS trigger AS $$
            BEGIN
                -- Seule exception : sceller une ligne qui ne l'était pas, sans toucher à son contenu.
                IF TG_OP = 'UPDATE' THEN
                    IF OLD.hash IS NULL AND NEW.hash IS NOT NULL
                       AND (NEW.id, NEW.actor_id, NEW.action, NEW.entity_type, NEW.entity_id, NEW.reason, NEW.data::text,
                            NEW.ip, NEW.user_agent, NEW.created_at, NEW.updated_at)
                           IS NOT DISTINCT FROM
                           (OLD.id, OLD.actor_id, OLD.action, OLD.entity_type, OLD.entity_id, OLD.reason, OLD.data::text,
                            OLD.ip, OLD.user_agent, OLD.created_at, OLD.updated_at) THEN
                        RETURN NEW;
                    END IF;
                END IF;
                RAISE EXCEPTION 'academic_audits est en ajout seul (%)', TG_OP USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER academic_audits_append_only BEFORE UPDATE OR DELETE ON academic_audits
                FOR EACH ROW EXECUTE FUNCTION academic_audits_append_only();
            CREATE TRIGGER academic_audits_no_truncate BEFORE TRUNCATE ON academic_audits
                FOR EACH STATEMENT EXECUTE FUNCTION academic_audits_append_only();
            SQL);
    }

    private function sqliteGuards(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER academic_audits_no_delete BEFORE DELETE ON academic_audits
            BEGIN SELECT RAISE(ABORT, 'academic_audits est en ajout seul (DELETE)'); END;
            CREATE TRIGGER academic_audits_no_update BEFORE UPDATE ON academic_audits
            WHEN NOT (OLD.hash IS NULL AND NEW.hash IS NOT NULL
                AND NEW.id IS OLD.id AND NEW.actor_id IS OLD.actor_id AND NEW.action IS OLD.action
                AND NEW.entity_type IS OLD.entity_type AND NEW.entity_id IS OLD.entity_id AND NEW.reason IS OLD.reason
                AND NEW.data IS OLD.data AND NEW.ip IS OLD.ip AND NEW.user_agent IS OLD.user_agent
                AND NEW.created_at IS OLD.created_at AND NEW.updated_at IS OLD.updated_at)
            BEGIN SELECT RAISE(ABORT, 'academic_audits est en ajout seul (UPDATE)'); END;
            SQL);
    }
};
