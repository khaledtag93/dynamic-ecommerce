<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\PasswordResetLink;
use App\Services\System\GuardedMailManager;
use App\Services\System\OutboundDeliveryPolicy;
use DOMDocument;
use DOMXPath;
use Illuminate\Auth\Events\PasswordResetLinkSent;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class PasswordResetTrustedLinkTest extends TestCase
{
    use RefreshDatabase;

    private const ORIGIN = 'https://canonical.example.test:8443';
    private const UNTRUSTED = 'untrusted.example.test';
    private ArrayTransport $transport;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('testing', config('app.env'));
        $this->assertSame('array', config('mail.default'));
        $this->assertInstanceOf(GuardedMailManager::class, app('mail.manager'));
        $this->assertFalse(app(OutboundDeliveryPolicy::class)->allows('email'));
        Http::preventStrayRequests();
        $transport = Mail::mailer()->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $this->transport = $transport;
        $this->assertCount(0, $this->transport->messages());
        config(['app.url' => self::ORIGIN.'/']);
        Event::fake([PasswordResetLinkSent::class]);
    }

    protected function tearDown(): void
    {
        if (isset($this->transport)) {
            $this->transport->flush();
        }
        parent::tearDown();
    }

    public function test_actual_reset_mime_uses_canonical_origin_and_complete_localized_content(): void
    {
        foreach (['en', 'ar'] as $index => $locale) {
            $user = User::factory()->create(['email' => 'reset+'.$locale.'@example.test']);
            $requestOrigin = $index === 0 ? 'https://'.self::UNTRUSTED : self::ORIGIN;
            $this->flushHeaders()->withSession(['locale' => $locale])
                ->withServerVariables(['REMOTE_ADDR' => '192.0.2.10'])
                ->withHeaders($index === 0 ? [] : [
                    'X-Forwarded-Host' => self::UNTRUSTED,
                    'X-Forwarded-Proto' => 'http',
                    'X-Forwarded-Port' => '80',
                ])
                ->post($requestOrigin.'/password/email', ['email' => $user->email])
                ->assertRedirect()->assertSessionHasNoErrors()
                ->assertSessionHas('status', trans('passwords.sent', [], $locale));
            // Confirm the framework actually resolved the hostile request host.
            $this->assertSame(self::UNTRUSTED, request()->getHost());
            if ($index === 1) {
                $this->assertSame('http', request()->getScheme());
            }

            $this->assertCount($index + 1, $this->transport->messages());
            $sent = $this->transport->messages()->last();
            $this->assertCount(1, $sent->getEnvelope()->getRecipients());
            $this->assertSame($user->email, $sent->getEnvelope()->getRecipients()[0]->getAddress());
            $mail = $sent->getOriginalMessage();
            $this->assertInstanceOf(Email::class, $mail);
            $this->assertSame(__('Reset your password', [], $locale), $mail->getSubject());
            $html = $mail->getHtmlBody();
            $plain = $mail->getTextBody();
            $document = new DOMDocument;
            $this->assertTrue(is_string($html) && @$document->loadHTML($html, LIBXML_NONET));
            $this->assertSame($locale, $document->documentElement->getAttribute('lang'));
            $this->assertTrue(is_string($plain) && $plain !== '');
            $links = [];
            foreach ((new DOMXPath($document))->query('//a[@href]') as $anchor) {
                $href = $anchor->getAttribute('href');
                if (! str_contains($href, '/password/reset/')) {
                    continue;
                }
                $this->assertTrue(str_starts_with($href, self::ORIGIN.'/password/reset/'), 'Reset action origin mismatch.');
                $links[$href] = true;
            }
            $this->assertCount(1, $links);
            $url = array_key_first($links);
            $parts = parse_url($url);
            parse_str($parts['query'] ?? '', $query);
            $this->assertTrue($query === ['email' => $user->email], 'Reset query contract changed.');
            $token = rawurldecode(basename($parts['path']));
            $this->assertTrue(Password::broker()->tokenExists($user, $token), 'Captured token must remain broker-valid.');
            $this->assertTrue(str_contains($plain, $url), 'Plain-text action must use the same canonical reset link.');
            $this->assertFalse(str_contains($html, self::UNTRUSTED) || str_contains($plain, self::UNTRUSTED), 'Untrusted host appeared in mail.');

            foreach ([
                'You are receiving this email because we received a password reset request for your account.',
                'Reset Password',
                'This password reset link will expire in :count minutes.',
                'If you did not request a password reset, no further action is required.',
            ] as $key) {
                $expected = __($key, ['count' => config('auth.passwords.users.expire')], $locale);
                $this->assertTrue(str_contains($document->textContent, $expected), 'Missing localized HTML copy.');
                $this->assertTrue(str_contains($plain, $expected), 'Missing localized plain-text copy.');
                if ($locale === 'ar') {
                    $this->assertMatchesRegularExpression('/\p{Arabic}/u', $expected);
                    $this->assertFalse(str_contains($plain, $key), 'Unexpected English fallback.');
                }
            }
        }
        Event::assertDispatchedTimes(PasswordResetLinkSent::class, 2);
        $this->assertSame('array', config('mail.default'));
    }

    public function test_invalid_config_suppresses_capture_and_event_without_changing_broker_or_neutral_response(): void
    {
        $origin = self::ORIGIN;
        foreach ([
            null, '', 'https://user:secret@example.test', 'https://example.test/path',
            'https://example.test?private=secret', 'https://example.test#secret',
            'https://example.test:0', 'https://example.test:', 'https://example.test\\evil.test',
            'https://example.test%2Fevil.test', 'https://bad_host.example.test',
            'javascript:alert(1)',
        ] as $index => $invalid) {
            config(['app.url' => $invalid]);
            $this->assertNull(PasswordResetLink::origin());
            $user = User::factory()->create(['email' => 'invalid-origin-'.$index.'@example.test']);
            $expected = trans('passwords.sent', [], 'en');
            $this->withSession(['locale' => 'en'])
                ->postJson($origin.'/password/email', ['email' => $user->email])
                ->assertOk()->assertExactJson(['message' => $expected]);
            $row = DB::table(config('auth.passwords.users.table'))->where('email', $user->email)->first();
            $this->assertNotNull($row, 'Existing broker token issuance must remain intact.');
            $this->postJson($origin.'/password/email', ['email' => $user->email])
                ->assertOk()->assertExactJson(['message' => $expected]);
            $this->assertEquals($row, DB::table(config('auth.passwords.users.table'))->where('email', $user->email)->first());
        }
        $this->postJson($origin.'/password/email', ['email' => 'unknown-origin@example.test'])
            ->assertOk()->assertExactJson(['message' => trans('passwords.sent', [], 'en')]);
        $this->assertDatabaseMissing(config('auth.passwords.users.table'), ['email' => 'unknown-origin@example.test']);

        // A pre-existing token remains valid and throttled; no compensating deletion.
        $existing = User::factory()->create(['email' => 'existing-token@example.test']);
        $token = Password::broker()->createToken($existing);
        $this->withSession(['locale' => 'ar'])->from($origin.'/password/reset')
            ->post($origin.'/password/email', ['email' => $existing->email])
            ->assertRedirect()->assertSessionHasNoErrors()
            ->assertSessionHas('status', trans('passwords.sent', [], 'ar'));
        $this->assertTrue(Password::broker()->tokenExists($existing, $token));
        $this->assertMatchesRegularExpression('/\p{Arabic}/u', trans('passwords.sent', [], 'ar'));
        $this->assertStringContainsString('If the account exists', trans('passwords.sent', [], 'en'));
        $this->assertCount(0, $this->transport->messages());
        Event::assertNotDispatched(PasswordResetLinkSent::class);
    }

    public function test_https_requirement_and_direct_reset_notification_fail_closed_without_global_url_mutation(): void
    {
        $user = new User(['email' => 'synthetic@example.test']);
        $token = str_repeat('a', 64);
        $before = url('/unrelated');
        config(['app.url' => 'http://localhost:8080/']);
        $this->assertSame('http://localhost:8080', PasswordResetLink::origin());
        $this->assertTrue(str_starts_with((new ResetPassword($token))->toMail($user)->actionUrl, 'http://localhost:8080/password/reset/'));
        $this->assertSame($before, url('/unrelated'));

        $this->app->instance('env', 'production');
        config(['app.env' => 'production']);
        try {
            $this->assertNull(PasswordResetLink::origin());
            $csrf = Str::random(40);
            $owner = User::factory()->create(['email' => 'production-http-origin@example.test']);
            $this->withSession(['_token' => $csrf, 'locale' => 'en'])
                ->post(self::ORIGIN.'/password/email', ['email' => $owner->email, '_token' => $csrf])
                ->assertRedirect()->assertSessionHasNoErrors()
                ->assertSessionHas('status', trans('passwords.sent'));
            $this->assertCount(0, $this->transport->messages());
            Event::assertNotDispatched(PasswordResetLinkSent::class);
            try {
                (new ResetPassword($token))->toMail($user);
                $this->fail('Direct reset notification accepted invalid origin.');
            } catch (\RuntimeException $e) {
                $this->assertSame('Password reset link origin is unavailable.', $e->getMessage());
            }
            config(['app.url' => self::ORIGIN]);
            $this->assertSame(self::ORIGIN, PasswordResetLink::origin());
        } finally {
            $this->app->instance('env', 'testing');
            config(['app.env' => 'testing']);
        }
    }
}
