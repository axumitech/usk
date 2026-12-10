<?php

namespace Tests\Feature\Security;

use App\Models\Student\AcademicAudit;
use App\Models\User;
use App\Modules\Student\Application\Services\AuditChain;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

/** Lot B : journal d'audit en ajout seul, scellé par chaînage HMAC, vérifiable et ancré hors du serveur. */
final class AuditChainTest extends TestCase
{
    use RefreshDatabase;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->actor = User::factory()->create();
    }

    private function record(string $action, array $data = []): AcademicAudit
    {
        return AcademicAudit::create(['actor_id' => $this->actor->id, 'action' => $action, 'entity_type' => 'users', 'entity_id' => $this->actor->id, 'reason' => 'Contrôle', 'data' => $data]);
    }

    /** Ce qu'un attaquant disposant d'un accès complet à la base ferait d'abord. */
    private function dropDatabaseGuards(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS academic_audits_no_update; DROP TRIGGER IF EXISTS academic_audits_no_delete;');
    }

    private function verify(array $options = []): int
    {
        return $this->withoutMockingConsoleOutput()->artisan('usk:audit-verify', $options);
    }

    public function test_each_entry_is_chained_to_the_previous_one(): void
    {
        $start = AuditChain::verify()['head']['sequence'];
        $first = $this->record('note_saisie', ['note' => 14.5, 'cours' => 'Droit civil']);
        $second = $this->record('paiement_confirme', ['montant' => 12000]);

        $this->assertSame($start + 1, $first->fresh()->chain_sequence);
        $this->assertSame($start + 2, $second->fresh()->chain_sequence);
        $this->assertSame($first->fresh()->hash, $second->fresh()->previous_hash);
        $this->assertSame(64, strlen($second->fresh()->hash));
        $this->assertSame([], AuditChain::verify()['breaks']);
        $this->assertSame(0, $this->verify());
    }

    public function test_entries_written_during_a_request_keep_the_ip_and_browser(): void
    {
        $this->actingAs($this->actor)->withHeader('User-Agent', 'Navigateur de contrôle')
            ->put('/app/dashboard/account/password', ['current_password' => 'password', 'password' => 'NouveauMotDePasse2026', 'password_confirmation' => 'NouveauMotDePasse2026'])
            ->assertRedirect();

        $audit = AcademicAudit::where('action', 'account_password_updated')->sole();
        $this->assertSame('127.0.0.1', $audit->ip);
        $this->assertSame('Navigateur de contrôle', $audit->user_agent);
        $this->assertArrayNotHasKey('ip', $audit->toArray(), 'l’IP ne part pas dans les écrans');
        $this->assertSame([], AuditChain::verify()['breaks']);
    }

    public function test_the_application_refuses_to_change_or_delete_an_entry(): void
    {
        $audit = $this->record('note_saisie');

        try {
            $audit->update(['reason' => 'Réécrit']);
            $this->fail('modification acceptée');
        } catch (LogicException) {
        }
        try {
            $audit->delete();
            $this->fail('suppression acceptée');
        } catch (LogicException) {
        }
        $this->assertSame('Contrôle', $audit->fresh()->reason);
    }

    public function test_the_database_refuses_to_change_or_delete_an_entry(): void
    {
        $audit = $this->record('note_saisie');

        foreach ([
            fn () => DB::table('academic_audits')->where('id', $audit->id)->update(['reason' => 'Réécrit']),
            fn () => DB::table('academic_audits')->where('id', $audit->id)->update(['hash' => null]),
            fn () => DB::table('academic_audits')->where('id', $audit->id)->delete(),
        ] as $attack) {
            try {
                $attack();
                $this->fail('écriture directe acceptée');
            } catch (QueryException $exception) {
                $this->assertStringContainsString('ajout seul', $exception->getMessage());
            }
        }
        $this->assertSame('Contrôle', $audit->fresh()->reason);
    }

    public function test_a_modified_entry_is_detected(): void
    {
        $this->record('note_saisie', ['note' => 8]);
        $target = $this->record('note_saisie', ['note' => 9]);
        $this->record('paiement_confirme');
        $this->dropDatabaseGuards();

        DB::table('academic_audits')->where('id', $target->id)->update(['data' => json_encode(['note' => 18])]);

        $breaks = AuditChain::verify()['breaks'];
        $this->assertCount(1, $breaks);
        $this->assertStringContainsString('Contenu modifié', $breaks[0]);
        $this->assertSame(1, $this->verify());
    }

    public function test_a_deleted_entry_is_detected_in_the_middle_or_at_the_end(): void
    {
        $this->record('a');
        $middle = $this->record('b');
        $this->record('c');
        $last = $this->record('d');
        $this->dropDatabaseGuards();

        DB::table('academic_audits')->where('id', $middle->id)->delete();
        $this->assertNotSame([], AuditChain::verify()['breaks']);

        $this->record('e'); // ne répare rien
        DB::table('academic_audits')->where('id', '>=', $last->id)->delete();
        $breaks = implode(' ', AuditChain::verify()['breaks']);
        $this->assertStringContainsString('Rupture de séquence', $breaks);
        $this->assertStringContainsString('tête de chaîne', $breaks);
    }

    public function test_a_forged_entry_cannot_be_resealed_without_the_key(): void
    {
        $this->record('a');
        $this->dropDatabaseGuards();
        $row = (array) DB::table('academic_audits')->orderByDesc('chain_sequence')->first();
        $row['reason'] = 'Falsifié';
        // L'attaquant connaît l'algorithme mais pas APP_KEY : il essaie avec une autre clé.
        $forged = AuditChain::hash($row, 'cle-devinee');
        DB::table('academic_audits')->where('id', $row['id'])->update(['reason' => 'Falsifié', 'hash' => $forged]);
        DB::table('academic_audit_chain')->where('id', 1)->update(['hash' => $forged]);

        $this->assertStringContainsString('Contenu modifié', implode(' ', AuditChain::verify()['breaks']));
    }

    public function test_an_external_anchor_reveals_a_rewritten_chain(): void
    {
        $this->record('a');
        $this->record('b');
        $head = AuditChain::verify()['head'];
        $anchor = $head['sequence'].':'.$head['hash'];
        $this->assertSame(0, $this->verify(['--anchor' => $anchor]));

        // Intrus disposant de la clé : il réécrit une ligne puis recalcule toute la chaîne.
        $this->dropDatabaseGuards();
        $previous = null;
        foreach (DB::table('academic_audits')->orderBy('chain_sequence')->get() as $row) {
            $row = (array) $row;
            if ($row['action'] === 'b') {
                $row['reason'] = 'Réécrit';
            }
            $row['previous_hash'] = $previous;
            $previous = AuditChain::hash($row);
            DB::table('academic_audits')->where('id', $row['id'])->update(['reason' => $row['reason'], 'previous_hash' => $row['previous_hash'], 'hash' => $previous]);
        }
        DB::table('academic_audit_chain')->where('id', 1)->update(['hash' => $previous]);

        $this->assertSame([], AuditChain::verify()['breaks'], 'chaîne cohérente en apparence');
        $this->assertSame(1, $this->verify(['--anchor' => $anchor]), 'mais l’ancre reçue hors du serveur la trahit');
    }

    public function test_rows_written_outside_the_application_are_reported_then_sealed_on_request(): void
    {
        $this->record('a');
        DB::table('academic_audits')->insert(['actor_id' => null, 'action' => 'insere_hors_application', 'entity_type' => 'users', 'entity_id' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertCount(1, AuditChain::verify()['pending']);
        $this->assertSame(1, $this->verify());

        $this->assertSame(0, $this->verify(['--seal-pending' => true]));
        $this->assertSame([], AuditChain::verify()['pending']);
        $this->assertSame([], AuditChain::verify()['breaks']);
        $this->assertTrue(AcademicAudit::where('action', 'audit_pending_rows_sealed')->exists(), 'le scellement est lui-même journalisé');
    }

    public function test_sealing_is_refused_when_the_chain_is_already_broken(): void
    {
        $audit = $this->record('a');
        $this->dropDatabaseGuards();
        DB::table('academic_audits')->where('id', $audit->id)->update(['reason' => 'Réécrit']);
        DB::table('academic_audits')->insert(['action' => 'x', 'entity_type' => 'users', 'entity_id' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame(1, $this->verify(['--seal-pending' => true]));
        $this->assertCount(1, AuditChain::verify()['pending']);
    }

    public function test_rotating_app_key_keeps_the_chain_verifiable(): void
    {
        $this->record('a');
        $old = config('app.key');
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32)), 'app.previous_keys' => [$old]]);
        $this->record('b');

        $this->assertSame([], AuditChain::verify()['breaks']);
    }

    public function test_daily_anchor_is_mailed_outside_the_server(): void
    {
        config(['mail.default' => 'array', 'security.audit.anchor_recipients' => ['securite@universite.test']]);
        $this->record('a');
        $head = AuditChain::verify()['head'];

        $this->assertSame(0, $this->withoutMockingConsoleOutput()->artisan('usk:audit-anchor'));
        $messages = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $mail = $messages[0]->getOriginalMessage();
        $this->assertSame('securite@universite.test', $mail->getTo()[0]->getAddress());
        $this->assertStringContainsString($head['sequence'].':'.$head['hash'], $mail->getTextBody());
        $this->assertStringContainsString('intègre', $mail->getTextBody());
    }

    public function test_daily_anchor_raises_an_alert_when_the_chain_is_broken(): void
    {
        config(['mail.default' => 'array', 'security.audit.anchor_recipients' => ['securite@universite.test']]);
        $audit = $this->record('a');
        $this->dropDatabaseGuards();
        DB::table('academic_audits')->where('id', $audit->id)->delete();

        $this->assertSame(1, $this->withoutMockingConsoleOutput()->artisan('usk:audit-anchor'));
        $mail = app('mailer')->getSymfonyTransport()->messages()[0]->getOriginalMessage();
        $this->assertStringStartsWith('[ALERTE]', $mail->getSubject());
    }
}
