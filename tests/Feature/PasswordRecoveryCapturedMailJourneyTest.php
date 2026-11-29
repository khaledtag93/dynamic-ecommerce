<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\System\GuardedMailManager;
use App\Services\System\OutboundDeliveryPolicy;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class PasswordRecoveryCapturedMailJourneyTest extends TestCase
{
    use RefreshDatabase;

    public function test_captured_reset_email_drives_the_real_http_password_recovery_journey(): void
    {
        // This test must use the real guarded in-memory transport, not a
        // notification/mail fake, external sandbox, or broker-created token.
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('testing', config('app.env'));
        $this->assertSame('array', config('mail.default'));
        $this->assertInstanceOf(GuardedMailManager::class, app('mail.manager'));
        $this->assertFalse(app(OutboundDeliveryPolicy::class)->allows('email'));
        $this->assertFalse(app(OutboundDeliveryPolicy::class)->allows('whatsapp'));
        Http::preventStrayRequests();

        $transport = Mail::mailer()->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $this->assertCount(0, $transport->messages());

        $user = User::factory()->create(['email' => 'captured-reset@example.test']);
        $other = User::factory()->create(['email' => 'other-reset@example.test']);
        $oldHash = $user->getAuthPassword();
        $otherHash = $other->getAuthPassword();

        try {
            $this->get(route('password.request'))->assertOk();
            $this->withCookie(config('session.cookie'), session()->getId())
                ->post(route('password.email'), ['email' => $user->email])
                ->assertRedirect()
                ->assertSessionHasNoErrors()
                ->assertSessionHas('status', trans('passwords.sent'));

            $this->assertCount(1, $transport->messages());
            $sent = $transport->messages()->first();
            $recipients = $sent->getEnvelope()->getRecipients();
            $this->assertCount(1, $recipients);
            $this->assertTrue($recipients[0]->getAddress() === $user->email, 'Unexpected capture recipient.');
            $mail = $sent->getOriginalMessage();
            $this->assertInstanceOf(Email::class, $mail);

            // Inspect the rendered notification, not a token obtained from the
            // broker or database. Never include the captured URL/token in
            // assertion messages or snapshots.
            [$url, $token] = $this->resetLink($mail, $user);
            $this->assertTrue(Password::broker()->tokenExists($user, $token), 'Captured link is not backed by a valid token.');

            $form = $this->withCookie(config('session.cookie'), session()->getId())->get($url);
            $this->assertTrue($form->getStatusCode() === 200, 'Captured reset link did not render the form.');
            $this->assertResetForm($form->getContent(), $token, $user->email);

            // The actual delivered token must not authorize a different account.
            $payload = [
                'email' => $user->email,
                'token' => $token,
                'password' => 'captured-new-password-123',
                'password_confirmation' => 'captured-new-password-123',
            ];
            $wrongAccount = $this->withCookie(config('session.cookie'), session()->getId())
                ->post(route('password.update'), array_replace($payload, ['email' => $other->email]));
            $this->assertTrue($wrongAccount->isRedirect(), 'Wrong-account reset must be rejected.');
            $this->assertTrue(session('errors')?->has('email') === true, 'Expected wrong-account validation failure.');
            $this->assertGuest();
            $this->assertTrue(hash_equals($oldHash, $user->fresh()->getAuthPassword()));
            $this->assertTrue(hash_equals($otherHash, $other->fresh()->getAuthPassword()));

            $form = $this->withCookie(config('session.cookie'), session()->getId())->get($url);
            $this->assertTrue($form->getStatusCode() === 200, 'Valid link must remain usable.');
            $result = $this->withCookie(config('session.cookie'), session()->getId())
                ->post(route('password.update'), $payload);
            $this->assertTrue($result->isRedirect(), 'Expected successful reset redirect.');
            $this->assertTrue(! session('errors') || ! session('errors')->any(), 'Reset returned validation errors.');
            $this->assertAuthenticatedAs($user);
            $this->assertTrue(Hash::check($payload['password'], $user->fresh()->getAuthPassword()));
            $this->assertTrue(hash_equals($otherHash, $other->fresh()->getAuthPassword()));
            $this->assertFalse(Password::broker()->tokenExists($user, $token), 'Successful reset must consume the captured token.');

            // A new guest request cannot replay the same captured link.
            Auth::guard('web')->forgetUser();
            session()->invalidate();
            $replay = $this->withCookie(config('session.cookie'), session()->getId())
                ->post(route('password.update'), array_replace($payload, [
                    'password' => 'must-not-replace-password-123',
                    'password_confirmation' => 'must-not-replace-password-123',
                ]));
            $this->assertTrue($replay->isRedirect(), 'Replay must be rejected.');
            $this->assertTrue(session('errors')?->has('email') === true, 'Expected used-token validation failure.');
            $this->assertGuest();
            $this->assertTrue(Hash::check($payload['password'], $user->fresh()->getAuthPassword()));
            $this->assertCount(1, $transport->messages());
        } finally {
            $transport->flush();
        }
    }

    private function resetLink(Email $mail, User $user): array
    {
        $placeholder = 'flowra-reset-placeholder';
        $route = route('password.reset', ['token' => $placeholder], false);
        $pattern = '~^'.str_replace(preg_quote($placeholder, '~'), '([^/]+)', preg_quote($route, '~')).'$~D';
        $expected = parse_url(config('app.url'));
        $this->assertTrue(is_array($expected) && isset($expected['scheme'], $expected['host']), 'Test origin must be configured.');

        $links = [];
        foreach ($this->html($mail->getHtmlBody())->query('//a[@href]') as $anchor) {
            $url = $anchor->getAttribute('href');
            $parts = parse_url($url);
            if (! is_array($parts) || ! preg_match($pattern, $parts['path'] ?? '', $match)) {
                continue;
            }
            $this->assertTrue(
                ($parts['scheme'] ?? null) === $expected['scheme']
                && ($parts['host'] ?? null) === $expected['host']
                && ($parts['port'] ?? null) === ($expected['port'] ?? null)
                && ! isset($parts['user']) && ! isset($parts['pass']),
                'Reset link must target the configured test origin.'
            );
            parse_str($parts['query'] ?? '', $query);
            $this->assertTrue(($query['email'] ?? null) === $user->email, 'Reset link must identify the intended account.');
            $links[$url] = rawurldecode($match[1]);
        }

        // Laravel may render the same link both as a button and a fallback.
        $this->assertTrue(count($links) === 1, 'Expected one distinct reset link in captured HTML.');

        return [array_key_first($links), reset($links)];
    }

    private function assertResetForm(string $html, string $token, string $email): void
    {
        $xpath = $this->html($html);
        $tokens = $xpath->query('//form//input[@name="token"]');
        $emails = $xpath->query('//form//input[@name="email"]');
        $this->assertTrue($tokens->length === 1 && hash_equals($token, $tokens->item(0)->getAttribute('value')), 'Reset form did not preserve the captured token.');
        $this->assertTrue($emails->length === 1 && $emails->item(0)->getAttribute('value') === $email, 'Reset form did not preserve the intended email.');
    }

    private function html(?string $html): DOMXPath
    {
        $document = new DOMDocument;
        $this->assertTrue(is_string($html) && $html !== '' && @$document->loadHTML($html, LIBXML_NONET), 'Expected readable HTML.');
        return new DOMXPath($document);
    }
}
