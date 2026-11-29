<?php

namespace Tests\Feature;

use App\Mail\GrowthCampaignMail;
use App\Mail\OrderUpdateMail;
use App\Models\GrowthDelivery;
use App\Models\NotificationAutomationRule;
use App\Models\NotificationDispatchLog;
use App\Models\Order;
use App\Services\Commerce\NotificationAutomationService;
use App\Services\Commerce\OrderNotificationService;
use App\Services\Growth\Channels\SmtpEmailGrowthChannel;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use ReflectionMethod;
use Tests\TestCase;

/**
 * Audit only existing, directly callable mail leaves, not scanner/retry/queue
 * entrypoints. Every transport call is intercepted. No provider or live data.
 *
 * A successful fake "sent" result is NOT QAS delivery acceptance and cannot
 * establish safety of a hypothetical qas_reset_capture mailer.
 */
class OutboundMailRouteIsolationContractTest extends TestCase
{
    public function test_order_email_leaf_uses_global_fake_and_not_password_reset_named_mailer(): void
    {
        if (! app()->environment('testing') || getenv('GITHUB_ACTIONS') !== 'true') {
            $this->markTestSkipped('Requires disposable GitHub Actions MySQL for authorized email claim.');
        }
        $this->assertSame('mysql', config('database.default'));
        $this->assertSame('127.0.0.1', config('database.connections.mysql.host'));
        $this->assertSame('dynamic_test', config('database.connections.mysql.database'));
        $this->assertSame('array', config('mail.default'));
        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]));
        \Illuminate\Foundation\Testing\RefreshDatabaseState::$migrated = false;
        Mail::fake();
        Notification::fake();
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        $this->allowSyntheticLiveEmail();
        // Recreate only before the first tested send, with the fake still installed.
        $this->assertTrue(Mail::isFake());
        Mail::assertNothingOutgoing();
        Mail::fake();
        $this->assertTrue(Mail::isFake());

        $this->assertSame('smtp', config('mail.default'));
        $this->assertNull(config('mail.mailers.qas_reset_capture'));

        $owner = \App\Models\User::factory()->create(['email' => 'order-only@example.test']);
        $order = Order::create([
            'order_number' => 'FAKE-ORDER-001', 'status' => 'processing',
            'user_id' => $owner->id, 'customer_email' => $owner->email,
            'customer_name' => 'Synthetic', 'customer_phone' => '01000000000',
            'shipping_address_line_1' => 'Synthetic', 'shipping_city' => 'Cairo', 'shipping_country' => 'Egypt',
        ])->fresh(['user']);
        $identity = \App\Services\Commerce\OrderNotificationOccurrence::status((int) $order->id, 'pending', 'processing');
        $service = app(OrderNotificationService::class);
        [$claim, $token] = (new ReflectionMethod($service, 'claimDispatch'))->invoke(
            $service, $identity->event, 'email', $order, 'Synthetic order title', 'Synthetic order message', [], $identity);
        $method = new ReflectionMethod(OrderNotificationService::class, 'sendEmail');
        $this->assertSame('unknown', $method->invoke(
            app(OrderNotificationService::class),
            OrderNotificationService::EVENT_STATUS_UPDATED,
            $order,
            'Synthetic order title',
            'Synthetic order message', $claim, $token
        ));

        Mail::assertSent(OrderUpdateMail::class, 1);
        $orderMail = Mail::sent(OrderUpdateMail::class)->sole();
        $this->assertSame('order-only@example.test', $orderMail->to[0]['address'] ?? null);
        $this->assertSame($order, $orderMail->order);
        $this->assertSame('smtp', $orderMail->mailer);
        Mail::assertSentCount(1);
        Mail::assertNotQueued(OrderUpdateMail::class);
        Notification::assertNothingSent();
        $this->assertSame('smtp', config('mail.default'));
    }

    public function test_order_email_leaf_does_not_send_when_recipient_is_absent(): void
    {
        Mail::fake();
        Notification::fake();

        $order = new Order(['order_number' => 'FAKE-ORDER-NO-EMAIL']);
        $method = new ReflectionMethod(OrderNotificationService::class, 'sendEmail');

        $this->assertFalse($method->invoke(
            app(OrderNotificationService::class),
            OrderNotificationService::EVENT_STATUS_UPDATED,
            $order,
            'Synthetic title',
            'Synthetic message'
        ));

        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
    }

    public function test_admin_escalation_raw_mail_is_never_called_while_recovery_paused(): void
    {
        $this->allowSyntheticLiveEmail();
        Mail::fake();
        Notification::fake();

        // Even a synthetically permitted mailer must never receive recovery IO.
        Mail::shouldReceive('mailer')->never();
        Mail::shouldReceive('raw')->never();

        $order = new Order(['order_number' => 'FAKE-ORDER-ADMIN']);
        $rule = new NotificationAutomationRule([
            'name' => 'Synthetic mail escalation',
            'admin_email' => 'operator-only@example.test',
            'action_type' => NotificationAutomationRule::ACTION_NOTIFY_ADMIN_EMAIL,
        ]);
        $log = new NotificationDispatchLog([
            'event' => OrderNotificationService::EVENT_CANCELLED,
            'channel' => 'email',
            'status' => NotificationDispatchLog::STATUS_FAILED,
            'error_message' => 'Synthetic failure only',
        ]);

        // Invoke ONLY this protected mail leaf, not executeForDispatch(),
        // sendUsingChannel(), a scanner, an admin retry or any queue worker.
        $method = new ReflectionMethod(NotificationAutomationService::class, 'notifyAdminEmail');
        $result = $method->invoke(
            app(NotificationAutomationService::class),
            $rule,
            $log,
            $order
        );

        $this->assertSame(NotificationDispatchLog::RECOVERY_PAUSED, $result);

        $this->assertSame('smtp', config('mail.default'));
        Notification::assertNothingSent();
    }

    public function test_growth_email_driver_uses_global_fake_and_missing_recipient_skips_without_send(): void
    {
        $this->allowSyntheticLiveEmail();
        Mail::fake();
        Notification::fake();

        $driver = app(SmtpEmailGrowthChannel::class);
        $valid = new GrowthDelivery(['recipient' => 'growth-only@example.test']);

        $result = $driver->send($valid, null, [
            'subject' => 'Synthetic growth title',
            'message' => 'Synthetic growth body',
        ]);

        // "sent" is the driver's return contract only; transport is faked.
        $this->assertSame('sent', $result['status']);
        $this->assertSame('growth-only@example.test', $result['recipient']);
        Mail::assertSent(GrowthCampaignMail::class, 1);
        $growthMail = Mail::sent(GrowthCampaignMail::class)->sole();
        $this->assertSame('growth-only@example.test', $growthMail->to[0]['address'] ?? null);
        $this->assertSame('smtp', $growthMail->mailer);
        $this->assertSame('Synthetic growth title', $growthMail->payload['subject'] ?? null);
        Mail::assertSentCount(1);
        Mail::assertNotQueued(GrowthCampaignMail::class);

        $missing = $driver->send(new GrowthDelivery(['recipient' => '']), null, []);
        $this->assertSame('skipped', $missing['status']);
        $this->assertSame('missing_email', $missing['meta']['reason']);
        Mail::assertSentCount(1);
        Notification::assertNothingSent();
        $this->assertSame('smtp', config('mail.default'));
    }

    private function allowSyntheticLiveEmail(): void
    {
        // Positive leaf contracts ONLY. Each test immediately fakes Mail.
        // Separate policy tests cover actual isolated transport resolution.
        $this->app->instance('env', 'production');
        config(['app.env' => 'production', 'outbound.live_email' => true, 'mail.default' => 'smtp']);
    }
}
