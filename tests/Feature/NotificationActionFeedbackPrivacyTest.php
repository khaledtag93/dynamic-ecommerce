<?php

namespace Tests\Feature;

use App\Contracts\Services\WhatsAppServiceInterface;
use App\Models\AdminActivityLog;
use App\Models\NotificationDispatchLog as Dispatch;
use App\Models\NotificationAutomationRule;
use App\Models\NotificationMessageTemplate;
use App\Models\Order;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\WhatsAppLog;
use App\Services\Commerce\NotificationAutomationService;
use App\Services\Commerce\NotificationTemplateService;
use App\Services\Commerce\QueueRecoveryService;
use App\Support\NotificationActionFeedback as Feedback;
use App\Services\Commerce\WhatsAppRecipientPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class NotificationActionFeedbackPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'C2B_PRIVATE_SENTINEL@example.test';
    private const TARGETS = [
        'notifications.update' => 'notifications',
        'notifications.templates.save' => 'notifications.templates',
        'notifications.test-send' => 'notifications.templates',
        'notifications.automation-rules.save' => 'notifications.automation',
        'notifications.run-scanner' => 'notifications.automation',
        'notifications.retry-failed-job' => 'notifications.diagnostics',
        'notifications.run-escalation' => 'notifications.logs',
        'notifications.retry-log' => 'notifications.logs',
        'notifications.retry-whatsapp-log' => 'notifications.logs',
        'whatsapp.update' => 'whatsapp',
        'whatsapp.retry' => 'whatsapp',
        'whatsapp.send-order-event' => 'whatsapp',
        'whatsapp.test-send' => 'whatsapp',
        'whatsapp.order-resend' => 'whatsapp',
    ];

    private $wa;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Mail::fake();
        Queue::fake();
        Notification::fake();
        $this->wa = Mockery::mock(WhatsAppServiceInterface::class);
        $this->app->instance(WhatsAppServiceInterface::class, $this->wa);
        app(NotificationTemplateService::class)->ensureDefaults();
        app(NotificationAutomationService::class)->ensureDefaults();
        $this->from('http://localhost/admin/settings/whatsapp?search='.rawurlencode(self::SECRET));
    }

    private function order(): Order
    {
        $owner = User::factory()->create();
        return Order::create([
            'user_id' => $owner->id, 'order_number' => 'LC-20261129-'.strtoupper(Str::random(6)),
            'customer_name' => 'Synthetic C2b', 'customer_email' => $owner->email,
            'customer_phone' => '01000000000', 'shipping_address_line_1' => 'Synthetic',
            'shipping_city' => 'Cairo', 'shipping_country' => 'Egypt', 'status' => 'processing',
        ]);
    }

    private function waLog(Order $order): WhatsAppLog
    {
        return WhatsAppLog::create([
            'order_id' => $order->id, 'message_type' => 'order_status_update', 'provider' => 'meta',
            'status' => 'failed', 'phone' => '01000000000', 'attempts' => 1,
            'error_message' => self::SECRET, 'meta' => ['private' => self::SECRET],
        ]);
    }

    private function assertSafe($response): void
    {
        $response->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        foreach ([$response->getContent(), $response->headers->get('Location', ''),
            json_encode(session()->get('_old_input', [])), json_encode(session('error')), json_encode(session('success')),
            json_encode(session('errors')?->getBag('default')->getMessages() ?? [])] as $value) {
            $this->assertStringNotContainsString(self::SECRET, (string) $value);
            $this->assertStringNotContainsString(rawurlencode(self::SECRET), (string) $value);
        }
    }

    private function assertTarget($response, string $action): void
    {
        $response->assertRedirect(route('admin.settings.'.self::TARGETS[$action]));
        $this->assertSafe($response);
        $this->assertSame([], session()->getOldInput());
    }

    private function assertAuditSafe(AdminActivityLog $row): void
    {
        $this->assertStringNotContainsString(self::SECRET, $row->description.' '.json_encode($row->meta));
        $this->assertStringNotContainsString(rawurlencode(self::SECRET), $row->description.' '.json_encode($row->meta));
    }

    public function test_whatsapp_status_matrix_across_all_existing_actions_and_audit_privacy(): void
    {
        $this->actingAs($this->createSuperAdmin());
        $order = $this->order();
        $log = $this->waLog($order);
        $before = $log->fresh()->getRawOriginal();
        $orderBefore = $order->fresh()->getRawOriginal();
        $actions = [
            ['whatsapp.send-order-event', [], 'sendOrderStatusUpdate'],
            ['whatsapp.test-send', [], 'sendOrderStatusUpdate'],
            ['whatsapp.order-resend', [$order], 'sendOrderStatusUpdate'],
            ['whatsapp.retry', [$log], 'retry'],
            ['notifications.retry-whatsapp-log', [$log], 'retry'],
        ];
        // Actual HTTP routes must deny even if a service mock could return sent.
        $this->app->instance('env', 'production');
        config(['app.env' => 'production', 'outbound.live_whatsapp' => true]);
        foreach ($actions as [$action, $params, $method]) {
            $this->wa->shouldNotReceive($method);
            $token = Str::random(40);
            $response = $this->withSession(['_token' => $token])->post(route('admin.settings.'.$action, $params), [
                'order_id' => $order->id, 'message_type' => 'order_status_update',
                'phone' => '01000000000', 'locale' => 'en', 'secret' => self::SECRET, '_token' => $token,
            ]);
            $this->assertTarget($response, $action);
            $response->assertSessionHas('error', WhatsAppRecipientPolicy::feedback());
            $this->assertNull(session('success'));
        }
        $row = AdminActivityLog::where('type', 'notification_retry')->latest('id')->firstOrFail();
        $this->assertSame('whatsapp_log_retry_blocked', $row->action);
        $this->assertSame($log->id, $row->meta['whatsapp_log_id']);
        $this->assertSame(WhatsAppRecipientPolicy::DENIED, $row->meta['reason_code']);
        $this->assertAuditSafe($row);

        // Keep C2b's result formatter contract isolated from suspended actions.
        $controller = app(\App\Http\Controllers\Admin\WhatsAppSettingsController::class);
        $formatter = new \ReflectionMethod($controller, 'whatsAppResultResponse');
        foreach (['sent', 'failed', 'skipped', 'pending', null] as $status) {
            session()->forget(['success', 'error']);
            $result = $status === null ? null : new WhatsAppLog(['status' => $status, 'error_message' => self::SECRET]);
            $response = $formatter->invoke($controller, $result);
            $this->assertStringNotContainsString(self::SECRET, $response->getContent());
            if ($status === 'sent') {
                $this->assertSame(Feedback::whatsappRecorded(), session('success'));
                $this->assertNull(session('error'));
            } else {
                $this->assertSame(Feedback::whatsappFailure($result), session('error'));
                $this->assertNull(session('success'));
            }
        }
        // Scoped Handler still sanitizes unexpected exceptions (no live action).
        config(['app.debug' => true]);
        $failure = app(\Illuminate\Contracts\Debug\ExceptionHandler::class)
            ->render(request(), new RuntimeException(self::SECRET));
        $this->assertSame(500, $failure->getStatusCode());
        $this->assertStringNotContainsString(self::SECRET, $failure->getContent());
        $this->app->instance('env', 'testing');
        config(['app.env' => 'testing', 'outbound.live_whatsapp' => false, 'app.debug' => false]);
        $html = $this->get(route('admin.settings.notifications.logs'));
        $html->assertOk()->assertSee(__('WhatsApp sending paused.'));
        $this->assertSafe($html);
        $this->assertSame($before, $log->fresh()->getRawOriginal());
        $this->assertSame($orderBefore, $order->fresh()->getRawOriginal());
        // A still-reachable scoped action must also sanitize a real HTTP 500.
        $this->mock(NotificationTemplateService::class, fn ($mock) =>
            $mock->shouldReceive('saveTemplate')->once()->andThrow(new RuntimeException(self::SECRET)));
        config(['app.debug' => true]);
        $failure = $this->post(route('admin.settings.notifications.templates.save'), [
            'event' => 'order_status_updated', 'channel' => 'email', 'locale' => 'en',
            'body' => 'Synthetic', 'name' => 'Synthetic', 'subject' => 'Synthetic',
        ]);
        $failure->assertStatus(500)->assertSee(__('Outcome unconfirmed; review required.'));
        $this->assertSafe($failure);
        config(['app.debug' => false]);
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
    }

    public function test_validation_and_followed_html_do_not_retain_submitted_private_input(): void
    {
        $this->actingAs($this->createSuperAdmin());
        $order = $this->order();
        $cases = [
            ['POST', 'whatsapp.test-send', ['phone' => self::SECRET, 'locale' => ['invalid'], 'message_type' => 'order_status_update'], 'locale'],
            ['POST', 'notifications.test-send', ['order_id' => $order->id, 'event' => self::SECRET, 'channel' => 'email', 'locale' => 'en', 'test_email' => self::SECRET], 'event'],
            ['POST', 'notifications.templates.save', ['event' => self::SECRET, 'body' => self::SECRET, 'subject' => self::SECRET], 'event'],
            ['POST', 'notifications.automation-rules.save', ['name' => self::SECRET, 'admin_email' => self::SECRET, 'trigger_status' => ['bad']], 'trigger_status'],
            ['POST', 'notifications.retry-failed-job', ['failed_job_id' => [self::SECRET]], 'failed_job_id'],
            ['PUT', 'whatsapp.update', ['whatsapp_default_provider' => self::SECRET, 'whatsapp_fallback_locale' => self::SECRET, 'whatsapp_meta_base_url' => 'https://example.test/'.self::SECRET], 'whatsapp_fallback_locale'],
            ['PUT', 'notifications.update', ['notification_center_enabled' => self::SECRET], 'notification_center_enabled'],
        ];
        foreach ($cases as [$method, $action, $payload, $field]) {
            $response = $this->call($method, route('admin.settings.'.$action), $payload + ['unknown' => self::SECRET], [], [], [
                'HTTP_REFERER' => 'https://external.example.test/?private='.rawurlencode(self::SECRET),
            ]);
            $this->assertTarget($response, $action);
            $response->assertSessionHasErrors($field);
            $html = $this->get(route('admin.settings.'.self::TARGETS[$action]));
            $html->assertOk();
            $this->assertSafe($html);
        }
        $json = $this->postJson(route('admin.settings.whatsapp.test-send'), ['phone' => [self::SECRET]]);
        $json->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->assertSafe($json);
        $this->assertSame([], session()->getOldInput());
        $this->assertSame(0, AdminActivityLog::count());
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
    }

    public function test_queue_command_result_and_explicit_log_are_projected_without_changing_contract(): void
    {
        $this->actingAs($this->createSuperAdmin());
        $uuid = (string) Str::uuid();
        DB::table('failed_jobs')->insert(['uuid' => $uuid, 'connection' => 'database', 'queue' => self::SECRET,
            'payload' => '{}', 'exception' => self::SECRET, 'failed_at' => now()]);
        $before = DB::table('failed_jobs')->where('uuid', $uuid)->first();
        Log::spy();
        Artisan::shouldReceive('call')->once()->with('queue:retry', ['id' => [$uuid]])->andReturn(1);
        Artisan::shouldReceive('output')->once()->andReturn(self::SECRET);
        $response = $this->post(route('admin.settings.notifications.retry-failed-job'), ['failed_job_id' => $uuid]);
        $this->assertTarget($response, 'notifications.retry-failed-job');
        $response->assertSessionHas('error', __('Queue retry outcome unconfirmed; review required.'));
        $row = AdminActivityLog::where('action', 'failed_job_retry_requested')->latest('id')->firstOrFail();
        $this->assertAuditSafe($row);
        $this->assertSame(1, $row->meta['exit_code']);
        $this->assertFalse($row->meta['ok']);
        $this->assertSame($uuid, $row->meta['job']['uuid']);
        Log::shouldHaveReceived('info')->once()->withArgs(fn ($message, $context) =>
            $message === 'Queue failed job retry requested.' && $context['exit_code'] === 1
            && $context['failed_job_identifier'] === ['uuid' => $uuid]
            && ! array_key_exists('output', $context));
        Artisan::shouldReceive('call')->once()->with('queue:retry', ['id' => [$uuid]])->andReturn(0);
        Artisan::shouldReceive('output')->once()->andReturn(self::SECRET);
        $response = $this->post(route('admin.settings.notifications.retry-failed-job'), ['failed_job_id' => $uuid]);
        $this->assertTarget($response, 'notifications.retry-failed-job');
        $response->assertSessionHas('success', __('Failed queue job retry was requested successfully.'));
        $this->assertAuditSafe(AdminActivityLog::where('action', 'failed_job_retry_requested')->latest('id')->firstOrFail());
        Artisan::shouldReceive('call')->once()->with('queue:retry', ['id' => [$uuid]])->andThrow(new RuntimeException(self::SECRET));
        $response = $this->post(route('admin.settings.notifications.retry-failed-job'), ['failed_job_id' => $uuid]);
        $this->assertTarget($response, 'notifications.retry-failed-job');
        $response->assertSessionHas('error', __('Outcome unconfirmed; review required.'));
        $response = $this->post(route('admin.settings.notifications.retry-failed-job'), ['failed_job_id' => '99999999']);
        $this->assertTarget($response, 'notifications.retry-failed-job');
        $response->assertSessionHas('error', __('The selected failed queue job no longer exists.'));
        $this->assertAuditSafe(AdminActivityLog::where('action', 'failed_job_retry_blocked')->latest('id')->firstOrFail());
        $this->assertEquals($before, DB::table('failed_jobs')->where('uuid', $uuid)->first());
        Queue::assertNothingPushed();
    }

    public function test_common_recovery_and_email_test_remain_paused_and_local_review_metadata_keeps_safety_keys(): void
    {
        $this->actingAs($this->createSuperAdmin());
        $order = $this->order();
        $log = Dispatch::create(['order_id' => $order->id, 'event' => 'order_status_updated',
            'channel' => 'email', 'status' => 'failed', 'recipient' => self::SECRET,
            'title' => 'Synthetic', 'message' => 'Synthetic',
            'meta' => ['attempt_token' => self::SECRET, 'outcome_version' => 1, 'outcome' => 'unknown'],
            'error_message' => self::SECRET, 'attempted_at' => now()->subDay()]);
        $before = $log->fresh()->getRawOriginal();
        $response = $this->post(route('admin.settings.notifications.retry-log', $log));
        $this->assertTarget($response, 'notifications.retry-log');
        $response->assertSessionHas('error', __('Notification resend is paused for safety. Review the original attempt.'));
        $this->assertAuditSafe(AdminActivityLog::where('action', 'dispatch_log_retry_blocked')->latest('id')->firstOrFail());
        $response = $this->post(route('admin.settings.notifications.test-send'), [
            'order_id' => $order->id, 'event' => 'order_status_updated', 'channel' => 'email', 'locale' => 'en', 'test_email' => self::SECRET,
        ]);
        $this->assertTarget($response, 'notifications.test-send');
        $response->assertSessionHas('error', __('Real-order email test sends are paused for privacy.'));
        $this->assertSame($before, $log->fresh()->getRawOriginal());
        $this->assertSame(0, AdminActivityLog::where('action', 'test_sent')->count());

        NotificationAutomationRule::query()->update(['is_active' => false]);
        $response = $this->post(route('admin.settings.notifications.run-escalation', $log));
        $this->assertTarget($response, 'notifications.run-escalation');
        $response->assertSessionHas('error', __('No active automation rules matched this notification log yet.'));
        $rule = NotificationAutomationRule::create(['name' => self::SECRET, 'trigger_status' => 'failed',
            'source_channel' => 'email', 'action_type' => 'retry_same_channel', 'is_active' => true,
            'delay_minutes' => 0, 'max_attempts' => 3, 'sort_order' => 1, 'escalation_level' => 1]);
        $response = $this->post(route('admin.settings.notifications.run-escalation', $log));
        $this->assertTarget($response, 'notifications.run-escalation');
        $response->assertSessionHas('error', __('Notification resend is paused for safety. Review the original attempt.'));
        $rule->update(['action_type' => 'create_activity']);
        $response = $this->post(route('admin.settings.notifications.run-escalation', $log));
        $this->assertTarget($response, 'notifications.run-escalation');
        $response->assertSessionHas('success', __('Local review activity recorded. No notification was resent.'));
        $activity = AdminActivityLog::where('type', 'notification_escalation')->sole();
        $this->assertAuditSafe($activity);
        $this->assertSame($rule->id, $activity->meta['automation_rule_id']);
        $this->assertSame($log->id, $activity->meta['notification_dispatch_log_id']);
        $this->assertSame($log->event, $activity->meta['event']);
        $this->assertSame($order->id, $activity->subject_id);
        $this->post(route('admin.settings.notifications.run-escalation', $log))->assertSessionHas('error');
        $this->assertSame(1, AdminActivityLog::where('type', 'notification_escalation')->count());
        $this->assertSame(1, Dispatch::where('order_id', $order->id)->count());
        $this->assertSame(self::SECRET, $log->fresh()->meta['attempt_token']);
        $this->assertSame('unknown', $log->fresh()->meta['outcome']);
        $response = $this->post(route('admin.settings.notifications.run-scanner'));
        $this->assertTarget($response, 'notifications.run-scanner');
        $response->assertSessionHas('success');
        $scanner = AdminActivityLog::where('action', 'manual_scanner_run')->sole();
        $this->assertSame(0, $scanner->meta['recovered']);
        $this->assertAuditSafe($scanner);
        foreach (AdminActivityLog::where('action', 'manual_escalation_run')->get() as $row) {
            $this->assertAuditSafe($row);
        }
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
        Notification::assertNothingSent();
    }

    public function test_settings_success_and_audit_do_not_copy_unsanitized_names(): void
    {
        $this->actingAs($this->createSuperAdmin());
        $response = $this->put(route('admin.settings.notifications.update'), ['notification_center_enabled' => '1']);
        $this->assertTarget($response, 'notifications.update');
        $response->assertSessionHas('success');
        $response = $this->post(route('admin.settings.notifications.templates.save'), [
            'event' => 'order_status_updated', 'channel' => 'email', 'locale' => 'en',
            'name' => self::SECRET, 'title' => 'Synthetic', 'subject' => 'Synthetic',
            'body' => 'Synthetic', 'tokens_text' => ':order_number', 'sort_order' => 100, 'is_active' => '1',
        ]);
        $this->assertTarget($response, 'notifications.templates.save');
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('notification_message_templates', ['event' => 'order_status_updated', 'channel' => 'email', 'locale' => 'en', 'name' => self::SECRET]);
        $response = $this->post(route('admin.settings.notifications.automation-rules.save'), [
            'name' => self::SECRET, 'trigger_status' => 'failed', 'action_type' => 'create_activity',
            'escalation_level' => 1, 'is_active' => '1',
            'event' => '', 'source_channel' => '', 'target_channel' => '', 'admin_email' => '', 'notes' => '',
        ]);
        $this->assertTarget($response, 'notifications.automation-rules.save');
        $response->assertSessionHas('success');
        $this->assertDatabaseHas('notification_automation_rules', ['name' => self::SECRET, 'action_type' => 'create_activity']);
        foreach (AdminActivityLog::all() as $row) {
            $this->assertAuditSafe($row);
        }
        $response = $this->put(route('admin.settings.whatsapp.update'), [
            'whatsapp_default_provider' => 'meta', 'whatsapp_fallback_locale' => 'ar', 'whatsapp_meta_graph_version' => 'v23.0',
            'whatsapp_template_order_confirmation_language_ar' => 'ar', 'whatsapp_template_order_confirmation_language_en' => 'en_US',
            'whatsapp_template_order_status_update_language_ar' => 'ar', 'whatsapp_template_order_status_update_language_en' => 'en_US',
            'whatsapp_template_delivery_update_language_ar' => 'ar', 'whatsapp_template_delivery_update_language_en' => 'en_US',
        ]);
        $this->assertTarget($response, 'whatsapp.update');
        $response->assertSessionHas('success');
    }

    public function test_notification_test_send_feedback_preserves_policy_and_sent_only_success(): void
    {
        $this->actingAs($this->createSuperAdmin());
        $order = $this->order();
        $payload = ['order_id' => $order->id, 'event' => 'order_status_updated', 'channel' => 'whatsapp', 'locale' => 'en'];
        $response = $this->post(route('admin.settings.notifications.test-send'), $payload);
        $this->assertTarget($response, 'notifications.test-send');
        $response->assertSessionHas('error', __('Outbound delivery blocked by policy.'));
        $this->assertSame(0, AdminActivityLog::where('action', 'test_sent')->count());

        // Explicit synthetic live mode only after strict fake provider installed.
        $this->app->instance('env', 'production');
        config(['app.env' => 'production', 'outbound.live_whatsapp' => true]);
        $this->wa->shouldNotReceive('sendOrderStatusUpdate');
        $token = Str::random(40);
        $response = $this->withSession(['_token' => $token])->post(route('admin.settings.notifications.test-send'), $payload + ['_token' => $token]);
        $this->assertTarget($response, 'notifications.test-send');
        $response->assertSessionHas('error', WhatsAppRecipientPolicy::feedback());
        $this->assertSame(0, AdminActivityLog::where('action', 'test_sent')->count());
        $this->app->instance('env', 'testing');
        config(['app.env' => 'testing', 'outbound.live_whatsapp' => false]);
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
    }

    public function test_rbac_csrf_http_status_and_localization_are_preserved(): void
    {
        $admin = $this->createSuperAdmin();
        $order = $this->order();
        $log = $this->waLog($order);
        $role = Role::where('slug', 'support_agent')->firstOrFail();
        $staff = User::factory()->create(['role_as' => 1]);
        $staff->roles()->attach($role);
        $dispatch = Dispatch::create(['order_id' => $order->id, 'event' => 'order_status_updated',
            'channel' => 'email', 'status' => 'failed', 'title' => 'Synthetic', 'message' => 'Synthetic']);
        $parameters = [
            'notifications.run-escalation' => [$dispatch], 'notifications.retry-log' => [$dispatch],
            'notifications.retry-whatsapp-log' => [$log], 'whatsapp.retry' => [$log],
            'whatsapp.order-resend' => [$order],
        ];
        foreach ([$staff->fresh(), User::factory()->create(), null] as $actor) {
            if ($actor) {
                $this->actingAs($actor);
            } else {
                auth()->logout();
            }
            foreach (self::TARGETS as $action => $target) {
                $method = str_ends_with($action, '.update') ? 'PUT' : 'POST';
                $response = $this->call($method, route('admin.settings.'.$action, $parameters[$action] ?? []));
                if (! $actor) {
                    $response->assertRedirect(route('login'));
                } elseif ((int) $actor->role_as === 1) {
                    $response->assertForbidden();
                } else {
                    $response->assertRedirect('/');
                }
            }
        }
        $this->assertSame(0, AdminActivityLog::count());
        $this->actingAs($admin);
        $this->post(route('admin.settings.whatsapp.retry', 99999999))->assertNotFound();
        $this->app->instance('env', 'production');
        config(['app.env' => 'production']);
        $this->post(route('admin.settings.whatsapp.retry', $log))->assertStatus(419);
        $token = Str::random(40);
        $this->wa->shouldNotReceive('retry');
        $this->withSession(['_token' => $token])->post(route('admin.settings.whatsapp.retry', $log), ['_token' => $token])
            ->assertSessionHas('error', WhatsAppRecipientPolicy::feedback());
        $this->app->instance('env', 'testing');
        config(['app.env' => 'testing']);
        $custom = Role::create(['slug' => 'c2b-settings-only', 'name' => 'Synthetic settings operator']);
        $custom->permissions()->attach(Permission::where('slug', 'settings.manage')->firstOrFail());
        foreach ([$custom, Role::where('slug', 'operations_manager')->firstOrFail()] as $role) {
            $operator = User::factory()->create(['role_as' => 1]);
            $operator->roles()->attach($role);
            $this->actingAs($operator->fresh())->withSession(['locale' => 'ar']);
            config(['outbound.live_whatsapp' => true]);
            $this->app->instance('env', 'production'); config(['app.env' => 'production']);
            $this->wa->shouldNotReceive('retry');
            $token = Str::random(40);
            $response = $this->withSession(['_token' => $token])->post(route('admin.settings.whatsapp.retry', $log), ['_token' => $token]);
            $this->assertTarget($response, 'whatsapp.retry');
            $response->assertSessionHas('error', WhatsAppRecipientPolicy::feedback());
            $this->assertNotSame('WhatsApp recipient not authorized; sending paused.', session('error'));
        }
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
    }
}
