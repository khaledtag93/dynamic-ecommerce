<?php

namespace Tests\Feature;

use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class CustomerEmailVerificationTest extends TestCase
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
        $this->limiterPath = storage_path('framework/cache/email-verification-tests/'.Str::uuid());
        config([
            'cache.stores.email_verification.path' => $this->limiterPath,
            'cache.stores.email_verification.lock_path' => $this->limiterPath,
        ]);
        Cache::purge('email_verification');
        $transport = Mail::mailer()->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $this->transport = $transport;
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

    public function test_registration_captures_one_signed_link_and_guest_login_verifies_once(): void
    {
        $events = 0;
        Event::listen(Verified::class, function () use (&$events) {
            $events++;
        });
        $user = $this->registerCustomer('new-verification@example.test');
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->email_verified_at);
        $this->assertCount(1, $this->transport->messages());
        $link = $this->capturedLink($user);
        $this->get(route('account.index'))->assertOk()->assertSee(__('Email not verified'));

        // Separate guest browser must authenticate; the link cannot log it in.
        Auth::guard('web')->forgetUser();
        session()->invalidate();
        $this->withCookie(config('session.cookie'), session()->getId())
            ->get($link)->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertNull($user->fresh()->email_verified_at);

        $login = $this->withCookie(config('session.cookie'), session()->getId())
            ->post(route('login'), ['email' => $user->email, 'password' => 'verification-password-123']);
        $this->assertTrue($login->headers->get('Location') === $link, 'Login must resume the signed verification route.');
        $this->assertAuthenticatedAs($user);
        $this->get($link)->assertRedirect(route('account.index'));
        $verified = $user->fresh()->email_verified_at;
        $this->assertNotNull($verified);
        $this->assertSame(1, $events);
        $this->travel(1)->seconds();
        $this->get($link)->assertRedirect(route('account.index'));
        $this->assertTrue($verified->equalTo($user->fresh()->email_verified_at));
        $this->assertSame(1, $events);
        $this->actingAs($user->fresh())->get(route('account.index'))->assertOk()->assertSee(__('Email verified'));
        $this->post(route('verification.resend'))->assertRedirect(route('account.index'));
        $this->assertCount(1, $this->transport->messages());
    }

    public function test_self_service_links_reject_wrong_account_staff_host_tampering_and_expiry(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'legacy-verification@example.test', 'role_as' => 0]);
        $other = User::factory()->unverified()->create(['email' => 'other-verification@example.test', 'role_as' => 0]);
        $staff = User::factory()->unverified()->create(['email' => 'staff-verification@example.test', 'role_as' => 1]);
        $this->actingAs($user)->get(route('verification.notice'))->assertOk();
        $this->assertCount(0, $this->transport->messages());
        $this->post(route('verification.resend'))->assertRedirect(route('verification.notice'));
        $link = $this->capturedLink($user);

        $this->actingAs($other)->get($link)->assertForbidden();
        $this->actingAs($staff)->get($link)->assertForbidden();
        $this->get(route('verification.notice'))->assertForbidden();
        $this->post(route('verification.resend'))->assertForbidden();
        $this->actingAs($user)->get($link.'&tampered=1')->assertForbidden();
        $foreign = str_replace(rtrim(config('app.url'), '/'), 'http://wrong-origin.example.test', $link);
        $this->get($foreign)->assertForbidden();
        $this->travel(61)->minutes();
        $this->get($link)->assertForbidden();
        foreach ([$user, $other, $staff] as $account) {
            $this->assertNull($account->fresh()->email_verified_at);
        }
        $this->assertCount(1, $this->transport->messages());
    }

    public function test_registration_and_resend_share_persistent_rolling_budget(): void
    {
        $user = $this->registerCustomer('budget-verification@example.test');
        Cache::purge('email_verification');
        $this->post(route('verification.resend'))->assertRedirect(route('verification.notice'))
            ->assertSessionHas('verification_feedback', __('Please wait before requesting another verification link.'));
        $this->assertCount(1, $this->transport->messages());
        for ($i = 0; $i < 4; $i++) {
            $this->travel(60)->seconds();
            Cache::purge('email_verification');
            $this->post(route('verification.resend'))->assertRedirect(route('verification.notice'));
        }
        $this->assertCount(5, $this->transport->messages());
        $this->travel(60)->seconds();
        Cache::purge('email_verification');
        $this->post(route('verification.resend'))->assertSessionHas('verification_feedback', __('Please wait before requesting another verification link.'));
        $this->assertCount(5, $this->transport->messages());

        $this->travel(55)->minutes();
        Cache::purge('email_verification');
        $this->post(route('verification.resend'))->assertRedirect(route('verification.notice'));
        $this->assertCount(6, $this->transport->messages());
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_email_change_requires_new_link_and_localized_account_ui_remains_available(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'old-verification@example.test', 'role_as' => 0]);
        $this->actingAs($user)->withSession(['locale' => 'ar'])
            ->get(route('verification.notice'))->assertOk()->assertSee(__('Verify your email', [], 'ar'));
        $this->post(route('verification.resend'))->assertRedirect(route('verification.notice'));
        $mail = $this->transport->messages()->last()->getOriginalMessage();
        $this->assertTrue($mail->getSubject() === __('Verify your email address', [], 'ar'), 'Expected Arabic notification subject.');
        $link = $this->capturedLink($user);
        $this->get($link)->assertRedirect(route('account.index'));
        $this->travel(60)->seconds();
        $this->actingAs($user->fresh())->patchJson(route('account.profile.update'), [
            'name' => $user->name,
            'email' => 'new-verification-address@example.test',
            'current_password' => 'password',
        ])->assertOk()->assertJsonPath('email_verification_required', true)
            ->assertJsonPath('email_verified', true)
            ->assertJsonPath('user.email', $user->email)
            ->assertJsonPath('pending_email_change.email', 'new-verification-address@example.test');
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertSame($user->email, $user->fresh()->email);
        $this->get($link)->assertRedirect(route('account.index'));

        $sent = $this->transport->messages()->last();
        $this->assertSame('new-verification-address@example.test', $sent->getEnvelope()->getRecipients()[0]->getAddress());
        $this->assertSame(__('Confirm your new email address', [], 'ar'), $sent->getOriginalMessage()->getSubject());
        $doc = new DOMDocument;
        $this->assertTrue(@$doc->loadHTML($sent->getOriginalMessage()->getHtmlBody(), LIBXML_NONET));
        $pendingLinks = [];
        foreach ((new DOMXPath($doc))->query('//a[@href]') as $anchor) {
            $href = $anchor->getAttribute('href');
            if (str_starts_with($href, rtrim(config('app.url'), '/').'/account/email/confirm/')) {
                $pendingLinks[$href] = true;
            }
        }
        $this->assertCount(1, $pendingLinks);
        $newLink = array_key_first($pendingLinks);
        $this->get($newLink)->assertOk()->assertSee(__('Confirm email change', [], 'ar'));
        $this->assertSame($user->email, $user->fresh()->email);
        $this->post($newLink, ['current_password' => 'password'])->assertRedirect(route('account.index'));
        $this->assertSame('new-verification-address@example.test', $user->fresh()->email);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->get($link)->assertForbidden();
        $this->assertCount(3, $this->transport->messages());
        $notice = $this->transport->messages()->last();
        $this->assertSame($user->email, $notice->getEnvelope()->getRecipients()[0]->getAddress());
        $this->assertSame(__('Your account email has changed', [], 'ar'), $notice->getOriginalMessage()->getSubject());
        $this->actingAs($user->fresh())->post(route('verification.resend'))->assertRedirect(route('account.index'));
        $this->assertCount(3, $this->transport->messages());
    }

    public function test_unavailable_mail_does_not_prevent_registration_or_soft_account_access(): void
    {
        // The production-only transport is denied before resolution in testing.
        config(['mail.default' => 'smtp']);
        $user = $this->registerCustomer('unavailable-verification@example.test');
        $this->assertAuthenticatedAs($user);
        $this->assertNull($user->email_verified_at);
        $this->assertCount(0, $this->transport->messages());
        $this->get(route('account.index'))->assertOk();
        $checkout = $this->get(route('checkout.index'));
        $this->assertTrue($checkout->headers->get('Location') !== route('verification.notice'), 'Soft verification must not gate checkout.');
    }

    public function test_resend_requires_csrf_and_refuses_nonpersistent_limiter(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'csrf-verification@example.test', 'role_as' => 0]);
        $this->app->bind(\App\Http\Middleware\VerifyCsrfToken::class, function ($app) {
            return new class($app, $app['encrypter']) extends \App\Http\Middleware\VerifyCsrfToken {
                protected function runningUnitTests()
                {
                    return false;
                }
            };
        });
        $this->actingAs($user)->get(route('verification.notice'))->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId())
            ->post(route('verification.resend'))->assertStatus(419);
        $this->assertCount(0, $this->transport->messages());
        config(['cache.stores.email_verification.driver' => 'array']);
        Cache::purge('email_verification');
        $this->withCookie(config('session.cookie'), session()->getId())
            ->post(route('verification.resend'), ['_token' => session()->token()])
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHas('verification_feedback', __('Email delivery is currently unavailable. You can continue shopping and try again later.'));
        $this->assertCount(0, $this->transport->messages());
    }

    private function registerCustomer(string $email): User
    {
        $this->get(route('register'))->assertOk();
        $this->withCookie(config('session.cookie'), session()->getId())->post(route('register'), [
            'name' => 'Synthetic Verification Customer',
            'email' => $email,
            'password' => 'verification-password-123',
            'password_confirmation' => 'verification-password-123',
        ])->assertRedirect(route('frontend.home'))->assertSessionHasNoErrors()
            ->assertSessionHas('verification_prompt', __('Email delivery is currently unavailable. You can continue shopping and try again later.'));

        return User::query()->where('email', $email)->sole();
    }

    private function capturedLink(User $user): string
    {
        $sent = $this->transport->messages()->last();
        $this->assertNotNull($sent, 'Expected a captured verification email.');
        $this->assertCount(1, $sent->getEnvelope()->getRecipients());
        $this->assertTrue($sent->getEnvelope()->getRecipients()[0]->getAddress() === $user->email);
        $mail = $sent->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $mail);
        $document = new DOMDocument;
        $this->assertTrue(@$document->loadHTML($mail->getHtmlBody() ?? '', LIBXML_NONET), 'Expected rendered verification email.');
        $links = [];
        $prefix = rtrim(config('app.url'), '/').route('verification.verify', [
            'id' => $user->getKey(),
            'hash' => sha1($user->getEmailForVerification()),
        ], false).'?';
        foreach ((new DOMXPath($document))->query('//a[@href]') as $anchor) {
            $href = $anchor->getAttribute('href');
            if (str_starts_with($href, $prefix)) {
                $links[$href] = true;
            }
        }
        $this->assertTrue(count($links) === 1, 'Expected one distinct canonical signed link.');

        return array_key_first($links);
    }
}
