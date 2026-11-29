<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Notifications\CustomerVerifyEmail;
use Illuminate\Cache\FileStore;
use Illuminate\Http\Request;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use RuntimeException;
use Throwable;

final class CustomerEmailVerification
{
    public function matchesOrigin(Request $request): bool
    {
        $origin = parse_url((string) config('app.url'));

        return is_array($origin)
            && in_array($origin['scheme'] ?? null, ['http', 'https'], true)
            && isset($origin['host'])
            && ! isset($origin['user']) && ! isset($origin['pass'])
            && ! isset($origin['query']) && ! isset($origin['fragment'])
            && in_array($origin['path'] ?? '', ['', '/'], true)
            && ($origin['scheme'] === 'https' || ! app()->environment('production'))
            && strcasecmp($request->getSchemeAndHttpHost(), rtrim(config('app.url'), '/')) === 0;
    }

    public function requestLink(User $user, Request $request): string
    {
        try {
            $current = $user->fresh();
            if (! $current || (int) $current->role_as !== 0 || $current->hasVerifiedEmail()) {
                return 'not_required';
            }
            if (! $this->matchesOrigin($request)) {
                return 'unavailable';
            }

            // Registration and resend share the same durable budget. Never
            // fall back to array cache if persistence/locking is unavailable.
            if (! $this->reserve($current, $request)) {
                return 'throttled';
            }

            $transport = Mail::mailer()->getSymfonyTransport();
            $current->notify((new CustomerVerifyEmail)->locale(app()->getLocale()));

            return $transport instanceof ArrayTransport ? 'captured' : 'requested';
        } catch (Throwable) {
            // Do not log recipient, signed URL, transport exception or secrets.
            try {
                Log::warning('Customer verification request unavailable.');
            } catch (Throwable) {
                // Logging failure must not undo a successful registration.
            }

            return 'unavailable';
        }
    }

    public function reserve(User $user, Request $request): bool
    {
        $cache = Cache::store('email_verification');
        if (! $cache->getStore() instanceof FileStore) {
            throw new RuntimeException('Persistent verification limiter unavailable.');
        }
        $ipKey = 'ip:'.hash('sha256', (string) $request->ip());
        $accountKey = 'account:'.$user->getKey();

        // A consistent lock order protects both rolling windows; no network
        // I/O occurs under these short, single-host locks.
        return $cache->lock($ipKey.':lock', 15)->block(2, function () use ($cache, $ipKey, $accountKey) {
            return $cache->lock($accountKey.':lock', 15)->block(2, function () use ($cache, $ipKey, $accountKey) {
                $now = now()->getTimestamp();
                $recent = static function (string $key) use ($cache, $now): array {
                    return array_values(array_filter($cache->get($key, []), fn ($time) => $time > $now - 3600));
                };
                $account = $recent($accountKey);
                $ip = $recent($ipKey);
                if (count($account) >= 5 || count($ip) >= 30 || ($account && max($account) > $now - 60)) {
                    return false;
                }
                if (! $cache->put($accountKey, [...$account, $now], 3600)
                    || ! $cache->put($ipKey, [...$ip, $now], 3600)) {
                    throw new RuntimeException('Could not persist verification budget.');
                }

                return true;
            });
        });
    }

    public function message(string $status): string
    {
        return match ($status) {
            'requested' => __('Verification email requested. Check your inbox.'),
            'throttled' => __('Please wait before requesting another verification link.'),
            'not_required' => __('Your email is already verified.'),
            default => __('Email delivery is currently unavailable. You can continue shopping and try again later.'),
        };
    }

    public function intendedLink(Request $request, User $user): ?string
    {
        $intended = $request->session()->get('url.intended');
        if (! is_string($intended) || ! $this->matchesOrigin($request) || (int) $user->role_as !== 0) {
            return null;
        }
        // Only an exact verification route for the just-authenticated user,
        // with a valid signature and canonical origin, may change login's
        // existing destination. Never redirect to arbitrary intended URLs.
        $path = route('verification.verify', [
            'id' => $user->getKey(),
            'hash' => sha1($user->getEmailForVerification()),
        ], false);
        $prefix = rtrim(config('app.url'), '/').$path.'?';
        $currentVerification = false;
        if (str_starts_with($intended, $prefix)) {
            $candidate = Request::create($intended);
            $version = $candidate->query('version');
            $currentVerification = is_string($version)
                && hash_equals((string) $user->email_identity_version, $version)
                && URL::hasValidSignature($candidate);
        }
        if (! $currentVerification && ! app(PendingEmailChange::class)->intendedLink($request, $user, $intended)) {
            return null;
        }
        $request->session()->forget('url.intended');

        return $intended;
    }
}
