<?php

namespace Tests\Feature;

use App\Mail\OrderUpdateMail;
use App\Models\NotificationDispatchLog as Dispatch;
use App\Models\Order;
use App\Models\User;
use App\Services\Auth\PendingEmailChange;
use App\Services\Auth\AccountIdentityLifecycle;
use App\Services\Commerce\OrderEmailRecipientPolicy as Policy;
use App\Services\Commerce\OrderNotificationOccurrence as Occurrence;
use App\Services\Commerce\OrderNotificationService as Dispatcher;
use App\Services\Commerce\NotificationTemplateService;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use ReflectionMethod;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class OrderEmailRecipientOwnershipTest extends TestCase
{
    private static bool $migrated = false;
    private bool $ready = false;

    protected function setUp(): void
    {
        parent::setUp();
        if (! app()->environment('testing') || getenv('GITHUB_ACTIONS') !== 'true') {
            $this->markTestSkipped('Requires disposable GitHub Actions MySQL.');
        }
        $this->assertSame('mysql', config('database.default'));
        $this->assertSame('127.0.0.1', config('database.connections.mysql.host'));
        $this->assertSame('dynamic_test', config('database.connections.mysql.database'));
        $this->assertSame('array', config('mail.default'));
        $this->assertSame(0, DB::transactionLevel());
        if (! self::$migrated) {
            $this->assertSame(0, Artisan::call('migrate:fresh', ['--force' => true]));
            self::$migrated = true;
        }
        RefreshDatabaseState::$migrated = false;
        $this->ready = true;
        Http::preventStrayRequests();
        Mail::fake();
        Notification::fake();
        Queue::fake();
    }

    protected function tearDown(): void
    {
        if ($this->ready) {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            RefreshDatabaseState::$migrated = false;
        }
        parent::tearDown();
    }

    private function permitFakeMail(): void
    {
        // Only after installing MailFake; no actual production transport.
        $this->app->instance('env', 'production');
        config(['app.env' => 'production', 'outbound.live_email' => true, 'mail.default' => 'smtp']);
    }

    private function order(?User $owner, array $overrides = []): Order
    {
        return Order::create(array_merge([
            'user_id' => $owner?->id, 'sales_channel' => 'storefront',
            'order_number' => 'C1-'.Str::random(12), 'status' => 'processing',
            'customer_name' => 'Synthetic', 'customer_email' => $owner?->email,
            'customer_phone' => '01000000000', 'shipping_address_line_1' => 'Test street',
            'shipping_city' => 'Cairo', 'shipping_country' => 'Egypt',
        ], $overrides))->fresh(['user']);
    }

    private function dispatch(Order $snapshot, array $channels = ['email'], ?Dispatcher $service = null): Dispatch
    {
        $identity = Occurrence::status((int) $snapshot->id, 'pending', 'processing');
        ($service ?? app(Dispatcher::class))->dispatch($identity->event, $snapshot,
            ['channels' => $channels, 'title' => 'Synthetic', 'message' => 'Synthetic body'], $identity);

        return Dispatch::where('order_id', $snapshot->id)->where('channel', 'email')->sole();
    }

    private function assertDenied(Dispatch $log): void
    {
        $this->assertSame('skipped', $log->status);
        $this->assertSame(Policy::DENIED, $log->error_message);
        $this->assertSame('recipient_denied', $log->meta['outcome']);
        $this->assertSame(1, $log->meta['recipient_decision']['version']);
        $this->assertSame(Policy::DENIED, $log->meta['recipient_decision']['reason']);
        $this->assertNull($log->recipient);
        $this->assertSame('', $log->message);
        $this->assertNull($log->sent_at);
        $this->assertFalse(app(Dispatcher::class)->retryDispatchLog($log)['ok']);
    }

    public function test_matching_verified_customer_and_pending_address_use_only_active_mailbox(): void
    {
        $owner = User::factory()->create();
        $owner->forceFill(['pending_email' => 'pending-c1@example.test', 'pending_email_nonce' => Str::random(64),
            'pending_email_expires_at' => now()->addHour()])->save();
        $order = $this->order($owner);
        $this->permitFakeMail();
        // MailFake snapshots the default driver at construction.
        $this->assertTrue(Mail::isFake());
        Mail::assertNothingOutgoing();
        Mail::fake();
        $this->assertTrue(Mail::isFake());
        $log = $this->dispatch($order, ['database', 'email']);
        $this->assertSame($owner->email, $log->recipient);
        $this->assertSame('authorized', $log->meta['recipient_decision']['reason']);
        $this->assertSame((int) $owner->id, $log->meta['recipient_decision']['owner_id']);
        $this->assertSame('unknown', $log->meta['outcome']); // Fake is not transport acceptance.
        $mail = Mail::sent(OrderUpdateMail::class)->sole();
        $this->assertTrue($mail->hasTo($owner->email));
        $this->assertFalse($mail->hasTo('pending-c1@example.test'));
        $this->assertSame('processing', $mail->order->status);
        $this->assertSame('smtp', $mail->mailer);
        Mail::assertNotQueued(OrderUpdateMail::class);
        Notification::assertSentTo($owner, \App\Notifications\OrderStatusChangedNotification::class);
        $this->dispatch($order);
        Mail::assertSentCount(1);
        Queue::assertNothingPushed();
    }

    public function test_unverified_guest_pos_staff_mismatch_and_stale_owner_fail_closed(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $unverified = User::factory()->unverified()->create();
        $staff = User::factory()->create(['role_as' => 1]);
        $orders = [
            $this->order(null, ['customer_email' => 'guest-c1@example.test']),
            $this->order($owner, ['sales_channel' => 'pos']),
            $this->order(null, ['sales_channel' => 'pos']),
            $this->order($unverified), $this->order($staff),
            $this->order($owner, ['customer_email' => 'wrong-c1@example.test']),
            $this->order($owner, ['customer_email' => '']),
        ];
        $stale = $this->order($owner);
        $stale->fresh()->update(['user_id' => $other->id]);
        $orders[] = $stale;
        $missingVersion = $this->order($owner);
        $missingVersion->user->offsetUnset('email_identity_version');
        $orders[] = $missingVersion;
        $this->permitFakeMail();
        foreach ($orders as $order) {
            $log = $this->dispatch($order);
            $this->assertDenied($log);
            $before = $log->fresh()->getRawOriginal();
            $this->dispatch($order);
            $this->assertSame($before, $log->fresh()->getRawOriginal());
        }
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
    }

    private function confirm(User $owner, string $target): User
    {
        // Prepare synthetic pending state; exercise the actual signed,
        // password-protected confirm service and unique identity mutation.
        $nonce = bin2hex(random_bytes(32));
        $owner->fresh()->forceFill(['pending_email' => $target,
            'pending_email_nonce' => $nonce, 'pending_email_expires_at' => now()->addHour()])->save();
        $url = URL::temporarySignedRoute('account.email.confirm', now()->addMinutes(30),
            ['id' => $owner->id, 'nonce' => $nonce, 'hash' => hash('sha256', $target)]);
        $request = Request::create($url, 'POST', ['current_password' => 'password']);
        $request->setUserResolver(fn () => $owner);
        app(PendingEmailChange::class)->confirm($request, (string) $owner->id, $nonce);

        return $owner->fresh();
    }

    public function test_secure_change_reassignment_aba_and_credential_generation(): void
    {
        $owner = User::factory()->create();
        $a = $owner->email;
        $old = $this->order($owner);
        $aba = $this->order($owner);
        $owner = $this->confirm($owner, 'confirmed-c1@example.test');
        $this->assertSame(1, $owner->email_identity_version);
        $newOwner = User::factory()->create(['email' => $a]);
        $this->assertNotSame($owner->id, $newOwner->id);
        $this->permitFakeMail();
        $this->assertDenied($this->dispatch($old));
        $this->app->instance('env', 'testing');
        config(['app.env' => 'testing', 'outbound.live_email' => false, 'mail.default' => 'array']);
        $this->confirm($newOwner, 'released-c1@example.test');
        $owner = $this->confirm($owner, $a);
        $this->assertSame(2, $owner->email_identity_version);
        $credentialStale = $this->order($owner);
        DB::transaction(function () use ($owner): void {
            $locked = User::whereKey($owner->id)->lockForUpdate()->firstOrFail();
            AccountIdentityLifecycle::resetCredentials($locked);
        });
        $this->permitFakeMail();
        $this->assertDenied($this->dispatch($aba));
        $this->assertDenied($this->dispatch($credentialStale));
        $freshEvent = $this->order($owner->fresh());
        $this->assertSame('authorized', $this->dispatch($freshEvent)->meta['recipient_decision']['reason']);
        Mail::assertSent(OrderUpdateMail::class, 1);
        $this->assertTrue(Mail::sent(OrderUpdateMail::class)->sole()->hasTo($a));
    }

    public function test_change_after_claim_denies_and_redacts_new_attempt_without_reopening(): void
    {
        $owner = User::factory()->create();
        $order = $this->order($owner);
        $service = app(RecipientDriftDispatcher::class);
        $this->permitFakeMail();
        $log = $this->dispatch($order, ['email'], $service);
        $this->assertDenied($log);
        $this->assertSame('after-claim-c1@example.test', $owner->fresh()->email);
        $before = $log->fresh()->getRawOriginal();
        $this->dispatch($order);
        $this->assertSame($before, $log->fresh()->getRawOriginal());
        $this->assertSame($owner->email, $order->fresh()->customer_email);
        Mail::assertNothingOutgoing();
    }

    public function test_actual_mysql_waiting_claim_and_final_check_observe_committed_identity_change(): void
    {
        $this->permitFakeMail();
        foreach (['claim', 'leaf'] as $phase) {
            $owner = User::factory()->create();
            $order = $this->order($owner);
            $identity = Occurrence::status((int) $order->id, 'pending', 'processing');
            $claimId = 0;
            if ($phase === 'leaf') {
                [$claim] = (new ReflectionMethod(Dispatcher::class, 'claimDispatch'))->invoke(
                    app(Dispatcher::class), $identity->event, 'email', $order, 'Synthetic', 'Synthetic', [], $identity);
                $claimId = $claim->id;
            }
            $worker = null;
            try {
                DB::beginTransaction();
                User::whereKey($owner->id)->lockForUpdate()->firstOrFail();
                $worker = $this->worker($order, $claimId);
                $worker->start();
                $deadline = microtime(true) + 12;
                do {
                    if (preg_match('/READY (\d+)/', $worker->getOutput(), $matches)) {
                        break;
                    }
                    $this->assertTrue($worker->isRunning(), $worker->getErrorOutput());
                    usleep(20000);
                } while (microtime(true) < $deadline);
                $this->assertNotEmpty($matches);
                $deadline = microtime(true) + 12;
                do {
                    $waiting = (int) DB::selectOne('SELECT COUNT(*) AS waiting FROM performance_schema.data_lock_waits w JOIN performance_schema.threads t ON t.THREAD_ID = w.REQUESTING_THREAD_ID WHERE t.PROCESSLIST_ID = ?', [(int) $matches[1]])->waiting;
                    if ($waiting > 0) {
                        break;
                    }
                    $this->assertTrue($worker->isRunning(), $worker->getErrorOutput());
                    usleep(20000);
                } while (microtime(true) < $deadline);
                $this->assertGreaterThan(0, $waiting, 'Actual MySQL lock wait required.');
                $locked = $owner->fresh();
                $locked->forceFill(['email' => 'changed-'.Str::random(12).'@example.test',
                    'email_identity_version' => $locked->email_identity_version + 1])->save();
                DB::commit();
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput());
                $this->assertStringContainsString('DENIED_NO_MAIL', $worker->getOutput());
                $log = Dispatch::where('order_id', $order->id)->sole();
                if ($phase === 'claim') {
                    $this->assertDenied($log);
                } else {
                    // Direct leaf has no outcome authority; dispatch owns finalization.
                    $this->assertSame('in_flight', $log->meta['outcome']);
                }
            } finally {
                while (DB::transactionLevel() > 0) {
                    DB::rollBack();
                }
                if ($worker?->isRunning()) {
                    $worker->stop();
                }
            }
        }
    }

    private function worker(Order $order, int $claimId): Process
    {
        $code = <<<'PHP'
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || getenv('GITHUB_ACTIONS') !== 'true'
    || config('database.default') !== 'mysql' || config('database.connections.mysql.host') !== '127.0.0.1'
    || config('database.connections.mysql.database') !== 'dynamic_test' || config('mail.default') !== 'array') {exit(91);}
