<?php

namespace App\Services\Frontend;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

final class CheckoutQuote
{
    private static function cents(mixed $amount): int
    {
        return BigDecimal::of((string) ($amount ?? 0))->toScale(2, RoundingMode::HalfUp)
            ->multipliedBy(100)->toInt();
    }

    public static function breakdown(array $summary, array $shipping): array
    {
        $subtotal = max(0, self::cents($summary['subtotal']));
        $discount = min($subtotal, max(0, self::cents($summary['discount'])));
        $tax = max(0, self::cents($summary['tax']));
        $shippingCents = max(0, self::cents($shipping['amount']));

        return [
            'lines' => $summary['items']->sortBy('id')->values()->map(fn ($item) => [
                'id' => (int) $item->id,
                'product_id' => (int) $item->product_id,
                'variant_id' => $item->product_variant_id === null ? null : (int) $item->product_variant_id,
                'quantity' => (int) $item->quantity,
                'unit_cents' => self::cents($item->unit_price),
                'line_cents' => self::cents($item->unit_price) * (int) $item->quantity,
            ])->all(),
            'currency' => 'EGP',
            'subtotal_cents' => $subtotal,
            'coupon_code' => $summary['coupon_code'] ?? null,
            'coupon_cents' => self::cents($summary['coupon_discount'] ?? 0),
            'promotion_id' => $summary['promotion_id'] ?? null,
            'promotion_label' => $summary['promotion_label'] ?? null,
            'promotion_cents' => self::cents($summary['promotion_discount'] ?? 0),
            'discount_cents' => $discount,
            'tax_cents' => $tax,
            'shipping_cents' => $shippingCents,
            'total_cents' => max(0, $subtotal + $shippingCents + $tax - $discount),
        ];
    }

    private static function digest(int $userId, string $sessionId, array $destination, array $summary, array $shipping): string
    {
        return hash('sha256', json_encode([
            'version' => 2,
            'user' => $userId,
            'session' => hash('sha256', $sessionId),
            'destination' => [
                (string) $destination['delivery_method'],
                trim((string) ($destination['shipping_city'] ?? '')),
                trim((string) ($destination['shipping_country'] ?? '')),
            ],
            'shipping' => [
                $shipping['method_id'], $shipping['zone_id'], $shipping['rate_id'],
                $shipping['pickup'], $shipping['eta_min_days'], $shipping['eta_max_days'], $shipping['eta_basis'],
            ],
            'quote' => self::breakdown($summary, $shipping),
        ], JSON_THROW_ON_ERROR));
    }

    public static function issue(int $userId, string $sessionId, array $destination, array $summary, array $shipping): string
    {
        return Crypt::encryptString(json_encode([
            'digest' => self::digest($userId, $sessionId, $destination, $summary, $shipping),
            'expires' => now()->addMinutes(10)->timestamp,
        ], JSON_THROW_ON_ERROR));
    }

    public static function assertMatches(?string $reference, int $userId, string $sessionId, array $destination, array $summary, array $shipping): void
    {
        $payload = null;
        if (is_string($reference) && $reference !== '' && strlen($reference) <= 2048) {
            try {
                $payload = json_decode(Crypt::decryptString($reference), true, 8, JSON_THROW_ON_ERROR);
            } catch (DecryptException|\JsonException) {
                // Treat malformed or forged references as unconfirmed quotes.
            }
        }

        if (! is_array($payload) || ! is_int($payload['expires'] ?? null)
            || $payload['expires'] <= now()->timestamp || ! is_string($payload['digest'] ?? null)
            || ! hash_equals(self::digest($userId, $sessionId, $destination, $summary, $shipping), $payload['digest'])) {
            throw ValidationException::withMessages([
                'quote_reference' => __('Your checkout quote has changed or expired. Review the updated total and confirm again.'),
            ]);
        }
    }
}
