<?php

namespace App\Support;

use Dotenv\Dotenv;
use RuntimeException;

final class DevelopmentAppKey
{
    /** Inspect only; never print or replace a stored key. */
    public static function needsGeneration(string $contents, ?string $processKey = null, ?string $processEnvironment = null): bool
    {
        $values = Dotenv::parse($contents);
        if (($values['APP_ENV'] ?? null) !== 'local'
            || ($processEnvironment !== null && $processEnvironment !== 'local')) {
            throw new RuntimeException('Development setup requires APP_ENV=local.');
        }
        if (! array_key_exists('APP_KEY', $values)
            || preg_match_all('/^\h*(?:export\h+)?APP_KEY\h*=/m', $contents) !== 1) {
            throw new RuntimeException('Development setup requires exactly one explicit APP_KEY entry.');
        }
        $key = $values['APP_KEY'];
        if (! is_string($key) || ($processKey !== null && $processKey !== $key)) {
            throw new RuntimeException('Conflicting APP_KEY configuration; refusing to generate a key.');
        }
        if ($key === '') {
            if (! preg_match('/^APP_KEY=\r?$/m', $contents) || $processKey !== null) {
                throw new RuntimeException('Use an explicit blank APP_KEY= line for a fresh local installation.');
            }
            return true;
        }
        $decoded = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
        if (! is_string($decoded) || strlen($decoded) !== 32) {
            throw new RuntimeException('Existing APP_KEY is invalid; resolve it manually, never overwrite it.');
        }
        return false;
    }
}
