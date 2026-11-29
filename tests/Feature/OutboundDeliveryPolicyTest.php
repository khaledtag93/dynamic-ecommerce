<?php

namespace Tests\Feature;

use App\Contracts\Services\WhatsAppServiceInterface;
use App\Jobs\SendWhatsAppMessageJob;
use App\Mail\GrowthCampaignMail;
use App\Models\GrowthDelivery;
use App\Models\NotificationAutomationRule;
use App\Models\NotificationDispatchLog;
use App\Models\Order;
use App\Models\User;
use App\Models\WebsiteSetting;
use App\Models\WhatsAppLog;
use App\Services\Channels\WhatsApp\Providers\MetaWhatsAppProvider;
use App\Services\Commerce\NotificationAutomationService;
use App\Services\Commerce\NotificationTemplateService;
use App\Services\Commerce\OrderNotificationService;
use App\Services\Commerce\OrderNotificationOccurrence;
use App\Services\Growth\Channels\SmtpEmailGrowthChannel;
use App\Services\System\GuardedMailManager;
use App\Services\System\OutboundDeliveryBlocked;
use App\Services\System\OutboundDeliveryPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use ReflectionMethod;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class OutboundDeliveryPolicyTest extends TestCase
{
    use RefreshDatabase { refreshDatabase as private refreshDatabaseWithTransaction; }

    public function refreshDatabase(): void
    {
        if ($this->name() !== 'test_order_dispatch_blocks_external_channels_and_preserves_in_app') {
            $this->refreshDatabaseWithTransaction();

            return;
        }

        // This test exercises a real committed claim, not a test wrapper.
        if (! app()->environment('testing') || getenv('GITHUB_ACTIONS') !== 'true') {
            $this->markTestSkipped('Requires disposable GitHub Actions MySQL for root-commit dispatch.');
        }
        $this->assertSame('mysql', config('database.default'));
        $this->assertSame('127.0.0.1', config('database.connections.mysql.host'));
        $this->assertSame('dynamic_test', config('database.connections.mysql.database'));
        $this->assertSame(0, \Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]));
        \Illuminate\Foundation\Testing\RefreshDatabaseState::$migrated = false;
    }

    private function environment(string $env, mixed $email = false, mixed $whatsapp = false): void
    {
        $this->app->instance('env', $env);
        config(['app.env' => $env, 'outbound.live_email' => $email, 'outbound.live_whatsapp' => $whatsapp]);
    }

    private function assertBlocked(callable $action): void
    {
        try {
            $action();
            $this->fail('Outbound policy did not block the operation.');
        } catch (OutboundDeliveryBlocked $e) {
            $this->assertSame(OutboundDeliveryPolicy::BLOCKED, $e->getMessage());
        }
    }

    public function test_policy_denies_nonproduction_missing_and_ambiguous_opt_ins(): void
    {
        $policy = app(OutboundDeliveryPolicy::class);
        foreach (['staging', 'local', 'testing', 'unknown'] as $env) {
            $this->environment($env, true, true);
            $this->assertFalse($policy->allows('email'));
            $this->assertFalse($policy->allows('whatsapp'));
            $this->assertTrue($policy->allowsDelivery('database'));
        }
        foreach ([false, null, 'true', 1] as $value) {
            $this->environment('production', $value, $value);
            $this->assertFalse($policy->allows('email'));
            $this->assertFalse($policy->allows('whatsapp'));
        }
        $this->environment('production', true, false);
        $this->assertTrue($policy->allows('email'));
        $this->assertFalse($policy->allows('whatsapp'));
        $this->assertFalse($policy->allows('unknown'));
        config(['app.env' => 'staging']);
        $this->assertFalse($policy->allows('email'));
    }

    public function test_real_manager_blocks_named_composite_default_and_on_demand_transports_in_staging(): void
    {
        $this->environment('staging', true, true);
        $manager = app('mail.manager');
        $this->assertInstanceOf(GuardedMailManager::class, $manager);
        // A creator which would be used if the resolution guard were bypassed.
        $manager->extend('smtp', function () {
            $this->fail('External transport factory must not be resolved.');
        });
        foreach (['smtp', 'ses', 'postmark', 'mailgun', 'sendmail', 'failover', 'roundrobin', 'log'] as $name) {
            $this->assertBlocked(fn () => Mail::mailer($name));
        }
        $this->assertBlocked(fn () => $manager->build(['transport' => 'smtp']));
        config(['mail.default' => 'smtp']);
        $this->assertBlocked(fn () => Mail::raw('Synthetic', fn ($m) => $m->to('test@example.test')));
        $this->assertBlocked(fn () => app('mailer'));
    }

    public function test_array_is_only_in_memory_capture_even_with_external_custom_creator(): void
    {
        $this->environment('staging');
        config(['mail.default' => 'array']);
        $manager = app('mail.manager');
        $manager->extend('array', function () {
            $this->fail('Custom creator must not replace array capture.');
        });
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        Mail::raw('Synthetic only', fn ($m) => $m->to('test@example.test')->subject('Local capture'));
        $this->assertCount(1, $transport->messages());
        $this->assertFalse(app(OutboundDeliveryPolicy::class)->allowsDelivery('email'));
    }

    public function test_queued_mailable_rechecks_named_transport_at_execution(): void
    {
        $this->environment('staging', true, true);
        $mail = (new GrowthCampaignMail(['subject' => 'Synthetic', 'message' => 'Synthetic']))
            ->to('test@example.test')->mailer('smtp');
        // Invoke the job handler directly with the real guarded factory.
        // No live queue, cron, provider, worker or network is used.
        $job = new SendQueuedMailable($mail);
        $this->assertBlocked(fn () => $job->handle(app('mail.manager')));
    }

    public function test_explicit_live_mode_uses_fake_transport_and_cached_transport_is_rechecked(): void
    {
        $this->environment('production', true, false);
        $manager = app('mail.manager');
        $capture = new ArrayTransport;
        $manager->extend('smtp', fn () => $capture);
        $transport = $manager->mailer('smtp')->getSymfonyTransport();
        $message = (new Email)->from('from@example.test')->to('to@example.test')->subject('Synthetic')->text('Synthetic');
        $this->assertNotNull($transport->send($message));
        $this->assertCount(1, $capture->messages());
        config(['outbound.live_email' => false]);
        $this->assertBlocked(fn () => $transport->send($message));
        $this->assertCount(1, $capture->messages());
        $this->assertFalse(app(OutboundDeliveryPolicy::class)->allowsDelivery('email'));
    }

    public function test_composite_with_capture_or_cycle_cannot_report_live_success(): void
    {
        $this->environment('production', true, false);
        $manager = app('mail.manager');
        $manager->extend('smtp', function () {
            $this->fail('Invalid composite must be rejected before child resolution.');
        });
        foreach (['array', 'log', 'failover'] as $child) {
            config(['mail.mailers.failover.mailers' => ['smtp', $child]]);
            $this->assertBlocked(fn () => $manager->mailer('failover'));
        }
        config(['mail.mailers.roundrobin.mailers' => ['smtp', 'array']]);
        $this->assertBlocked(fn () => $manager->mailer('roundrobin'));
    }

    public function test_whatsapp_provider_denies_direct_calls_even_with_enabled_flags_and_fake_credentials(): void
    {
        $this->environment('staging', true, true);
        Http::preventStrayRequests();
        Http::fake();
        WebsiteSetting::setValue('whatsapp_enabled', '1');
        $provider = app(MetaWhatsAppProvider::class);
        $config = ['access_token' => 'synthetic', 'phone_number_id' => 'synthetic'];
        $result = $provider->send(['to' => '01000000000'], $config);
        $this->assertFalse($result['success']);
        $this->assertSame(403, $result['status']);
        $this->assertSame(OutboundDeliveryPolicy::BLOCKED, $result['body']['message']);
        $this->assertSame([], $result['request_payload']);
        $this->assertNull($result['request_url']);
        $this->assertFalse($provider->sendTemplate('01000000000', 'synthetic', 'en', [], $config)['success']);
        Http::assertNothingSent();
    }

    public function test_whatsapp_job_and_retry_do_not_mark_blocked_delivery_sent(): void
    {
        $this->environment('staging', true, true);
        Http::preventStrayRequests();
        Http::fake();
        WebsiteSetting::setValue('whatsapp_enabled', '1');
        WebsiteSetting::setValue('whatsapp_feature_order_confirmation', '1');
        $order = $this->order('OUTBOUND-WA');
        $manager = app(WhatsAppServiceInterface::class);
        (new SendWhatsAppMessageJob($order->id, 'order_confirmation'))->handle($manager);
        $log = WhatsAppLog::query()->where('order_id', $order->id)->sole();
        $this->assertSame(WhatsAppLog::STATUS_SKIPPED, $log->status);
        $this->assertSame(OutboundDeliveryPolicy::BLOCKED, $log->error_message);
        $this->assertNull($log->sent_at);
        $this->assertNull($manager->retry($log));
        $this->assertSame(1, WhatsAppLog::query()->where('order_id', $order->id)->count());
        Http::assertNothingSent();
    }

    public function test_order_dispatch_blocks_external_channels_and_preserves_in_app(): void
    {
        $this->environment('staging', true, true);
        Mail::fake();
        Notification::fake();
        $order = $this->order('OUTBOUND-ORDER');
        $order->update(['status' => Order::STATUS_PROCESSING, 'customer_email' => $order->user->email]);
        $order = $order->fresh(['user']);
        $service = app(OrderNotificationService::class);
        $service->dispatch(OrderNotificationService::EVENT_STATUS_UPDATED, $order, [
            'channels' => ['database', 'email', 'whatsapp'],
            'message' => 'Synthetic order update',
        ], OrderNotificationOccurrence::status((int) $order->id, Order::STATUS_PENDING, Order::STATUS_PROCESSING));
        $logs = NotificationDispatchLog::query()->where('order_id', $order->id)->get()->keyBy('channel');
        $this->assertSame(NotificationDispatchLog::STATUS_SENT, $logs['database']->status);
        foreach (['email', 'whatsapp'] as $channel) {
            $log = $logs[$channel];
            $this->assertSame(NotificationDispatchLog::STATUS_SKIPPED, $log->status);
            $this->assertSame(OutboundDeliveryPolicy::BLOCKED, $log->error_message);
            $this->assertNull($log->sent_at);
            $this->assertFalse($service->retryDispatchLog($log)['ok']);
            $this->assertNull($log->fresh()->retried_at);
        }
        $this->assertCount(3, $logs);
        Mail::assertNothingOutgoing();
        Notification::assertSentTo($order->user, \App\Notifications\OrderStatusChangedNotification::class);
    }

    public function test_manual_automation_test_send_and_growth_leaf_are_blocked_without_false_success(): void
    {
        $this->environment('staging', true, true);
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake();
        $order = $this->order('OUTBOUND-AUTO');
        $automation = app(NotificationAutomationService::class);
        $log = new NotificationDispatchLog([
            'channel' => 'email',
            'event' => OrderNotificationService::EVENT_STATUS_UPDATED,
            'message' => 'Synthetic notification message',
            'title' => 'Synthetic notification title',
        ]);
        foreach ([
            [NotificationAutomationRule::ACTION_RETRY_SAME_CHANNEL, null],
            [NotificationAutomationRule::ACTION_FALLBACK_CHANNEL, 'whatsapp'],
            [NotificationAutomationRule::ACTION_NOTIFY_ADMIN_EMAIL, null],
        ] as [$action, $target]) {
            $rule = new NotificationAutomationRule(['action_type' => $action, 'target_channel' => $target]);
            $result = (new ReflectionMethod($automation, 'applyRule'))->invoke($automation, $rule, $log, $order, true);
            $this->assertSame(OutboundDeliveryPolicy::BLOCKED, $result);
        }
        foreach (['email', 'whatsapp'] as $channel) {
            try {
                app(NotificationTemplateService::class)->sendTest($order, $log->event, $channel);
                $this->fail('Manual send must be blocked.');
            } catch (\RuntimeException $e) {
                $this->assertSame(OutboundDeliveryPolicy::BLOCKED, $e->getMessage());
            }
        }
        $result = app(SmtpEmailGrowthChannel::class)->send(new GrowthDelivery(['recipient' => 'test@example.test']), null, []);
        $this->assertSame('skipped', $result['status']);
        $this->assertSame(OutboundDeliveryPolicy::BLOCKED, $result['meta']['reason']);
        $this->assertSame(0, NotificationDispatchLog::query()->where('order_id', $order->id)->count());
        Mail::assertNothingOutgoing();
        Http::assertNothingSent();
    }

    private function order(string $number): Order
    {
        $user = User::factory()->create();
        return Order::query()->create([
            'user_id' => $user->id,
            'order_number' => $number,
            'customer_name' => 'Synthetic Customer',
            'customer_email' => 'test@example.test',
            'customer_phone' => '01000000000',
            'shipping_address_line_1' => '1 Test Street',
            'shipping_city' => 'Cairo',
            'shipping_country' => 'Egypt',
        ]);
    }
}
