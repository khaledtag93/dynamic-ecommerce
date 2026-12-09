<?php

namespace App\Support;

final class StorePolicyContent
{
    public static function hasBody(mixed $body): bool
    {
        return ! empty(trim(strip_tags((string) $body)));
    }

    public static function availability(array $settings): array
    {
        $result = [];
        foreach (['privacy', 'terms', 'refund', 'shipping'] as $page) {
            foreach (['ar', 'en'] as $locale) {
                $result[$page][$locale] = self::hasBody(
                    LocalizedStoreSettings::resolve($settings, "legal_{${'page'}}_body", $locale)
                );
            }
        }

        return $result;
    }
}
