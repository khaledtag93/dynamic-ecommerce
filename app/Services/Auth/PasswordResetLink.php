<?php

namespace App\Services\Auth;

use Illuminate\Http\Request;
use RuntimeException;

final class PasswordResetLink
{
    public static function origin(): ?string
    {
        $configured = config('app.url');
        if (! is_string($configured) || ! preg_match('~\Ahttps?://[A-Za-z0-9.\[\]:-]+/?\z~D', $configured)) {
            return null;
        }

        $parts = parse_url($configured);
        if (! is_array($parts) || ! isset($parts['host'], $parts['scheme'])
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || ! in_array($parts['path'] ?? '', ['', '/'], true)
            || (isset($parts['port']) && ($parts['port'] < 1 || $parts['port'] > 65535))) {
            return null;
        }

        $host = $parts['host'];
        $validHost = str_starts_with($host, '[') && str_ends_with($host, ']')
            ? filter_var(substr($host, 1, -1), FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false
            : filter_var($host, FILTER_VALIDATE_IP) !== false
                || filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) !== false;
        $origin = $parts['scheme'].'://'.$host.(isset($parts['port']) ? ':'.$parts['port'] : '');
        if (! $validHost || rtrim($configured, '/') !== $origin || ($parts['scheme'] === 'http'
            && (! app()->environment('local', 'testing') || ! in_array(config('app.env'), ['local', 'testing'], true)))) {
            return null;
        }

        return $origin;
    }

    public static function url($notifiable, string $token): string
    {
        $origin = self::origin();
        if ($origin === null) {
            throw new RuntimeException('Password reset link origin is unavailable.');
        }

        // Do not mutate the shared URL generator or inherit the current host.
        $generator = clone app('url');
        $generator->setRequest(Request::create($origin));
        $generator->useOrigin($origin);
        $generator->forceScheme(parse_url($origin, PHP_URL_SCHEME));

        return $origin.$generator->route('password.reset', [
            'token' => $token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false);
    }
}
