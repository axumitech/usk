<?php

namespace Tests\Feature;

use App\Jobs\SendPushNotification;
use App\Models\User;
use App\Notifications\FinancialOperationNotice;
use App\Notifications\AcademicEnrollmentChanged;
use App\Notifications\StaffInvitation;
use App\Support\Push\PushNoticePresenter;
use App\Support\Push\WhasendPush;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class WhasendPushTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.whasend' => [
            'url' => 'https://whasend.test/api/v1', 'key' => 'sk_test_key', 'push_enabled' => true,
            'vapid_public_key' => null, 'timeout' => 5,
        ]]);
    }

    public function test_a_stored_notification_is_queued_as_a_push_with_a_safe_click_target(): void
    {
        Queue::fake();
        $user = User::factory()->create();

        $user->notify(new FinancialOperationNotice(['reference' => 'Frais académiques', 'status' => 'confirmed', 'academic_enrollment_id' => 1]));

        $notice = $user->notifications()->sole();
        Queue::assertPushed(SendPushNotification::class, function (SendPushNotification $job) use ($user, $notice) {
            $this->assertSame($user->id, $job->userId);
            $this->assertSame($notice->id, $job->notificationId);
            $this->assertSame('Votre versement a été confirmé', $job->notification['title']);
            $this->assertSame('Frais académiques', $job->notification['body']);
            $this->assertSame('/app/push/notifications/'.$notice->id, $job->notification['url']);

            return true;
        });
    }

    public function test_nothing_is_queued_when_push_is_disabled_or_the_notification_is_mail_only(): void
    {
        Queue::fake();
        $user = User::factory()->create();

        $user->notify(new StaffInvitation('token'));
        config(['services.whasend.push_enabled' => false]);
        $user->notify(new FinancialOperationNotice(['reference' => 'X', 'status' => 'confirmed']));

        Queue::assertNotPushed(SendPushNotification::class);
    }

    public function test_the_job_calls_whasend_with_the_api_key_and_a_durable_idempotency_key(): void
    {
        Http::fake(['whasend.test/*' => Http::response(['data' => ['status' => 'sending']], 202)]);

        (new SendPushNotification(7, 'abc', ['title' => 'T', 'body' => 'B', 'url' => '/app/x']))->handle(app(WhasendPush::class));

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'https://whasend.test/api/v1/push/notifications'
            && $request->hasHeader('Authorization', 'Bearer sk_test_key')
            && $request->hasHeader('Idempotency-Key', 'usk-notification-abc')
            && $request['to_user'] === '7' && $request['title'] === 'T');
    }

    public function test_a_server_error_is_retried_but_a_rejected_request_is_not(): void
    {
        Http::fake(['whasend.test/*' => Http::sequence()->push([], 422)->push([], 503)]);
        $job = new SendPushNotification(7, 'abc', ['title' => 'T', 'body' => 'B']);

        $job->handle(app(WhasendPush::class));
        $this->expectException(RequestException::class);
        $job->handle(app(WhasendPush::class));
    }

    public function test_the_browser_subscription_is_relayed_with_the_signed_in_user(): void
    {
        Http::fake(['whasend.test/*' => Http::response([], 200)]);
        $user = User::factory()->create();
        $subscription = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc', 'keys' => ['p256dh' => 'p', 'auth' => 'a']];

        $this->actingAs($user)->withHeader('Sec-Fetch-Site', 'same-origin')
            ->postJson('/app/push/subscription', $subscription + ['external_user_id' => '999'])->assertNoContent();

        Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
            && $request->url() === 'https://whasend.test/api/v1/push/subscriptions'
            && $request['external_user_id'] === (string) $user->id
            && $request['subscription'] === $subscription);
    }

    public function test_a_cross_site_request_cannot_attach_a_browser_to_an_account(): void
    {
        Http::fake();
        $user = User::factory()->create();
        $subscription = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc', 'keys' => ['p256dh' => 'p', 'auth' => 'a']];

        $this->withHeader('Sec-Fetch-Site', 'same-origin')->postJson('/app/push/subscription', $subscription)->assertUnauthorized();
        $this->actingAs($user)->withHeader('Sec-Fetch-Site', 'cross-site')->postJson('/app/push/subscription', $subscription)->assertForbidden();
        $this->withHeaders(['Sec-Fetch-Site' => null, 'Origin' => 'https://evil.test'])->postJson('/app/push/subscription', $subscription)->assertForbidden();

        Http::assertNothingSent();
    }

    public function test_the_public_key_is_shared_only_with_signed_in_users_and_cached(): void
    {
        Http::fake(['whasend.test/api/v1/push/public-key' => Http::response(['data' => ['public_key' => 'BPublicKey']])]);

        $this->assertSame('BPublicKey', app(WhasendPush::class)->publicKey());
        $this->assertSame('BPublicKey', app(WhasendPush::class)->publicKey());

        Http::assertSentCount(1);
    }

    public function test_opening_a_push_for_someone_else_leads_back_to_the_dashboard(): void
    {
        Queue::fake();
        $owner = User::factory()->create();
        $owner->notify(new FinancialOperationNotice(['reference' => 'X', 'status' => 'confirmed', 'academic_enrollment_id' => 1]));
        $intruder = User::factory()->create();

        $this->actingAs($intruder)->get('/app/push/notifications/'.$owner->notifications()->sole()->id)
            ->assertRedirect('/app/dashboard');
        $this->assertNull($owner->notifications()->sole()->read_at);
    }

    public function test_a_notice_without_details_still_gets_a_body(): void
    {
        $content = app(PushNoticePresenter::class)->present(AcademicEnrollmentChanged::class, ['status' => 'confirmed']);

        $this->assertSame('Votre inscription académique est confirmée', $content['title']);
        $this->assertNotSame('', $content['body']);
    }

    public function test_a_refused_subscription_and_a_push_without_devices_are_logged(): void
    {
        Http::fake(['whasend.test/*' => Http::sequence()
            ->push(['error' => ['code' => 'validation_failed']], 422)
            ->push(['data' => ['status' => 'no_subscribers']], 202)]);
        Log::spy();
        $user = User::factory()->create();

        $this->actingAs($user)->withHeader('Sec-Fetch-Site', 'same-origin')
            ->postJson('/app/push/subscription', ['endpoint' => 'https://push.example/abc', 'keys' => ['p256dh' => 'p', 'auth' => 'a']])
            ->assertStatus(502);
        (new SendPushNotification($user->id, 'n-1', ['title' => 'T', 'body' => 'B']))->handle(app(WhasendPush::class));

        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => str_contains($message, 'Abonnement push refusé') && $context['code'] === 'validation_failed')->once();
        Log::shouldHaveReceived('info')->withArgs(fn ($message, $context) => str_contains($message, 'sans appareil abonné') && $context['user'] === $user->id)->once();
    }

    public function test_each_push_carries_the_unread_count_for_the_app_icon_badge(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $user->notify(new FinancialOperationNotice(['reference' => 'A', 'status' => 'confirmed', 'academic_enrollment_id' => 1]));
        $user->notifications()->update(['read_at' => now()]);

        $user->notify(new FinancialOperationNotice(['reference' => 'B', 'status' => 'confirmed', 'academic_enrollment_id' => 1]));
        $user->notify(new FinancialOperationNotice(['reference' => 'C', 'status' => 'cancelled', 'academic_enrollment_id' => 1]));

        $badges = Queue::pushed(SendPushNotification::class)->map(fn (SendPushNotification $job) => $job->notification['data']['badge'])->all();
        $this->assertSame([1, 1, 2], $badges);
    }

    public function test_the_badge_counts_only_unread_notices_shown_in_a_bell(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $badge = fn () => app(\App\Modules\Student\Application\Services\StudentNotifications::class)->badgeCount($user);
        $user->notify(new FinancialOperationNotice(['reference' => 'A', 'status' => 'confirmed', 'academic_enrollment_id' => 1]));
        $user->notify(new FinancialOperationNotice(['reference' => 'B', 'status' => 'confirmed', 'academic_enrollment_id' => 1]));
        $user->notifications()->create(['id' => (string) \Illuminate\Support\Str::uuid(), 'type' => 'App\\Notifications\\Unknown', 'data' => []]);
        $this->assertSame(2, $badge());

        $user->notifications()->where('type', FinancialOperationNotice::class)->limit(1)->get()->each->markAsRead();
        $this->assertSame(1, $badge());
    }
}
