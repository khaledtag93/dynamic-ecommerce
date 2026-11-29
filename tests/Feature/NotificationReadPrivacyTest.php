<?php

namespace Tests\Feature;

use App\Models\AdminActivityLog;
use App\Models\NotificationDispatchLog as Dispatch;
use App\Models\Order;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppLog;
use App\Services\Commerce\NotificationAutomationService;
use App\Services\Commerce\NotificationTemplateService;
use App\Support\NotificationPrivacy as Privacy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class NotificationReadPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private const PAGES = [
        'admin.settings.notifications', 'admin.settings.notifications.logs',
        'admin.settings.notifications.templates', 'admin.settings.notifications.automation',
        'admin.settings.notifications.diagnostics', 'admin.settings.whatsapp',
    ];
    private const PRIVATE = [
        'C2_PRIVATE_CUSTOMER', 'c2-private@example.test', '01098765432', '201098765432',
        'C2_PRIVATE_TRACK', 'C2_PRIVATE_TITLE', 'C2_PRIVATE_BODY', 'C2_PRIVATE_ERROR',
        'C2_PRIVATE_TOKEN', 'C2_PRIVATE_PROOF', 'C2_PRIVATE_REQUEST', 'C2_PRIVATE_RESPONSE',
        'C2_PRIVATE_SAMPLE', 'C2_PRIVATE_PROVIDER_ID', 'C2_PRIVATE_META',
        'C2_PRIVATE_ACTIVITY', 'C2_PRIVATE_ACTOR', 'C2_PRIVATE_JOB',
        'C2_PRIVATE_QUEUE', 'C2_PRIVATE_REASON', 'C2_PRIVATE_LEGACY',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        Queue::fake();
        $this->mock(\App\Contracts\Services\WhatsAppServiceInterface::class,
            fn ($mock) => $mock->shouldNotReceive('sendOrderConfirmation', 'sendOrderStatusUpdate', 'sendDeliveryUpdate', 'retry'));
        app(NotificationTemplateService::class)->ensureDefaults();
        app(NotificationAutomationService::class)->ensureDefaults();
    }

    private function staff(Role $role): User
    {
        $user = User::factory()->create(['role_as' => 1]);
        $user->roles()->attach($role);
        return $user->fresh();
    }

    private function seedPrivate(): array
    {
        $owner = User::factory()->create(['name' => self::PRIVATE[0], 'email' => self::PRIVATE[1]]);
        $order = Order::create([
            'user_id' => $owner->id, 'order_number' => 'LC-20261129-C2AB12',
            'customer_name' => self::PRIVATE[0], 'customer_email' => self::PRIVATE[1],
            'customer_phone' => self::PRIVATE[2], 'tracking_number' => self::PRIVATE[4],
            'shipping_address_line_1' => 'Synthetic', 'shipping_city' => 'Cairo', 'shipping_country' => 'Egypt',
            'grand_total' => 9876.54, 'status' => 'processing',
        ]);
        $dispatch = Dispatch::create([
            'order_id' => $order->id, 'user_id' => $owner->id, 'event' => 'order_status_updated',
            'channel' => 'email', 'status' => 'failed', 'recipient' => self::PRIVATE[1],
            'title' => self::PRIVATE[5], 'message' => self::PRIVATE[6], 'error_message' => 'timeout '.self::PRIVATE[7],
            'payload' => ['nested' => [self::PRIVATE[10]]], 'response_payload' => ['raw' => self::PRIVATE[11]],
            'meta' => ['occurrence_version' => 1, 'attempt_token' => self::PRIVATE[8],
                'recipient_decision' => ['proof' => self::PRIVATE[9]], 'outcome_version' => 1, 'outcome' => 'unknown'],
            'attempted_at' => now(),
        ]);
        $wa = WhatsAppLog::create([
            'order_id' => $order->id, 'message_type' => 'order_status_update', 'provider' => 'meta',
            'status' => 'failed', 'phone' => self::PRIVATE[2], 'normalized_phone' => self::PRIVATE[3],
            'locale' => 'en', 'template_name' => self::PRIVATE[19], 'attempts' => 1,
            'error_message' => 'timeout '.self::PRIVATE[7], 'provider_message_id' => self::PRIVATE[13],
            'request_payload' => ['nested' => [self::PRIVATE[10]]], 'response_payload' => ['raw' => self::PRIVATE[11]],
            'meta' => ['sample_preview' => self::PRIVATE[12], 'nested' => ['secret' => self::PRIVATE[14]],
                'is_retry' => true, 'retry_of_log_id' => 5],
        ]);
        $actor = User::factory()->create(['name' => self::PRIVATE[16]]);
        $activity = AdminActivityLog::create([
            'admin_user_id' => $actor->id, 'type' => 'notification_retry',
            'action' => 'whatsapp_log_retry_blocked', 'description' => self::PRIVATE[15],
            'meta' => ['reason_code' => self::PRIVATE[19], 'secret' => self::PRIVATE[14]],
        ]);
        $unrelated = AdminActivityLog::create(['type' => 'unrelated', 'action' => 'other', 'description' => self::PRIVATE[15]]);
        $denied = Dispatch::create(['order_id' => $order->id, 'event' => 'order_cancelled', 'channel' => 'email',
            'status' => 'skipped', 'error_message' => 'email_recipient_not_authorized', 'recipient' => null,
            'meta' => ['outcome_version' => 1, 'outcome' => 'recipient_denied']]);
        $legacy = Dispatch::create(['order_id' => $order->id, 'event' => self::PRIVATE[20], 'channel' => 'email',
            'status' => 'pending', 'recipient' => self::PRIVATE[1], 'meta' => ['automation_run' => true]]);
        $uuid = (string) Str::uuid();
        DB::table('failed_jobs')->insert(['uuid' => $uuid, 'connection' => 'database', 'queue' => self::PRIVATE[18],
            'payload' => json_encode(['displayName' => self::PRIVATE[17], 'data' => ['command' => self::PRIVATE[8]]], JSON_THROW_ON_ERROR),
            'exception' => 'timeout '.self::PRIVATE[7], 'failed_at' => now()]);
        return [$order, $dispatch, $wa, $activity, $unrelated, $denied, $legacy, $uuid];
    }

    private function assertPrivateResponse($response): void
    {
        $response->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        foreach (self::PRIVATE as $sentinel) {
            $response->assertDontSee($sentinel, false);
            $response->assertDontSee(rawurlencode($sentinel), false);
        }
    }

    public function test_all_scoped_pages_project_raw_history_for_super_admin_and_operations_manager(): void
    {
        $admin = $this->createSuperAdmin();
        $operator = $this->staff(Role::where('slug', 'operations_manager')->firstOrFail());
        [$order, $dispatch, $wa, $activity, $unrelated, $denied, $legacy, $uuid] = $this->seedPrivate();
        $records = [$order, $dispatch, $wa, $activity, $unrelated, $denied, $legacy];
        $before = array_map(fn ($row) => $row->fresh()->getRawOriginal(), $records);
        $jobBefore = DB::table('failed_jobs')->where('uuid', $uuid)->first();
        foreach ([$admin, $operator] as $user) {
            $this->actingAs($user);
            foreach (self::PAGES as $page) {
                $response = $this->get(route($page));
                $this->assertPrivateResponse($response);
                if ($page === 'admin.settings.notifications.logs') {
                    $response->assertSee('LC-20261129-C2AB12')->assertSee(__('Email hidden'))
                        ->assertSee(__('Email recipient not authorized.'))
                        ->assertSee(route('admin.settings.notifications.retry-log', $dispatch))
                        ->assertDontSee(route('admin.settings.notifications.retry-whatsapp-log', $wa))->assertSee(__('WhatsApp sending paused.'));
                    $this->assertNotInstanceOf(Dispatch::class, $response->viewData('dispatchLogs')->items()[0]);
                    $this->assertFalse($response->viewData('activityTimeline')->contains(fn ($row) => $row->id === $unrelated->id));
                    $this->assertStringNotContainsString(self::PRIVATE[8], json_encode($response->viewData('dispatchLogs')));
                }
                if ($page === 'admin.settings.whatsapp') {
                    $response->assertSee('5432')->assertSee('whatsapp-log-'.$wa->id, false)
                        ->assertDontSee(route('admin.settings.whatsapp.retry', $wa))
                        ->assertDontSee(route('admin.settings.whatsapp.order-resend', $order))->assertSee(__('WhatsApp sending paused.'));
                    $this->assertNotInstanceOf(WhatsAppLog::class, $response->viewData('logs')->items()[0]);
                }
                if ($page === 'admin.settings.notifications.diagnostics') {
                    $response->assertSee($uuid)->assertSee(__('Provider timeout; review required.'));
                }
            }
        }
        foreach ($records as $i => $row) {
            $this->assertSame($before[$i], $row->fresh()->getRawOriginal());
        }
        $this->assertEquals($jobBefore, DB::table('failed_jobs')->where('uuid', $uuid)->first());
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
        Notification::assertNothingSent();
    }

    public function test_existing_role_boundaries_and_custom_permission_have_same_projection(): void
    {
        $this->createSuperAdmin();
        $this->seedPrivate();
        $custom = Role::create(['slug' => 'c2-settings-only', 'name' => 'Synthetic settings operator']);
        $custom->permissions()->attach(Permission::where('slug', 'settings.manage')->firstOrFail());
        $this->actingAs($this->staff($custom));
        foreach (self::PAGES as $page) {
            $this->assertPrivateResponse($this->get(route($page)));
        }
        foreach (['support_agent', 'finance_manager', 'cashier', 'team_supervisor'] as $slug) {
            $this->actingAs($this->staff(Role::where('slug', $slug)->firstOrFail()));
            foreach (self::PAGES as $page) {
                $this->get(route($page))->assertForbidden();
            }
        }
        $this->actingAs(User::factory()->create());
        foreach (self::PAGES as $page) {
            $this->get(route($page))->assertRedirect('/');
        }
        auth()->logout();
        foreach (self::PAGES as $page) {
            $this->get(route($page))->assertRedirect(route('login'));
        }
    }

    public function test_exact_filters_pagination_and_query_canonicalization_never_echo_private_search(): void
    {
        $this->actingAs($this->createSuperAdmin());
        [$order, $dispatch, $wa] = $this->seedPrivate();
        for ($i = 0; $i < 16; $i++) {
            Dispatch::create(['order_id' => $order->id, 'event' => 'order_status_updated', 'channel' => 'email', 'status' => 'failed']);
            WhatsAppLog::create(['order_id' => $order->id, 'message_type' => 'order_status_update', 'provider' => 'meta', 'status' => 'failed']);
        }
        foreach (['admin.settings.notifications.logs' => $dispatch, 'admin.settings.whatsapp' => $wa] as $route => $log) {
            $key = $route === 'admin.settings.whatsapp' ? 'logs' : 'dispatchLogs';
            $response = $this->get(route($route, ['log_id' => $log->id, 'order_id' => $order->id, 'status' => 'failed']));
            $this->assertPrivateResponse($response);
            $this->assertSame(1, $response->viewData($key)->total());
            $this->assertSame($log->id, $response->viewData($key)->items()[0]->id);
            $response = $this->get(route($route, ['order_id' => $order->id, 'page' => 2, 'status' => 'failed']));
            $this->assertPrivateResponse($response);
            $this->assertSame(2, $response->viewData($key)->currentPage());
            $this->assertGreaterThan(0, $response->viewData($key)->count());
            $this->assertStringContainsString('order_id='.$order->id, $response->viewData($key)->url(1));
            foreach (['search' => self::PRIVATE[1], 'order_id' => self::PRIVATE[2].'x',
                'log_id' => ['1'], 'status' => self::PRIVATE[20], 'page' => '10001'] as $filter => $value) {
                $bad = $this->get(route($route, [$filter => $value]));
                $bad->assertStatus(400)->assertSee(__('Invalid notification filters.'));
                foreach (self::PRIVATE as $sentinel) {
                    $bad->assertDontSee($sentinel, false);
                }
            }
            $known = $this->get(route($route, ['search' => self::PRIVATE[1]]));
            $unknown = $this->get(route($route, ['search' => 'nobody-c2@example.test']));
            $known->assertStatus(400);
            $unknown->assertStatus(400);
            $this->assertSame($known->getContent(), $unknown->getContent());
            $bad = $this->get(route($route, ['unrecognized' => self::PRIVATE[1], 'order_id' => $order->id]));
            $bad->assertRedirect(route($route, ['order_id' => $order->id]));
            $this->assertStringNotContainsString('c2-private', $bad->headers->get('Location'));
            $duplicate = $this->get(route($route).'?order_id='.rawurlencode(self::PRIVATE[1]).'&order_id='.$order->id);
            $duplicate->assertRedirect(route($route, ['order_id' => $order->id]));
        }
    }

    public function test_synthetic_preview_works_without_orders_and_ignores_real_order_selection(): void
    {
        $this->actingAs($this->createSuperAdmin());
        $this->assertSame(0, Order::count());
        foreach (['en', 'ar'] as $locale) {
            $this->withSession(['locale' => $locale]);
            $response = $this->get(route('admin.settings.notifications.templates', ['preview_locale' => $locale]));
            $this->assertPrivateResponse($response);
            $response->assertSee('DEMO-1001')->assertSee('sample@example.test');
            $this->assertSame($locale, $response->viewData('preview')['locale']);
            $this->assertFalse($response->viewData('previewOrder')->exists);
            $this->assertSame(0, Order::count());
        }
        [$order] = $this->seedPrivate();
        $this->get(route('admin.settings.notifications.templates', ['preview_order_id' => $order->id, 'preview_locale' => 'en']))
            ->assertRedirect(route('admin.settings.notifications.templates', ['preview_locale' => 'en']));
        $response = $this->get(route('admin.settings.notifications.templates', ['preview_locale' => 'en']));
        $this->assertPrivateResponse($response);
        $response->assertSee('DEMO-1001')->assertSee('sample@example.test');
        $response->assertDontSee('9,876.54');
        $this->assertSame(1, Order::count());
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
    }

    public function test_masking_never_recovers_missing_recipient_or_echoes_malformed_values(): void
    {
        $this->assertSame(__('Email hidden'), Privacy::recipient(self::PRIVATE[1], 'email'));
        $this->assertSame(__('Phone').' ••••5432', Privacy::recipient(self::PRIVATE[3], 'whatsapp'));
        foreach (['12', 'phone:01098765432', 'C2_PRIVATE_META', '１２３４５６７８９０'] as $invalid) {
            $this->assertSame(__('Recipient hidden'), Privacy::recipient($invalid, 'whatsapp'));
        }
        $this->assertSame('—', Privacy::recipient(null, 'email'));
        $this->assertSame(__('Recipient hidden'), Privacy::recipient(self::PRIVATE[1], 'database'));
    }
}
