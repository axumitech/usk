<?php

namespace Tests\Feature;

use App\Events\UserDataChanged;
use App\Models\User;
use App\Notifications\FinancialOperationNotice;
use App\Notifications\StaffInvitation;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

final class RealtimeBroadcastTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test-app',
        ]);
        // Les canaux sont déclarés au démarrage sur le diffuseur de l'environnement de test : on les redéclare sur Reverb.
        require base_path('routes/channels.php');
    }

    public function test_a_stored_notification_signals_only_its_recipient_without_business_data(): void
    {
        Event::fake([UserDataChanged::class]);
        $user = User::factory()->create();

        $user->notify(new FinancialOperationNotice(['reference' => 'VIREMENT-1', 'status' => 'confirmed']));

        Event::assertDispatchedTimes(UserDataChanged::class, 1);
        Event::assertDispatched(UserDataChanged::class, function (UserDataChanged $event) use ($user) {
            $this->assertEquals(new PrivateChannel('App.Models.User.'.$user->id), $event->broadcastOn());
            $this->assertSame('data.changed', $event->broadcastAs());
            $this->assertSame(['kind' => 'FinancialOperationNotice'], $event->broadcastWith());

            return true;
        });
        $this->assertInstanceOf(ShouldDispatchAfterCommit::class, new UserDataChanged($user->id, 'x'));
    }

    public function test_mail_only_notifications_and_unconfigured_servers_send_nothing(): void
    {
        Event::fake([UserDataChanged::class]);
        $user = User::factory()->create();

        $user->notify(new StaffInvitation('https://example.test/invitation'));
        config(['broadcasting.default' => 'log']);
        $user->notify(new FinancialOperationNotice(['reference' => 'VIREMENT-2', 'status' => 'confirmed']));

        Event::assertNotDispatched(UserDataChanged::class);
    }

    public function test_an_unreachable_realtime_server_never_blocks_the_operation(): void
    {
        // File synchrone (scripts, données de démonstration) et Reverb arrêté : l'envoi échoue tout de suite.
        config([
            'queue.default' => 'sync',
            'broadcasting.connections.reverb.options' => ['host' => '127.0.0.1', 'port' => 1, 'scheme' => 'http', 'useTLS' => false],
        ]);
        $user = User::factory()->create();

        $user->notify(new FinancialOperationNotice(['reference' => 'VIREMENT-3', 'status' => 'confirmed']));

        $this->assertSame(1, $user->notifications()->count());
    }

    public function test_users_can_listen_to_their_own_channel_only(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $auth = fn (User $owner) => ['socket_id' => '1234.5678', 'channel_name' => 'private-App.Models.User.'.$owner->id];

        $this->post('/broadcasting/auth', $auth($user))->assertForbidden();
        $this->actingAs($user)->post('/broadcasting/auth', $auth($user))->assertOk()->assertJsonStructure(['auth']);
        $this->actingAs($user)->post('/broadcasting/auth', $auth($other))->assertForbidden();
    }
}
