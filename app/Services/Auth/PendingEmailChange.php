<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Notifications\EmailChangedNotice;
use App\Notifications\PendingEmailConfirmation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Throwable;

final class PendingEmailChange
{
    public function __construct(private CustomerEmailVerification $verification) {}

    public static function clear(User $user): void
    {
        $user->forceFill([
            'pending_email' => null,
            'pending_email_expires_at' => null,
            'pending_email_nonce' => null,
        ]);
    }

    public static function state(User $user): ?array
    {
        if ((int) $user->role_as !== 0 || ! $user->pending_email) {
            return null;
        }

        return [
            'email' => $user->pending_email,
            'expires_at' => $user->pending_email_expires_at?->toIso8601String(),
            'expired' => ! $user->pending_email_expires_at || $user->pending_email_expires_at->lte(now()),
        ];
    }

    public static function requirePassword(User $user, ?string $password, string $bag = 'default'): void
    {
        if (! is_string($password) || ! Hash::check($password, $user->getAuthPassword())) {
            throw ValidationException::withMessages(['current_password' => __('The password is incorrect.')])->errorBag($bag);
        }
    }

    private function ensureAvailable(User $user, string $email): void
    {
        if (User::query()->where('email', $email)->where('id', '!=', $user->id)->exists()) {
            throw ValidationException::withMessages(['email' => __('The email has already been taken.')]);
        }
    }

    /**
     * Called only with the user row locked. The shared persistent budget is
     * reserved before changing pending state. No mail is sent under the lock.
     */
    public function prepare(User $user, string $email, Request $request): string
    {
        abort_unless((int) $user->role_as === 0 && $this->verification->matchesOrigin($request), 403);
        self::requirePassword($user, $request->input('current_password'));
        $this->ensureAvailable($user, $email);

        try {
            if (! $this->verification->reserve($user, $request)) {
                return 'throttled';
            }
        } catch (Throwable) {
            return 'unavailable';
        }

        $user->forceFill([
            'pending_email' => $email,
            'pending_email_expires_at' => now()->addMinutes(60),
            'pending_email_nonce' => bin2hex(random_bytes(32)),
        ]);

        return 'prepared';
    }

    private function parameters(User $user): array
    {
        return [
            'id' => $user->getKey(),
            'nonce' => $user->pending_email_nonce,
            'hash' => hash('sha256', $user->pending_email),
        ];
    }

    public function send(User $prepared): string
    {
        try {
            $current = $prepared->fresh();
            if (! $current || ! self::state($current) || self::state($current)['expired']
                || $current->pending_email_nonce !== $prepared->pending_email_nonce) {
                return 'not_required';
            }
            $origin = rtrim(config('app.url'), '/');
            $generator = clone app('url');
            $generator->setRequest(Request::create($origin));
            $generator->useOrigin($origin);
            $generator->forceScheme(parse_url($origin, PHP_URL_SCHEME));
            $url = $generator->temporarySignedRoute('account.email.confirm', $prepared->pending_email_expires_at, $this->parameters($prepared));
            $transport = Mail::mailer()->getSymfonyTransport();
            Notification::route('mail', $prepared->pending_email)
                ->notify((new PendingEmailConfirmation($url))->locale(app()->getLocale()));

            return $transport instanceof ArrayTransport ? 'captured' : 'requested';
        } catch (Throwable) {
            $this->warn('Pending email confirmation unavailable.');

            return 'unavailable';
        }
    }

    public function message(string $status): string
    {
        return match ($status) {
            'requested' => __('Confirmation email requested. Your current email remains active.'),
            'throttled' => __('Please wait before requesting another verification link.'),
            'not_required' => __('No pending email change is available.'),
            default => __('Email delivery is currently unavailable. Your current email remains active.'),
        };
    }

    public function resend(Request $request): string
    {
        $prepared = null;
        $status = DB::transaction(function () use ($request, &$prepared) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless((int) $user->role_as === 0 && $this->verification->matchesOrigin($request), 403);
            abort_unless(self::state($user) && ! self::state($user)['expired'], 403);
            $status = $this->prepare($user, $user->pending_email, $request);
            if ($status === 'prepared') {
                $user->saveOrFail();
                $prepared = $user;
            }

            return $status;
        });

        return $prepared ? $this->send($prepared) : $status;
    }

    public function cancel(Request $request): void
    {
        DB::transaction(function () use ($request) {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
            abort_unless((int) $user->role_as === 0 && $this->verification->matchesOrigin($request), 403);
            self::clear($user);
            $user->saveOrFail();
        });
    }

    public function matchesLink(Request $request, User $user, string $id, string $nonce): bool
    {
        $state = self::state($user);
        $hash = $request->query('hash');

        return $this->verification->matchesOrigin($request)
            && URL::hasValidSignature($request)
            && $state && ! $state['expired']
            && hash_equals((string) $user->id, $id)
            && is_string($user->pending_email_nonce)
            && hash_equals($user->pending_email_nonce, $nonce)
            && is_string($hash)
            && hash_equals(hash('sha256', $user->pending_email), $hash);
    }

    public function confirm(Request $request, string $id, string $nonce): void
    {
        try {
            $notice = DB::transaction(function () use ($request, $id, $nonce) {
                $user = User::query()->lockForUpdate()->findOrFail($request->user()->id);
                abort_unless($this->matchesLink($request, $user, $id, $nonce), 403);
                self::requirePassword($user, $request->input('current_password'));
                $target = $user->pending_email;
                $this->ensureAvailable($user, $target);
                $old = $user->email;
                $verified = $user->hasVerifiedEmail();

                $user->forceFill([
                    'email' => $target,
                    'email_verified_at' => now(),
                    'email_identity_version' => $user->email_identity_version + 1,
                ]);
                self::clear($user);
                // The database's unique index is authoritative. No reset token
                // is removed until the unique email update succeeds.
                $user->saveOrFail();
                self::deleteResetTokens($old, $target);

                return $verified ? [$old, $target] : null;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['email' => __('The email has already been taken.')]);
        }

        if ($notice) {
            try {
                Notification::route('mail', $notice[0])
                    ->notify((new EmailChangedNotice($notice[1]))->locale(app()->getLocale()));
            } catch (Throwable) {
                $this->warn('Email change security notice unavailable.');
            }
        }
    }

    public static function deleteResetTokens(string $old, string $new): void
    {
        DB::table(config('auth.passwords.users.table'))->whereIn('email', [$old, $new])->delete();
    }

    private function warn(string $message): void
    {
        try {
            Log::warning($message);
        } catch (Throwable) {
            // Never expose delivery exceptions or secrets to the customer.
        }
    }

    public function intendedLink(Request $request, User $user, string $intended): bool
    {
        if (! self::state($user) || ! $user->pending_email_nonce) {
            return false;
        }
        $path = route('account.email.confirm', [
            'id' => $user->id, 'nonce' => $user->pending_email_nonce,
        ], false);
        if (! str_starts_with($intended, rtrim(config('app.url'), '/').$path.'?')) {
            return false;
        }

        return $this->matchesLink(Request::create($intended), $user, (string) $user->id, $user->pending_email_nonce);
    }
}