Illuminate\Support\Facades\Http::preventStrayRequests();
Illuminate\Support\Facades\Mail::fake();
Illuminate\Support\Facades\Notification::fake();
Illuminate\Support\Facades\Queue::fake();
$app->instance('env','production');
config(['app.env'=>'production','outbound.live_email'=>true,'mail.default'=>'smtp']);
$order = App\Models\Order::with('user')->findOrFail((int)$argv[1]);
$identity = App\Services\Commerce\OrderNotificationOccurrence::status((int)$order->id,'pending','processing');
$service = app(App\Services\Commerce\OrderNotificationService::class);
$claim = (int)$argv[2] ? App\Models\NotificationDispatchLog::findOrFail((int)$argv[2]) : null;
echo 'READY '.Illuminate\Support\Facades\DB::selectOne('SELECT CONNECTION_ID() AS id')->id.PHP_EOL;
if ($claim) {
    $result = (new ReflectionMethod($service,'sendEmail'))->invoke($service,$identity->event,$order,'Synthetic','Synthetic',$claim,$claim->meta['attempt_token']);
    if ($result !== App\Services\Commerce\OrderEmailRecipientPolicy::DENIED) exit(92);
} else {
    $service->dispatch($identity->event,$order,['channels'=>['email']],$identity);
    if (App\Models\NotificationDispatchLog::where('order_id',$order->id)->sole()->meta['outcome'] !== 'recipient_denied') exit(93);
}
Illuminate\Support\Facades\Mail::assertNothingOutgoing();
Illuminate\Support\Facades\Queue::assertNothingPushed();
echo 'DENIED_NO_MAIL'.PHP_EOL;
PHP;
        return new Process([PHP_BINARY, '-r', $code, (string) $order->id, (string) $claimId], base_path(), [
            'APP_ENV' => 'testing', 'MAIL_MAILER' => 'array', 'QUEUE_CONNECTION' => 'sync',
            'OUTBOUND_LIVE_EMAIL' => 'false', 'OUTBOUND_LIVE_WHATSAPP' => 'false',
        ], null, 35);
    }

    public function test_admin_real_order_email_test_is_denied_service_and_route_and_no_override_flash(): void
    {
        $owner = User::factory()->create();
        $order = $this->order($owner);
        $admin = $this->createSuperAdmin();
        $this->permitFakeMail();
        foreach ([null, $owner->email, 'override-c1@example.test'] as $override) {
            try {
                app(NotificationTemplateService::class)->sendTest($order, Dispatcher::EVENT_STATUS_UPDATED, 'email', 'en', $override);
                $this->fail('Real-order email test must be denied.');
            } catch (\RuntimeException $e) {
                $this->assertSame(__('Real-order email test sends are paused for privacy.'), $e->getMessage());
            }
        }
        $payload = ['order_id' => $order->id, 'event' => Dispatcher::EVENT_STATUS_UPDATED,
            'channel' => 'email', 'locale' => 'en', 'test_email' => 'override-c1@example.test'];
        $this->actingAs($admin);
        // Synthetic production policy makes real CSRF validation active.
        $token = Str::random(40);
        $this->withSession(['_token' => $token])
            ->post(route('admin.settings.notifications.test-send'), $payload + ['_token' => $token])
            ->assertRedirect()->assertSessionHas('error', __('Real-order email test sends are paused for privacy.'));
        $this->assertNull(session('success'));
        $token = Str::random(40);
        $this->withSession(['_token' => $token])
            ->post(route('admin.settings.notifications.test-send'), array_merge($payload, ['event' => 'invalid', '_token' => $token]))
            ->assertSessionHasErrors('event');
        $this->assertNull(session()->getOldInput('test_email'));
        $token = Str::random(40);
        $this->actingAs($owner)->withSession(['_token' => $token])
            ->post(route('admin.settings.notifications.test-send'), $payload + ['_token' => $token])->assertRedirect('/');
        $this->assertSame(0, Dispatch::where('order_id', $order->id)->count());
        $this->assertSame(0, \App\Models\AdminActivityLog::where('type', 'notification_test_send')->where('subject_id', $order->id)->count());
        app()->setLocale('ar');
        $this->assertNotSame('Real-order email test sends are paused for privacy.', __('Real-order email test sends are paused for privacy.'));
        Mail::assertNothingOutgoing();
        Queue::assertNothingPushed();
    }

    public function test_email_transport_failure_is_unknown_and_raw_diagnostics_not_stored(): void
    {
        $order = $this->order(User::factory()->create());
        $this->permitFakeMail();
        Log::spy();
        Mail::shouldReceive('to')->once()->with($order->customer_email)->andThrow(new \RuntimeException('private-c1@example.test secret-transport-detail'));
        $log = $this->dispatch($order);
        $this->assertSame('failed', $log->status);
        $this->assertSame('unknown', $log->meta['outcome']);
        $this->assertSame('email_attempt_failed', $log->error_message);
        Log::shouldHaveReceived('warning')->withArgs(fn ($message, $context) => $message === 'Order notification channel failed.'
            && $context['error'] === \RuntimeException::class)->once();
        Queue::assertNothingPushed();
    }
}

/** Changes only synthetic identity state after the real claim has committed. */
class RecipientDriftDispatcher extends Dispatcher
{
    protected function sendEmail(string $event, Order $order, string $title, string $message, ?Dispatch $claim = null, ?string $attemptToken = null): bool|string
    {
        if (DB::transactionLevel() !== 0 || ! $claim?->fresh()) {
            throw new \RuntimeException('Claim not committed.');
        }
        DB::transaction(function () use ($order): void {
            $user = User::whereKey($order->user_id)->lockForUpdate()->firstOrFail();
            $user->forceFill(['email' => 'after-claim-c1@example.test',
                'email_identity_version' => $user->email_identity_version + 1])->save();
        });

        return parent::sendEmail($event, $order, $title, $message, $claim, $attemptToken);
    }
}
