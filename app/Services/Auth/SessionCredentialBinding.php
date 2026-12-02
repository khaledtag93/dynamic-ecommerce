<?php

namespace App\Services\Auth;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Session\Session;

final class SessionCredentialBinding
{
    public const KEY = 'flowra_web_credential_binding';

    private static function fingerprint(Authenticatable $user): string
    {
        return hash_hmac('sha256', 'flowra-web-session-v1|'.$user->getAuthIdentifier().'|'.$user->getAuthPassword(), (string) config('app.key'));
    }

    public static function bind(Session $session, Authenticatable $user): void
    {
        $session->put(self::KEY, self::fingerprint($user));
    }

    public static function matches(Session $session, Authenticatable $user): bool
    {
        $stored = $session->get(self::KEY);

        return is_string($stored) && hash_equals(self::fingerprint($user), $stored);
    }
}
