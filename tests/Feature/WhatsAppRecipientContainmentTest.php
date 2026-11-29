<?php

namespace Tests\Feature;

use App\Contracts\Services\WhatsAppServiceInterface;
use App\Jobs\SendWhatsAppMessageJob;
use App\Models\Order;
use App\Models\User;
use App\Models\WebsiteSetting;
use App\Models\WhatsAppLog;
use App\Services\Channels\WhatsApp\Providers\MetaWhatsAppProvider;
use App\Services\Commerce\WhatsAppRecipientPolicy as Policy;
use App\Services\System\OutboundDeliveryPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class WhatsAppRecipientContainmentTest extends TestCase
{
    use RefreshDatabase;

    private const PRIVATE_PHONE = '01098765432';
    private const PRIVATE_NAME = 'C3_PRIVATE_NAME';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake();
        Mail::fake();
        Notification::fake();
        Queue::fake();
        Bus::fake();
        $this->app->instance('env', 'production');
        config(['app.env' => 'production', 'outbound.live_whatsapp' => true]);
        foreach (['whatsapp_enabled', 'whatsapp_feature_order_confirmation', 'whatsapp_feature_order_status_update', 'whatsapp_feature_delivery_update', 'whatsapp_queue_enabled'] as $key) {
            WebsiteSetting::setValue($key, '1');
        }
    }

    private function order(array $overrides = []): Order
    {
        return Order::create(array_merge([
            'order_number' => 'LC-20261129-'.strtoupper(Str::random(6)),
            'customer_name' => self::PRIVATE_NAME, 'customer_phone' => self::PRIVATE_PHONE,
            'customer_email' => 'c3-private@example.test', 'status' => 'processing',
            'shipping_address_line_1' => 'Synthetic', 'shipping_city' => 'Cairo', 'shipping_country' => 'Egypt',
        ], $overrides));
    }

    private function assertDenied(WhatsAppLog $log, string $reason = Policy::DENIED): void
    {
        $this->assertSame('skipped', $log->status);
        $this->assertSame($reason, $log->error_message);
        $this->assertSame(0, (int) $log->attempts);
        foreach (['phone', 'normalized_phone', 'template_name', 'request_payload', 'response_payload', 'provider_message_id', 'sent_at'] as $field) {
            $this->assertNull($log->$field, $field);
        }
        $this->assertSame(['recipient_policy_version' => 1], $log->meta);
        $this->assertStringNotContainsString(self::PRIVATE_PHONE, json_encode($log->getAttributes()));
        $this->assertStringNotContainsString(self::PRIVATE_NAME, json_encode($log->getAttributes()));
    }

    private function assertNoDelivery(): void
    {
        Http::assertNothingSent();
        Queue::assertNothingPushed();
        Bus::assertNothingDispatched();
        Bus::assertNotDispatchedSync(SendWhatsAppMessageJob::class);
        Mail::assertNothingOutgoing();
        Notification::assertNothingSent();
    }

    public function test_all_manager_entry_points_deny_even_verified_customer_and_matching_contact(): void
    {
        $owner = User::factory()->create(['email_verified_at' => now(), 'role_as' => 0]);
        $staff = User::factory()->create(['role_as' => 1]);
        $owner->addresses()->create(['label' => 'Synthetic', 'recipient_name' => self::PRIVATE_NAME,
            'phone' => self::PRIVATE_PHONE, 'address_line_1' => 'Synthetic', 'city' => 'Cairo', 'country' => 'Egypt']);
        $orders = [
            $this->order(['user_id' => $owner->id, 'customer_email' => $owner->email]),
            $this->order(['user_id' => null]),
            $this->order(['user_id' => $owner->id, 'sales_channel' => Order::SALES_CHANNEL_POS]),
            $this->order(['user_id' => $staff->id]),
            $this->order(['customer_phone' => 'abc123']),
            $this->order(['customer_phone' => null]),
        ];
        $manager = app(WhatsAppServiceInterface::class);
        foreach ($orders as $order) {
            foreach (['sendOrderConfirmation', 'sendOrderStatusUpdate', 'sendDeliveryUpdate'] as $method) {
                $this->assertDenied($manager->$method($order));
            }
            // Simulate admin's unsaved phone override, never persist it.
            $order->customer_phone = '01234567890';
            $this->assertDenied($manager->sendOrderStatusUpdate($order));
        }
        $this->assertNull($manager->sendOrderConfirmation(99999999));
        $this->assertNull($manager->sendOrderConfirmation(new Order()));
        $deleted = $this->order();
        $stale = clone $deleted;
        $deleted->delete();
        $this->assertNull($manager->sendOrderConfirmation($stale));
        $this->assertSame(24, WhatsAppLog::count());
        $this->assertNoDelivery();
    }

    public function test_queue_and_sync_modes_do_not_schedule_and_legacy_jobs_cannot_send_after_contact_changes(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $order = $this->order(['user_id' => $owner->id]);
        $manager = app(WhatsAppServiceInterface::class);
        foreach (['1', '0'] as $enabled) {
            WebsiteSetting::setValue('whatsapp_queue_enabled', $enabled);
            foreach (['queueOrderConfirmation', 'queueOrderStatusUpdate', 'queueDeliveryUpdate'] as $method) {
                $manager->$method($order);
            }
        }
        $this->assertSame(0, WhatsAppLog::count());
        $jobs = [];
        foreach (['order_confirmation', 'order_status_update', 'delivery_update'] as $type) {
            $jobs[] = serialize(new SendWhatsAppMessageJob($order->id, $type));
        }
        foreach ([['customer_phone' => '01234567890', 'user_id' => $other->id],
            ['customer_phone' => self::PRIVATE_PHONE, 'user_id' => $owner->id]] as $change) {
            $order->update($change);
            foreach ($jobs as $serialized) {
                unserialize($serialized)->handle($manager);
            }
        }
        $this->assertSame(6, WhatsAppLog::count());
        foreach (WhatsAppLog::all() as $log) {
            $this->assertDenied($log);
        }
        $this->assertNoDelivery();
    }

    public function test_retry_does_not_touch_legacy_row_and_provider_boundary_denies_even_with_live_flags(): void
    {
        $order = $this->order();
        $old = WhatsAppLog::create([
            'order_id' => $order->id, 'message_type' => 'order_status_update', 'status' => 'failed',
            'phone' => self::PRIVATE_PHONE, 'normalized_phone' => '201098765432', 'attempts' => 1,
            'error_message' => self::PRIVATE_NAME, 'meta' => ['sample_preview' => self::PRIVATE_NAME],
        ]);
        $before = $old->fresh()->getRawOriginal();
        $manager = app(WhatsAppServiceInterface::class);
        $this->assertNull($manager->retry($old));
        $this->assertNull($manager->retry($old->id));
        $this->assertSame($before, $old->fresh()->getRawOriginal());
        $this->assertSame(1, WhatsAppLog::count());
        $provider = app(MetaWhatsAppProvider::class);
        $config = ['base_url' => 'https://synthetic.example.test', 'access_token' => 'synthetic', 'phone_number_id' => 'synthetic'];
        foreach ([true, false] as $live) {
            config(['outbound.live_whatsapp' => $live]);
            $reason = $live ? Policy::DENIED : OutboundDeliveryPolicy::BLOCKED;
            foreach ([$provider->send(['to' => self::PRIVATE_PHONE, 'body' => self::PRIVATE_NAME], $config),
                $provider->sendTemplate(self::PRIVATE_PHONE, 'hello_world', 'en_US', [self::PRIVATE_NAME], $config)] as $result) {
                $this->assertFalse($result['success']);
                $this->assertSame(403, $result['status']);
                $this->assertSame($reason, $result['body']['message']);
                $this->assertSame([], $result['request_payload']);
                $this->assertNull($result['request_url']);
            }
        }
        $this->assertDenied($manager->sendOrderConfirmation($order), OutboundDeliveryPolicy::BLOCKED);
        $this->assertNoDelivery();
    }
}
