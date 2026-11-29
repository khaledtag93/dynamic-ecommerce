<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\AccountIdentityLifecycle;
use App\Services\Growth\GrowthValidationDemoService;
use App\Services\Auth\PendingEmailChange;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Http\Request;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class SecureEmailChangeConcurrencyTest extends TestCase
{
    public function test_mysql_upgrade_rollback_and_independent_http_request_races(): void
    {
        if (! app()->environment('testing') || getenv('GITHUB_ACTIONS') !== 'true') {
            $this->markTestSkipped('Requires the disposable GitHub Actions MySQL service.');
        }
        $this->assertSame('mysql', config('database.default'));
        $this->assertSame('127.0.0.1', config('database.connections.mysql.host'));
        $this->assertSame('dynamic_test', config('database.connections.mysql.database'));
        $this->assertSame('array', config('mail.default'));
        $this->assertSame(0, DB::transactionLevel());
        $this->assertSame(0, Artisan::call('migrate:fresh', ['--force' => true]));
        RefreshDatabaseState::$migrated = false;

        Http::preventStrayRequests();
        $path = storage_path('framework/cache/pending-email-races/'.Str::uuid());
        config(['cache.stores.email_verification.path' => $path, 'cache.stores.email_verification.lock_path' => $path]);
        Cache::purge('email_verification');
        $transport = Mail::mailer()->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        try {
            $migration = require database_path('migrations/2026_11_29_000000_add_pending_email_change_to_users.php');
            $legacy = User::factory()->create(['email' => 'race-legacy@example.test'])->fresh();
            $migration->down();
            try {
                $this->assertFalse(Schema::hasColumn('users', 'pending_email'));
                $this->assertFalse(Schema::hasColumn('users', 'pending_email_expires_at'));
                $this->assertFalse(Schema::hasColumn('users', 'pending_email_nonce'));
                $this->assertFalse(Schema::hasColumn('users', 'email_identity_version'));
                $this->assertSame($legacy->email, DB::table('users')->where('id', $legacy->id)->value('email'));
            } finally {
                $migration->up();
            }
            $this->assertSame(0, $legacy->fresh()->email_identity_version);
            $this->assertNull($legacy->fresh()->pending_email);
            $this->assertTrue($legacy->fresh()->email_verified_at->equalTo($legacy->email_verified_at));

            $one = User::factory()->create(['email' => 'race-one@example.test']);
            $link = $this->prepare($one, 'race-one-new@example.test', $transport);
            $payload = ['url' => $link, 'user_id' => $one->id, 'payload' => ['current_password' => 'password']];
            $results = $this->race([$one->id], [$payload, $payload]);
            $statuses = array_column($results, 'status');
            sort($statuses);
            $this->assertSame([302, 403], $statuses);
            $this->assertSame(1, array_sum(array_column($results, 'mail_count')));
            $this->assertSame('race-one-new@example.test', $one->fresh()->email);
            $this->assertSame(1, $one->fresh()->email_identity_version);
            $this->assertNull($one->fresh()->pending_email);

            $left = User::factory()->create(['email' => 'race-left@example.test']);
            $right = User::factory()->create(['email' => 'race-right@example.test']);
            $target = 'race-shared@example.test';
            $leftLink = $this->prepare($left, $target, $transport);
            $rightLink = $this->prepare($right, $target, $transport);
            $results = $this->race([$left->id, $right->id], [
                ['url' => $leftLink, 'user_id' => $left->id, 'payload' => ['current_password' => 'password']],
                ['url' => $rightLink, 'user_id' => $right->id, 'payload' => ['current_password' => 'password']],
            ]);
            $statuses = array_column($results, 'status');
            sort($statuses);
            $this->assertSame([302, 422], $statuses);
            $this->assertSame(1, array_sum(array_column($results, 'mail_count')));
            $this->assertSame(1, User::query()->where('email', $target)->count());
            $loser = $left->fresh()->email === $target ? $right->fresh() : $left->fresh();
            $this->assertSame($target, $loser->pending_email);
            $this->assertSame(0, $loser->email_identity_version);

            $old = 'race-reset-old@example.test';
            $new = 'race-reset-new@example.test';
            $owner = User::factory()->unverified()->create(['email' => $old]);
            Auth::guard('web')->forgetUser();
            session()->invalidate();
            $this->post(route('password.email'), ['email' => $old])->assertSessionHas('status', trans('passwords.sent'));
            $token = rawurldecode(basename(parse_url($this->captured($transport, '/password/reset/', $old), PHP_URL_PATH)));
            $link = $this->prepare($owner, $new, $transport);
            $nonce = $owner->fresh()->pending_email_nonce;
            $reassigned = null;
            $results = $this->race([$owner->id], [
                ['url' => route('password.email'), 'payload' => ['email' => $old]],
                ['url' => route('password.update'), 'payload' => [
                    'email' => $old, 'token' => $token, 'password' => 'race-new-password-123',
                    'password_confirmation' => 'race-new-password-123',
                ]],
            ], function () use ($owner, $old, $link, $nonce, &$reassigned): void {
                // The old address is unverified: the nested test transaction cannot send a notice.
                $request = Request::create($link, 'POST', ['current_password' => 'password']);
                $request->setUserResolver(fn () => $owner);
                app(PendingEmailChange::class)->confirm($request, (string) $owner->id, $nonce);
                $reassigned = User::factory()->create(['email' => $old]);
            });
            $this->assertSame([200, 422], array_column($results, 'status'));
            $this->assertSame(0, array_sum(array_column($results, 'mail_count')));
            $this->assertSame($new, $owner->fresh()->email);
            $this->assertTrue(Hash::check('password', $owner->fresh()->password));
            $this->assertTrue(Hash::check('password', $reassigned->fresh()->password));
            $this->assertFalse(Password::broker()->tokenExists($reassigned->fresh(), $token));
            $this->assertFalse(DB::table(config('auth.passwords.users.table'))->whereIn('email', [$old, $new])->exists());

            // Real HTTP reset workers capture the previous owner before waiting
            // on the exact user lock, then Growth deletes and recreates it.
            $demoEmail = 'growth-demo-cart+growth_validation_demo@example.com';
            $demo = User::factory()->create(['email' => $demoEmail]);
            $token = Password::broker()->createToken($demo);
            $recreated = null;
            $resetPayload = ['email' => $demoEmail, 'token' => $token,
                'password' => 'race-recovery-password', 'password_confirmation' => 'race-recovery-password'];
            $results = $this->race([$demo->id], [
                ['url' => route('password.email'), 'payload' => ['email' => $demoEmail]],
                ['url' => route('password.update'), 'payload' => $resetPayload],
            ], function () use ($demoEmail, &$recreated): void {
                app(GrowthValidationDemoService::class)->clear();
                $recreated = AccountIdentityLifecycle::create([
                    'name' => 'Replacement', 'email' => $demoEmail, 'password' => 'password',
                ]);
            });
            $this->assertSame([200, 422], array_column($results, 'status'));
            $this->assertSame(0, array_sum(array_column($results, 'mail_count')));
            $this->assertNotSame($demo->id, $recreated->id);
            $this->assertNull($demo->fresh());
            $this->assertFalse(Password::broker()->tokenExists($recreated, $token));
            $this->assertTrue(Hash::check('password', $recreated->fresh()->password));

            // Reseed keeps the owner but invalidates the old recovery epoch
            // and pending confirmation, even if the password remains equal.
            $token = Password::broker()->createToken($recreated);
            $pending = $this->prepare($recreated, 'race-demo-new@example.test', $transport);
            $resetPayload['token'] = $token;
            $results = $this->race([$recreated->id], [
                ['url' => route('password.email'), 'payload' => ['email' => $demoEmail]],
                ['url' => route('password.update'), 'payload' => $resetPayload],
                ['url' => $pending, 'user_id' => $recreated->id, 'payload' => ['current_password' => 'password']],
            ], function (): void {
                app(GrowthValidationDemoService::class)->seed();
            });
            $this->assertSame([200, 422, 403], array_column($results, 'status'));
            $this->assertSame(0, array_sum(array_column($results, 'mail_count')));
            $this->assertSame($demoEmail, $recreated->fresh()->email);
            $this->assertNull($recreated->fresh()->pending_email);
            $this->assertSame(1, $recreated->fresh()->email_identity_version);
            $this->assertFalse(Password::broker()->tokenExists($recreated->fresh(), $token));

            // A real registration races an uncommitted new owner. Its failed
            // INSERT must not delete the winner's newly issued reset token.
            $winner = null;
            $winnerToken = null;
            $sameEmail = 'race-registration@example.test';
            $results = $this->race([], [[
                'url' => route('register'),
                'payload' => ['name' => 'Racing signup', 'email' => $sameEmail,
                    'password' => 'password', 'password_confirmation' => 'password'],
            ]], null, function () use (&$winner, &$winnerToken, $sameEmail): void {
                $winner = AccountIdentityLifecycle::create([
                    'name' => 'First signup', 'email' => $sameEmail, 'password' => 'password',
                ]);
                $winnerToken = Password::broker()->createToken($winner);
            });
            $this->assertSame([422], array_column($results, 'status'));
            $this->assertSame(0, array_sum(array_column($results, 'mail_count')));
            $this->assertSame(1, User::query()->where('email', $sameEmail)->count());
            $this->assertTrue(Password::broker()->tokenExists($winner->fresh(), $winnerToken));
        } finally {
            $transport->flush();
            File::deleteDirectory($path);
            RefreshDatabaseState::$migrated = false;
        }
    }

    private function prepare(User $user, string $email, ArrayTransport $transport): string
    {
        $this->actingAs($user)->patchJson(route('account.profile.update'), [
            'name' => $user->name, 'email' => $email, 'current_password' => 'password',
        ])->assertOk()->assertJsonPath('pending_email_change.email', $email);

        return $this->captured($transport, '/account/email/confirm/', $email);
    }

    private function captured(ArrayTransport $transport, string $path, string $recipient): string
    {
        $message = $transport->messages()->last();
        $this->assertSame($recipient, $message->getEnvelope()->getRecipients()[0]->getAddress());
        $doc = new DOMDocument;
        $this->assertTrue(@$doc->loadHTML($message->getOriginalMessage()->getHtmlBody(), LIBXML_NONET));
        $links = [];
        foreach ((new DOMXPath($doc))->query('//a[@href]') as $anchor) {
            $href = $anchor->getAttribute('href');
            if (str_starts_with($href, rtrim(config('app.url'), '/').$path)) {
                $links[$href] = true;
            }
        }
        $this->assertCount(1, $links);

        return array_key_first($links);
    }

    private function race(array $ids, array $requests, ?callable $beforeRelease = null, ?callable $beforeStart = null): array
    {
        $processes = [];
        DB::beginTransaction();
        try {
            if ($ids) {
                User::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            }
            if ($beforeStart) {
                $beforeStart();
            }
            foreach ($requests as $request) {
                $process = new Process([PHP_BINARY, base_path('tests/Support/secure_email_race_worker.php')], base_path(), [
                    'APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'APP_URL' => config('app.url'),
                    'MAIL_MAILER' => 'array', 'SESSION_DRIVER' => 'array', 'CACHE_DRIVER' => 'array',
                    'QUEUE_CONNECTION' => 'sync', 'BCRYPT_ROUNDS' => '4',
                ], json_encode($request, JSON_THROW_ON_ERROR), 35);
                $process->start();
                $processes[] = $process;
            }
            foreach ($processes as $process) {
                $deadline = microtime(true) + 12;
                do {
                    if (preg_match('/READY (\d+)/', $process->getOutput(), $matches)) {
                        break;
                    }
                    $this->assertTrue($process->isRunning(), 'Race worker stopped before barrier.');
                    usleep(20000);
                } while (microtime(true) < $deadline);
                $this->assertNotEmpty($matches, 'Race worker did not reach barrier.');
                $connection = (int) $matches[1];
                $deadline = microtime(true) + 12;
                do {
                    $waiting = (int) DB::selectOne('SELECT COUNT(*) AS waiting FROM performance_schema.data_lock_waits w JOIN performance_schema.threads t ON t.THREAD_ID = w.REQUESTING_THREAD_ID WHERE t.PROCESSLIST_ID = ?', [$connection])->waiting;
                    if ($waiting > 0) {
                        break;
                    }
                    $this->assertTrue($process->isRunning(), 'Race worker stopped without waiting on a row lock.');
                    usleep(20000);
                } while (microtime(true) < $deadline);
                $this->assertGreaterThan(0, $waiting, 'Expected a genuine MySQL row-lock wait.');
            }
            if ($beforeRelease) {
                $beforeRelease();
            }
            DB::commit();
            $results = [];
            foreach ($processes as $process) {
                $this->assertSame(0, $process->wait(), 'Race worker failed.');
                $this->assertSame(1, preg_match('/RESULT (\{[^\r\n]+\})/', $process->getOutput(), $matches));
                $results[] = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
            }

            return $results;
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(1);
                }
            }
        }
    }
}
