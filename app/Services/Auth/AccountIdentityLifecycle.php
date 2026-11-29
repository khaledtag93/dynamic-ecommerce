<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class AccountIdentityLifecycle
{
    /**
     * Acquire the unique email through INSERT first. Never delete another
     * owner's reset token on a failed insert. Nested calls retain the outer
     * transaction's locks until its commit.
     */
    public static function create(array $attributes): User
    {
        return DB::transaction(function () use ($attributes) {
            $user = User::create($attributes);
            if (! $user->exists || ! $user->wasRecentlyCreated) {
                throw new \LogicException('Account creation did not persist.');
            }
            self::forgetRecovery($user);

            return $user;
        });
    }

    /** Caller must hold the current owner's row lock (or new INSERT lock). */
    public static function forgetRecovery(User $owner): void
    {
        PendingEmailChange::deleteResetTokens($owner->email, $owner->email);
    }

    /** Caller must hold the current owner's row lock. */
    public static function resetCredentials(User $owner): void
    {
        PendingEmailChange::clear($owner);
        $owner->email_identity_version++;
        if (! $owner->saveOrFail()) {
            throw new \LogicException('Account credential update did not persist.');
        }
        self::forgetRecovery($owner);
    }
}
