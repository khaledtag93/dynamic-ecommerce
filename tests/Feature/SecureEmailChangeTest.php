<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class SecureEmailChangeTest extends TestCase
{
    use RefreshDatabase;

    private string $limiterPath;
    private ArrayTransport $transport;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('array', config('mail.default'));
        Http::preventStrayRequests();
        $this->limiterPath = storage_path('framework/cache/pending-email-tests/'.Str::uuid());
        config([
            'cache.stores.email_verification.path' => $this->limiterPath,
            'cache.stores.email_verification.lock_path' => $this->limiterPath,
        ]);
        Cache::purge('email_verification');
        $this->transport = Mail::mailer()->getSymfonyTransport();
    }

    protected function tearDown(): void
    {
        if (isset($this->transport)) {
            $this->transport->flush();
        }
        if (isset($this->limiterPath)) {
            File::deleteDirectory($this->limiterPath);
        }
        parent::tearDown();
    }

    public function test_real_confirmation_preserves_active_identity_until_password_protected_commit_and_invalidates_old_reset(): void
    {
        $a = 'active-r22b@example.test';
        $b = 'pending-r22b@example.test';
        $user = User::factory()->create(['email' => $a]);
        $verifiedAt = $user->fresh()->email_verified_at;
        $resetToken = $this->issueReset($a);

        $this->login($a);
        $link = $this->requestChange($user, $b);
        $this->assertSame($a, $user->fresh()->email);
        $this->assertTrue($verifiedAt->equalTo($user->fresh()->email_verified_at));
        $this->assertTrue(Password::broker()->tokenExists($user->fresh(), $resetToken));
        $this->assertArrayNotHasKey('pending_email', $user->fresh()->toArray());
        $this->assertArrayNotHasKey('pending_email_nonce', $user->fresh()->toArray());
        $this->assertArrayNotHasKey('email_identity_version', $user->fresh()->toArray());

        $this->get($link)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', $this->get($link)->headers->get('Cache-Control'));
        $this->assertSame($a, $user->fresh()->email);
        $this->post($link, ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->assertSame($a, $user->fresh()->email);

        $other = User::factory()->create();
        $this->freshAuthenticatedBrowser($other);
        $this->get($link)->assertForbidden();
        $this->post($link, ['current_password' => 'password'])->assertForbidden();
        $this->freshAuthenticatedBrowser($user->fresh());
        $this->get($link.'&tampered=1')->assertForbidden();
        $foreign = str_replace(rtrim(config('app.url'), '/'), 'http://wrong-origin.example.test', $link);
        $this->get($foreign)->assertForbidden();

        $this->guestBrowser();
        $count = $this->transport->messages()->count();
        $this->post(route('password.email'), ['email' => $b])->assertSessionHas('status', trans('passwords.sent'));
        $this->assertCount($count, $this->transport->messages());
        $this->post(route('login'), ['email' => $b, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->withCookie(config('session.cookie'), session()->getId())->get($link)->assertRedirect(route('login'));
        $this->assertGuest();
        $login = $this->withCookie(config('session.cookie'), session()->getId())
            ->post(route('login'), ['email' => $a, 'password' => 'password']);
        $this->assertTrue($login->headers->get('Location') === $link);
        $this->assertAuthenticatedAs($user);

        $this->get($link)->assertOk();
        $this->post($link, ['current_password' => 'password'])->assertRedirect(route('account.index'));
        $fresh = $user->fresh();
        $this->assertSame($b, $fresh->email);
        $this->assertNotNull($fresh->email_verified_at);
        $this->assertSame(1, $fresh->email_identity_version);
        $this->assertNull($fresh->pending_email);
        $this->assertNull($fresh->pending_email_nonce);
        $this->assertNull($fresh->pending_email_expires_at);
        $this->assertFalse(Password::broker()->tokenExists($fresh, $resetToken));
        $notice = $this->transport->messages()->last();
        $this->assertSame($a, $notice->getEnvelope()->getRecipients()[0]->getAddress());
        $this->assertSame(__('Your account email has changed'), $notice->getOriginalMessage()->getSubject());
        $this->assertStringNotContainsString($b, $notice->getOriginalMessage()->getHtmlBody());
        $this->assertCount($count + 1, $this->transport->messages());
        $this->get($link)->assertForbidden();
        $this->post($link, ['current_password' => 'password'])->assertForbidden();
        $this->assertCount($count + 1, $this->transport->messages());

        $this->guestBrowser();
        $this->post(route('login'), ['email' => $a, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->login($b);
        $this->assertAuthenticatedAs($user);
        $this->guestBrowser();
        $reused = User::factory()->create(['email' => $a]);
        $newOwnerToken = $this->issueReset($a);
        $this->redeemReset($a, $resetToken)->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertTrue(Password::broker()->tokenExists($reused->fresh(), $newOwnerToken));
        $this->assertTrue(Hash::check('password', $reused->fresh()->password));
        $newToken = $this->issueReset($b);
        $this->redeemReset($b, $newToken)->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_replacement_resend_cancel_expiry_and_shared_budget_invalidate_generations(): void
    {
        $user = User::factory()->create(['email' => 'replacement-active@example.test']);
        $this->actingAs($user);
        $first = $this->requestChange($user, 'replacement-first@example.test');
        $nonce = $user->fresh()->pending_email_nonce;
        $this->patchJson(route('account.profile.update'), [
            'name' => 'Name only', 'email' => $user->email,
        ])->assertOk()->assertJsonPath('pending_email_change.email', 'replacement-first@example.test');
        $this->assertSame('Name only', $user->fresh()->name);
        $this->assertTrue(hash_equals($nonce, $user->fresh()->pending_email_nonce));
        $this->patchJson(route('account.profile.update'), [
            'name' => $user->name, 'email' => 'replacement-second@example.test', 'current_password' => 'password',
        ])->assertOk()->assertJsonPath('message', __('Please wait before requesting another verification link.'))
            ->assertJsonPath('pending_email_change.email', 'replacement-first@example.test');
        $this->assertTrue(hash_equals($nonce, $user->fresh()->pending_email_nonce));
        $this->assertCount(1, $this->transport->messages());

        $this->travel(60)->seconds();
        $second = $this->requestChange($user, 'replacement-second@example.test');
        $this->get($first)->assertForbidden();
        $this->get($second)->assertOk();
        $nonce = $user->fresh()->pending_email_nonce;
        $this->travel(60)->seconds();
        $this->post(route('account.email.resend'), ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->assertTrue(hash_equals($nonce, $user->fresh()->pending_email_nonce));
        $this->post(route('account.email.resend'), ['current_password' => 'password'])->assertRedirect(route('account.index'));
        $resent = $this->capturedLink('/account/email/confirm/', 'replacement-second@example.test');
        $this->assertFalse(hash_equals($nonce, $user->fresh()->pending_email_nonce));
        $this->get($second)->assertForbidden();
        $this->get($resent)->assertOk();
        $this->post(route('account.email.cancel'))->assertRedirect(route('account.index'));
        $this->assertNull($user->fresh()->pending_email);
        $this->get($resent)->assertForbidden();
        $this->assertCount(3, $this->transport->messages());

        $this->travel(60)->seconds();
        $expired = $this->requestChange($user, 'expired-pending@example.test');
        $this->travel(61)->minutes();
        $this->get($expired)->assertForbidden();
        $this->post($expired, ['current_password' => 'password'])->assertForbidden();
        $this->get(route('account.index'))->assertOk()->assertSee(__('This email change has expired. Request a new change.'));
        $this->post(route('account.email.resend'), ['current_password' => 'password'])->assertForbidden();
        $this->assertSame('replacement-active@example.test', $user->fresh()->email);
        $new = $this->requestChange($user, 'replacement-new@example.test');
        $this->get($new)->assertOk();
        $this->get($expired)->assertForbidden();
    }

    public function test_a_to_b_to_a_rejects_pre_upgrade_current_verification_and_old_pending_and_reset_links(): void
    {
        $a = 'roundtrip-a@example.test';
        $b = 'roundtrip-b@example.test';
        $user = User::factory()->unverified()->create(['email' => $a]);
        $reset = $this->issueReset($a);
        $this->actingAs($user->fresh());
        $legacy = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id, 'hash' => sha1($a),
        ]);
        $this->get($legacy)->assertForbidden();
        $this->post(route('verification.resend'))->assertRedirect(route('verification.notice'));
        $current = $this->capturedLink('/email/verify/', $a);
        $this->get($current)->assertRedirect(route('account.index'));
        $this->travel(60)->seconds();
        $first = $this->requestChange($user->fresh(), $b);
        $this->post($first, ['current_password' => 'password'])->assertRedirect(route('account.index'));
        $this->travel(60)->seconds();
        $second = $this->requestChange($user->fresh(), $a);
        $this->post($second, ['current_password' => 'password'])->assertRedirect(route('account.index'));
        $this->assertSame($a, $user->fresh()->email);
        $this->assertSame(2, $user->fresh()->email_identity_version);
        $this->get($current)->assertForbidden();
        $this->get($legacy)->assertForbidden();
        $this->post($first, ['current_password' => 'password'])->assertForbidden();
        $this->post($second, ['current_password' => 'password'])->assertForbidden();
        $this->assertFalse(Password::broker()->tokenExists($user->fresh(), $reset));
    }

    public function test_duplicate_confirmation_does_not_delete_winners_recovery_token(): void
    {
        $one = User::factory()->create();
        $two = User::factory()->create();
        $target = 'shared-pending-target@example.test';
        $oneLink = $this->actingAs($one)->requestChange($one, $target);
        $twoLink = $this->actingAs($two)->requestChange($two, $target);
        $this->actingAs($one)->post($oneLink, ['current_password' => 'password'])->assertRedirect(route('account.index'));
        $this->guestBrowser();
        $token = $this->issueReset($target);
        $this->actingAs($two)->post($twoLink, ['current_password' => 'password'])->assertSessionHasErrors('email');
        $this->assertSame($target, $one->fresh()->email);
        $this->assertSame($two->email, $two->fresh()->email);
        $this->assertSame($target, $two->fresh()->pending_email);
        $this->assertTrue(Password::broker()->tokenExists($one->fresh(), $token));
    }

    public function test_password_reset_and_role_change_cancel_pending_and_legacy_staff_behavior_remains(): void
    {
        $user = User::factory()->create(['email' => 'cancel-on-reset@example.test']);
        $token = $this->issueReset($user->email);
        $link = $this->actingAs($user)->requestChange($user, 'cancel-target@example.test');
        $this->guestBrowser();
        $this->redeemReset($user->email, $token)->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->pending_email);
        $this->get($link)->assertForbidden();

        $customer = User::factory()->create();
        $admin = $this->createSuperAdmin();
        $cashier = Role::query()->where('slug', 'cashier')->firstOrFail();
        $this->freshAuthenticatedBrowser($customer);
        $link = $this->requestChange($customer, 'cancel-on-role@example.test');
        $this->freshAuthenticatedBrowser($admin);
        $this->patch(route('admin.customers.update-role', $customer), [
            'role_as' => 1, 'role_id' => $cashier->id,
        ])->assertSessionHasNoErrors();
        $this->assertNull($customer->fresh()->pending_email);
        $this->freshAuthenticatedBrowser($customer->fresh());
        $this->get($link)->assertForbidden();
        $this->post(route('account.email.cancel'))->assertForbidden();
        $count = $this->transport->messages()->count();
        $this->patchJson(route('account.profile.update'), [
            'name' => $customer->name, 'email' => 'staff-immediate@example.test', 'current_password' => 'password',
        ])->assertOk()->assertJsonPath('user.email', 'staff-immediate@example.test')
            ->assertJsonPath('pending_email_change', null);
        $this->assertNull($customer->fresh()->email_verified_at);
        $this->assertCount($count, $this->transport->messages());
        $this->freshAuthenticatedBrowser($admin);
        $this->patch(route('admin.customers.update-role', $customer), ['role_as' => 0])->assertSessionHasNoErrors();
        $this->freshAuthenticatedBrowser($customer->fresh());
        $this->get($link)->assertForbidden();
    }

    public function test_unverified_old_address_gets_no_notice_and_confirmation_requires_csrf(): void
    {
        $user = User::factory()->unverified()->create();
        $target = 'unverified-new@example.test';
        $link = $this->actingAs($user)->requestChange($user, $target);
        $this->app->bind(\App\Http\Middleware\VerifyCsrfToken::class, function ($app) {
            return new class($app, $app['encrypter']) extends \App\Http\Middleware\VerifyCsrfToken {
                protected function runningUnitTests()
                {
                    return false;
                }
            };
        });
        $this->get($link)->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId())->post($link, ['current_password' => 'password'])->assertStatus(419);
        $this->assertNotSame($target, $user->fresh()->email);
        $this->withCookie(config('session.cookie'), session()->getId())->post($link, [
            'current_password' => 'password', '_token' => session()->token(),
        ])->assertRedirect(route('account.index'));
        $this->assertSame($target, $user->fresh()->email);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertCount(1, $this->transport->messages());
    }

    private function requestChange(User $user, string $target): string
    {
        $before = $this->transport->messages()->count();
        $this->patchJson(route('account.profile.update'), [
            'name' => $user->name, 'email' => $target, 'current_password' => 'password',
        ])->assertOk()->assertJsonPath('user.email', $user->email)
            ->assertJsonPath('pending_email_change.email', $target);
        $this->assertCount($before + 1, $this->transport->messages());

        return $this->capturedLink('/account/email/confirm/', $target);
    }

    private function capturedLink(string $path, string $recipient): string
    {
        $sent = $this->transport->messages()->last();
        $this->assertCount(1, $sent->getEnvelope()->getRecipients());
        $this->assertSame($recipient, $sent->getEnvelope()->getRecipients()[0]->getAddress());
        $doc = new DOMDocument;
        $this->assertTrue(@$doc->loadHTML($sent->getOriginalMessage()->getHtmlBody(), LIBXML_NONET));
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

    private function issueReset(string $email): string
    {
        $this->post(route('password.email'), ['email' => $email])->assertSessionHas('status', trans('passwords.sent'));
        $url = $this->capturedLink('/password/reset/', $email);
        return rawurldecode(basename(parse_url($url, PHP_URL_PATH)));
    }

    private function redeemReset(string $email, string $token)
    {
        return $this->post(route('password.update'), [
            'email' => $email, 'token' => $token,
            'password' => 'new-r22b-password-123', 'password_confirmation' => 'new-r22b-password-123',
        ]);
    }

    private function freshAuthenticatedBrowser(User $user): void
    {
        // Switch real browser identities; never replace the guard user while
        // retaining a persisted session belonging to another account.
        Auth::forgetGuards();
        session()->invalidate();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->assertAuthenticatedAs($user);
        $this->assertTrue(\App\Services\Auth\SessionCredentialBinding::matches(session()->driver(), $user->fresh()));
    }

    private function guestBrowser(): void
    {
        Auth::guard('web')->forgetUser();
        session()->invalidate();
        $this->withCookie(config('session.cookie'), session()->getId());
    }

    private function login(string $email): void
    {
        $this->post(route('login'), ['email' => $email, 'password' => 'password'])->assertSessionHasNoErrors();
    }
}
