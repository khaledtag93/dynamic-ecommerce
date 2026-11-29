<?php

namespace App\Services\Auth;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Timebox;

final class PasswordRecoveryIdentity
{
    /**
     * Capture the expected owner before locking, then recheck its current
     * address under the same row lock used by email changes. The broker's
     * email-keyed token operations must all finish before the lock releases.
     */
    public function withLockedOwner(string $email, Closure $operation): string
    {
        $expected = User::query()->where('email', $email)->first(['id', 'email_identity_version']);

        return DB::transaction(function () use ($email, $expected, $operation) {
            $owner = $expected === null ? null : User::query()
                ->whereKey($expected->id)->where('email', $email)
                ->where('email_identity_version', $expected->email_identity_version)
                ->lockForUpdate()->first();

            if (! $owner) {
                return (new Timebox)->call(
                    fn () => Password::INVALID_USER,
                    (int) config('auth.timebox_duration', 200000)
                );
            }

            return $operation($owner);
        });
    }
}
