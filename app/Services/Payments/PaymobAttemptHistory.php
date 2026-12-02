<?php

namespace App\Services\Payments;

use App\Exceptions\PaymobCheckoutException;
use App\Models\Order;
use App\Models\Payment;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Candidate for a durable, non-financial Paymob identity registry.
 * Never store provider credentials or use this metadata as a refund ledger.
 */
final class PaymobAttemptHistory
{
    private const KEY = 'paymob_attempts';
    private const MAX_ATTEMPTS = 20;

    public static function blocked(): PaymobCheckoutException
    {
        return new PaymobCheckoutException(
            'Paymob attempt requires reconciliation or is no longer eligible.',
            ['reason' => 'attempt_review_required'],
            __('This payment session needs review before another payment can be started. Please contact support.')
        );
    }

    /**
     * One database-wide identity mutex, acquired BEFORE Order -> Payment locks.
     * No network/provider calls inside this scope. MySQL/MariaDB single-writer only.
     * The PDO is pinned for acquisition/release; no process-local lock fallback.
     */
    public static function serialized(callable $operation): mixed
    {
        $connection = DB::connection();

        if (! in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)
            || ($connection->transactionLevel() !== 0 && ! app()->environment('testing'))) {
            throw self::blocked();
        }

        $pdo = $connection->getPdo();
        $name = 'flowra-paymob-'.substr(hash('sha256', $connection->getDatabaseName()), 0, 48);
        $statement = $pdo->prepare('SELECT GET_LOCK(?, 5)');
        $statement->execute([$name]);
        $acquired = (int) $statement->fetchColumn() === 1;
        $statement->closeCursor();

        if (! $acquired) {
            throw self::blocked();
        }

        try {
            return $connection->transaction(function () use ($connection, $pdo, $name, $operation) {
                if ($connection->getPdo() !== $pdo) {
                    throw self::blocked();
                }
                $statement = $pdo->prepare('SELECT IS_USED_LOCK(?) = CONNECTION_ID()');
                $statement->execute([$name]);
                $owned = (int) $statement->fetchColumn() === 1;
                $statement->closeCursor();

                if (! $owned) {
                    throw self::blocked();
                }

                return $operation();
            });
        } finally {
            $statement = $pdo->prepare('SELECT RELEASE_LOCK(?)');
            $statement->execute([$name]);
            $statement->closeCursor();
        }
    }

    public static function cents(mixed $amount): string
    {
        return (string) BigDecimal::of((string) $amount)
            ->multipliedBy('100')->toScale(0, RoundingMode::Unnecessary);
    }

    public static function history(Payment $payment): ?array
    {
        $history = data_get($payment->meta, self::KEY);

        if ($history === null) {
            return null;
        }

        if (! is_array($history)
            || ($history['version'] ?? null) !== 1
            || ! is_array($history['attempts'] ?? null)
            || ! is_array($history['attention'] ?? null)
            || ! is_array($history['observations'] ?? null)) {
            throw self::blocked();
        }

        return $history;
    }

    private static function emptyHistory(): array
    {
        return [
            'version' => 1,
            'attempts' => [],
            'observations' => [],
            'attention' => [],
            'needs_attention' => false,
            'latest_attempt_id' => null,
            'active_attempt_id' => null,
            'canonical_capture_transaction_id' => null,
        ];
    }

    private static function save(Payment $payment, array $history, array $updates = [], array $current = []): void
    {
        $meta = $payment->meta ?? [];
        $meta[self::KEY] = $history;
        foreach ($current as $key => $value) {
            if ($value === null) {
                unset($meta[$key]);
            } else {
                $meta[$key] = $value;
            }
        }

        $payment->update($updates + ['meta' => $meta]);
    }

    private static function pair(Order $order, Payment $payment): array
    {
        $lockedOrder = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
        $lockedPayment = Payment::query()->whereKey($payment->id)
            ->where('order_id', $lockedOrder->id)->lockForUpdate()->firstOrFail();

        if ($lockedOrder->payment_method !== Order::PAYMENT_METHOD_ONLINE
            || $lockedPayment->method !== Order::PAYMENT_METHOD_ONLINE
            || $lockedPayment->provider !== 'paymob') {
            throw self::blocked();
        }

        return [$lockedOrder, $lockedPayment];
    }

    private static function claimMatches(Payment $payment, ?string $token): bool
    {
        $claim = data_get($payment->meta, 'online_checkout_initiation_claim');
        if (! is_array($claim)) {
            return $token === null;
        }

        try {
            $active = now()->lt(\Illuminate\Support\Carbon::parse($claim['expires_at'] ?? ''));
        } catch (\Throwable) {
            return false;
        }

        if ($token === null) {
            return ! $active;
        }

        return $active && hash_equals((string) ($claim['token'] ?? ''), $token);
    }

    private static function eligible(Order $order, Payment $payment): bool
    {
        return $order->status !== Order::STATUS_CANCELLED
            && $order->canRetryOnlinePayment()
            && ! in_array($payment->status, [Payment::STATUS_PAID, Payment::STATUS_REFUNDED], true);
    }

    private static function unresolved(array $history): bool
    {
        return ($history['needs_attention'] ?? true) === true
            || collect($history['attempts'])->contains(fn ($attempt) => ! is_array($attempt)
                || ! in_array($attempt['state'] ?? null, ['issued'], true));
    }

    public static function canReuse(Payment $payment, string $flow): bool
    {
        $history = self::history($payment);
        if (! $history || self::unresolved($history)) {
            return false;
        }

        $matches = collect($history['attempts'])->filter(fn ($attempt) =>
            ($attempt['local_attempt_id'] ?? null) === $history['active_attempt_id']
            && ($attempt['flow'] ?? null) === $flow
            && ($attempt['provider_order_id'] ?? null) === (string) data_get($payment->meta, 'paymob_order_id')
        );

        if ($matches->count() !== 1 || $payment->status === Payment::STATUS_FAILED
            || collect($history['observations'])->contains(fn ($observation) =>
                ($observation['local_attempt_id'] ?? null) === $history['active_attempt_id']
                && ($observation['status'] ?? null) !== Payment::STATUS_PENDING)) {
            return false;
        }

        try {
            $initiated = \Illuminate\Support\Carbon::parse(data_get($payment->meta, 'last_initiated_at'));
            return now()->gte($initiated) && now()->lt($initiated->copy()->addMinutes(15));
        } catch (\Throwable) {
            return false;
        }
    }

    public static function assertRetryAllowed(Payment $payment, string $flow, bool $reuse): void
    {
        $history = self::history($payment);
        if (! $history) {
            // Historical records have no proven issuance identity. Do not infer
            // it from the rolling event list or transaction_reference.
            if (filled(data_get($payment->meta, 'paymob_order_id'))
                || filled(data_get($payment->meta, 'paymob_intention_id'))
                || filled(data_get($payment->meta, 'payment_token'))
                || filled(data_get($payment->meta, 'encrypted_client_secret'))) {
                throw self::blocked();
            }
            return;
        }

        if (self::unresolved($history)) {
            throw self::blocked();
        }

        if ($reuse && self::canReuse($payment, $flow)) {
            return;
        }

        if (count($history['attempts']) >= self::MAX_ATTEMPTS
            || ($flow === 'legacy_iframe' && $history['attempts'] !== [])
            || collect($history['attempts'])->contains(fn ($attempt) => ($attempt['flow'] ?? null) !== $flow)) {
            throw self::blocked();
        }
    }

    public static function begin(Order $order, Payment $payment, string $flow, string $amount, string $currency, string $integration, ?string $claim): string
    {
        return self::serialized(function () use ($order, $payment, $flow, $amount, $currency, $integration, $claim) {
            [$lockedOrder, $lockedPayment] = self::pair($order, $payment);
            self::assertRetryAllowed($lockedPayment, $flow, false);

            if (! self::eligible($lockedOrder, $lockedPayment)
                || ! self::claimMatches($lockedPayment, $claim)
                || self::cents($lockedOrder->grand_total) !== $amount
                || self::cents($lockedPayment->amount) !== $amount
                || strtoupper((string) $lockedOrder->currency) !== $currency
                || strtoupper((string) $lockedPayment->currency) !== $currency
                || ! preg_match('/^[1-9][0-9]*$/D', $integration)) {
                throw self::blocked();
            }

            $history = self::history($lockedPayment);
            $reference = (string) $lockedPayment->transaction_reference;
            if (! $history && $reference !== '' && ! preg_match('/^PAY-[0-9]{14}-[A-Z0-9]{6}$/D', $reference)) {
                throw self::blocked();
            }
            $history ??= self::emptyHistory();
            $id = (string) Str::uuid();
            $history['attempts'][] = [
                'local_attempt_id' => $id,
                'order_id' => (string) $lockedOrder->id,
                'payment_id' => (string) $lockedPayment->id,
                'flow' => $flow,
                'provider_order_id' => null,
                'intention_id' => null,
                'amount_cents' => $amount,
                'currency' => $currency,
                'integration_id' => $integration,
                'state' => 'initiating',
                'created_at' => now()->toIso8601String(),
            ];
            $history['latest_attempt_id'] = $id;
            self::save($lockedPayment, $history);

            return $id;
        });
    }

    /** All identities are stored as canonical decimal strings, not numeric JSON. */
    public static function matchingPayments(string $providerOrderId)
    {
        return Payment::query()->useWritePdo()->where('provider', 'paymob')
            ->where(function ($query) use ($providerOrderId) {
                $query->where('meta->paymob_order_id', $providerOrderId)
                    ->orWhereJsonContains('meta->paymob_attempts->attempts', ['provider_order_id' => $providerOrderId]);
            })->limit(2)->get();
    }

    public static function findAttempt(Payment $payment, string $providerOrderId): ?array
    {
        $history = self::history($payment);
        $matches = collect($history['attempts'] ?? [])->filter(fn ($attempt) =>
            is_array($attempt) && ($attempt['provider_order_id'] ?? null) === $providerOrderId);
        if ($matches->count() > 1) {
            throw self::blocked();
        }

        return $matches->first();
    }

    private static function addAttention(array &$history, array $evidence): void
    {
        foreach ($history['attention'] as $existing) {
            if (($existing['kind'] ?? null) === $evidence['kind']
                && ($existing['local_attempt_id'] ?? null) === ($evidence['local_attempt_id'] ?? null)
                && ($existing['transaction_id'] ?? null) === ($evidence['transaction_id'] ?? null)
                && ($existing['provider_order_id'] ?? null) === ($evidence['provider_order_id'] ?? null)) {
                return;
            }
        }
        $history['needs_attention'] = true;
        $history['attention'][] = $evidence + [
            'resolved' => false,
            'observed_at' => now()->toIso8601String(),
        ];
    }

    private static function attemptIndex(array $history, string $id): int
    {
        $matches = array_keys(array_filter($history['attempts'], fn ($attempt) =>
            ($attempt['local_attempt_id'] ?? null) === $id));
        if (count($matches) !== 1) {
            throw self::blocked();
        }

        return $matches[0];
    }

    /**
     * Persist server-returned identity before exposure. Legacy registration
     * and key issuance are separate fenced transitions.
     */
    public static function record(Order $order, Payment $payment, string $id, string $providerOrderId, ?string $intentionId, ?string $claim, bool $issued, array $current = []): bool
    {
        return self::serialized(function () use ($order, $payment, $id, $providerOrderId, $intentionId, $claim, $issued, $current) {
            [$lockedOrder, $lockedPayment] = self::pair($order, $payment);
            $history = self::history($lockedPayment) ?? throw self::blocked();
            $index = self::attemptIndex($history, $id);
            $attempt = $history['attempts'][$index];
            $validId = preg_match('/^[1-9][0-9]*$/D', $providerOrderId) === 1;
            $identityUnchanged = ($attempt['provider_order_id'] === null || $attempt['provider_order_id'] === $providerOrderId)
                && ($attempt['intention_id'] === null || $attempt['intention_id'] === $intentionId);
            $collision = ! $validId || ! $identityUnchanged;

            if ($validId && $identityUnchanged) {
                foreach (self::matchingPayments($providerOrderId) as $match) {
                    if ((string) $match->id !== (string) $lockedPayment->id) {
                        $collision = true;
                    }
                }
                foreach ($history['attempts'] as $other) {
                    if (($other['local_attempt_id'] ?? null) !== $id
                        && ($other['provider_order_id'] ?? null) === $providerOrderId) {
                        $collision = true;
                    }
                }

                // Preserve the received identity even when ownership conflicts;
                // resolution then fails closed for BOTH matching records.
                $attempt['provider_order_id'] = $providerOrderId;
                $attempt['intention_id'] = $intentionId;
            }

            $allowed = ! $collision
                && in_array($attempt['state'], ['initiating', 'registered'], true)
                && $history['latest_attempt_id'] === $id
                && self::claimMatches($lockedPayment, $claim)
                && self::eligible($lockedOrder, $lockedPayment)
                && self::cents($lockedOrder->grand_total) === $attempt['amount_cents']
                && self::cents($lockedPayment->amount) === $attempt['amount_cents']
                && strtoupper((string) $lockedOrder->currency) === $attempt['currency']
                && strtoupper((string) $lockedPayment->currency) === $attempt['currency']
                && ! $history['needs_attention'];

            $attempt['state'] = $allowed ? ($issued ? 'issued' : 'registered') : 'unexposed';
            $history['attempts'][$index] = $attempt;

            if (! $allowed) {
                self::addAttention($history, [
                    'kind' => $collision ? 'identity_conflict' : 'unexposed_attempt',
                    'local_attempt_id' => $id,
                    'provider_order_id' => $validId ? $providerOrderId : null,
                ]);
                self::save($lockedPayment, $history);
                return false;
            }

            if ($issued) {
                $history['active_attempt_id'] = $id;
                $events = $lockedPayment->meta['events'] ?? [];
                $events[] = [
                    'event' => $attempt['flow'] === 'unified' ? 'paymob_intention_created' : 'paymob_checkout_started',
                    'message' => __('Payment session started.'),
                    'at' => now()->toDateTimeString(),
                    'paymob_order_id' => $providerOrderId,
                ];
                $current['events'] = array_slice($events, -20);
                $current['checkout_error'] = null;
                $current['checkout_error_at'] = null;
                $current['checkout_error_context'] = null;
                $current['paymob_order_id'] = $providerOrderId;
                $current['paymob_intention_id'] = $intentionId;
                $current['paymob_flow'] = $attempt['flow'];
                $current['last_initiated_at'] = now()->toDateTimeString();
                self::save($lockedPayment, $history, [
                    'provider_status' => 'initiated',
                    'transaction_reference' => $providerOrderId,
                ], $current);
            } else {
                self::save($lockedPayment, $history);
            }

            return true;
        });
    }

    public static function unknown(Order $order, Payment $payment, string $id): void
    {
        self::serialized(function () use ($order, $payment, $id) {
            [, $lockedPayment] = self::pair($order, $payment);
            $history = self::history($lockedPayment) ?? throw self::blocked();
            $index = self::attemptIndex($history, $id);
            $attempt = $history['attempts'][$index];
            if (! in_array($attempt['state'], ['initiating', 'registered'], true)) {
                return;
            }

            $history['attempts'][$index]['state'] = 'unknown';
            self::addAttention($history, [
                'kind' => 'unknown_initiation',
                'local_attempt_id' => $id,
                'provider_order_id' => $attempt['provider_order_id'],
            ]);
            self::save($lockedPayment, $history);
        });
    }
    public static function reuse(Payment $payment, string $flow, string $integration, callable $makeUrl): ?string
    {
        return self::serialized(function () use ($payment, $flow, $integration, $makeUrl) {
            $order = $payment->order;
            if (! $order) {
                return null;
            }
            [$lockedOrder, $lockedPayment] = self::pair($order, $payment);
            if (! self::eligible($lockedOrder, $lockedPayment)
                || in_array($lockedPayment->status, [Payment::STATUS_FAILED], true)
                || ! self::canReuse($lockedPayment, $flow)) {
                return null;
            }

            $providerId = (string) data_get($lockedPayment->meta, 'paymob_order_id');
            $matches = self::matchingPayments($providerId);
            $attempt = self::findAttempt($lockedPayment, $providerId);
            if ($matches->count() !== 1 || (string) $matches->first()->id !== (string) $lockedPayment->id
                || ! $attempt || $attempt['integration_id'] !== $integration
                || $attempt['amount_cents'] !== self::cents($lockedPayment->amount)
                || $attempt['amount_cents'] !== self::cents($lockedOrder->grand_total)
                || $attempt['currency'] !== strtoupper((string) $lockedPayment->currency)
                || $attempt['currency'] !== strtoupper((string) $lockedOrder->currency)) {
                return null;
            }

            return $makeUrl($lockedPayment);
        });
    }

    /**
     * Called inside the identity mutex and the existing Order -> Payment locks.
     * Returns whether the normal financial transition is permitted.
     * Old, untracked, ambiguous and extra-success events are evidence-only.
     */
    public static function observe(Order $order, Payment $payment, array $identity, string $status, array $context): bool
    {
        $providerId = $identity['provider_order_id'] ?? null;
        $transactionId = $identity['transaction_id'] ?? null;
        if (! is_string($providerId) || ! is_string($transactionId) || $transactionId === ''
            || $transactionId !== ($context['transaction_id'] ?? null)
            || (string) $order->id !== ($identity['order_id'] ?? null)
            || (string) $payment->id !== ($identity['payment_id'] ?? null)
            || (string) $payment->order_id !== (string) $order->id
            || $payment->provider !== 'paymob'
            || $payment->method !== Order::PAYMENT_METHOD_ONLINE
            || $order->payment_method !== Order::PAYMENT_METHOD_ONLINE) {
            throw \Illuminate\Validation\ValidationException::withMessages(['payment' => __('Payment callback identity no longer matches.')]);
        }

        $matches = self::matchingPayments($providerId);
        $attempt = self::findAttempt($payment, $providerId);
        $amount = $attempt['amount_cents'] ?? self::cents($payment->amount);
        $currency = $attempt['currency'] ?? strtoupper((string) $payment->currency);
        if ($matches->count() !== 1 || (string) $matches->first()->id !== (string) $payment->id
            || ($attempt['local_attempt_id'] ?? null) !== ($identity['local_attempt_id'] ?? null)
            || (! $attempt && (string) data_get($payment->meta, 'paymob_order_id') !== $providerId)
            || $amount !== ($identity['amount_cents'] ?? null)
            || $currency !== ($identity['currency'] ?? null)
            || ($attempt && (($attempt['integration_id'] ?? null) !== ($identity['integration_id'] ?? null)
                || ($attempt['order_id'] ?? null) !== (string) $order->id
                || ($attempt['payment_id'] ?? null) !== (string) $payment->id))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['payment' => __('Payment callback identity no longer matches.')]);
        }

        $history = self::history($payment) ?? self::emptyHistory();
        $before = $history;
        $flags = $identity['signed_flags'] ?? null;
        if (($context['hmac_valid'] ?? false) !== true || ! is_array($flags)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['payment' => __('Payment callback identity no longer matches.')]);
        }
        $refunded = ($flags['is_refunded'] ?? null) === 'true';
        $voided = ($flags['is_voided'] ?? null) === 'true';
        $reversal = $refunded || $voided;
        $expectedStatus = $reversal ? Payment::STATUS_FAILED
            : (($flags['success'] ?? null) === 'true' ? Payment::STATUS_PAID
                : (($flags['pending'] ?? null) === 'true' ? Payment::STATUS_PENDING : Payment::STATUS_FAILED));
        if ($expectedStatus !== $status
            || $refunded !== ! empty($context['provider_refunded'])
            || $voided !== ! empty($context['provider_voided'])) {
            throw \Illuminate\Validation\ValidationException::withMessages(['payment' => __('Payment callback identity no longer matches.')]);
        }
        ksort($flags);
        $observation = [
            'local_attempt_id' => $attempt['local_attempt_id'] ?? null,
            'provider_order_id' => $providerId,
            'transaction_id' => $transactionId,
            'amount_cents' => $amount,
            'currency' => $currency,
            'integration_id' => $identity['integration_id'] ?? null,
            'status' => $status,
            'provider_refunded' => ! empty($context['provider_refunded']),
            'provider_voided' => $voided,
            'signed_flags' => $flags,
            'provider_created_at' => $identity['provider_created_at'] ?? null,
            'provider_owner_id' => $identity['provider_owner_id'] ?? null,
        ];

        $seen = collect($history['observations'])->contains(function ($existing) use ($observation) {
            unset($existing['observed_at']);
            if (is_array($existing['signed_flags'] ?? null)) {
                ksort($existing['signed_flags']);
            }
            ksort($existing);
            ksort($observation);
            return $existing === $observation;
        });
        if (! $seen) {
            $history['observations'][] = $observation + ['observed_at' => now()->toIso8601String()];
        }

        $transactionConflict = Payment::query()->useWritePdo()
            ->where('provider', 'paymob')->where('id', '!=', $payment->id)
            ->whereJsonContains('meta->paymob_attempts->observations', ['transaction_id' => $transactionId])->exists();
        // A separately verified supplemental capture may share this same
        // observed transaction, but never a different attempt owner.
        $ledgerOwners = Payment::query()->useWritePdo()->where('provider', 'paymob')
            ->where('id', '!=', $payment->id)
            ->where('transaction_reference', $transactionId)
            ->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_REFUNDED])
            ->get();
        $transactionConflict = $transactionConflict || $ledgerOwners->contains(fn ($owner) =>
            data_get($owner->meta, 'paymob_reconciliation.original_payment_id') !== (string) $payment->id
            || data_get($owner->meta, 'paymob_reconciliation.provider_order_id') !== $providerId
            || $owner->transaction_reference !== $transactionId);
        $transactionConflict = $transactionConflict || collect($history['observations'])->contains(fn ($existing) =>
            ($existing['transaction_id'] ?? null) === $transactionId
            && (($existing['provider_order_id'] ?? null) !== $providerId
                || (isset($existing['provider_owner_id'], $observation['provider_owner_id'])
                    && $existing['provider_owner_id'] !== $observation['provider_owner_id'])));
        $terminal = in_array($payment->status, [Payment::STATUS_PAID, Payment::STATUS_REFUNDED], true);
        $active = $attempt && $attempt['local_attempt_id'] === $history['latest_attempt_id'];
        $captured = $history['canonical_capture_transaction_id'] ?? null;
        $reason = null;
        $allow = false;

        if ($transactionConflict) {
            $reason = 'transaction_identity_conflict';
        } elseif (! $attempt || $attempt['state'] !== 'issued') {
            $reason = 'unproven_attempt';
        } elseif ($status === Payment::STATUS_PAID && ! $reversal) {
            if ($terminal || $captured !== null) {
                if ($captured !== $transactionId) {
                    $reason = 'distinct_success';
                }
            } elseif ($amount !== self::cents($payment->amount)
                || $amount !== self::cents($order->grand_total)
                || $currency !== strtoupper((string) $payment->currency)
                || $currency !== strtoupper((string) $order->currency)) {
                $reason = 'capture_requires_review';
            } elseif (! $seen) {
                $history['canonical_capture_transaction_id'] = $transactionId;
                $allow = true;
            }
        } elseif ($reversal) {
            // A reversal for a different or unproven transaction is not a
            // canonical refund. Its amount is intentionally not inferred.
            if (! $active || ($captured !== null && $captured !== $transactionId)) {
                $reason = 'reversal_requires_review';
            } else {
                $allow = ! $seen;
            }
        } elseif (! $terminal && $active && ! $seen && ! ($history['needs_attention'] ?? false)) {
            $allow = true;
        }

        if ($reason !== null) {
            self::addAttention($history, ['kind' => $reason] + $observation);
        }
        if ($history !== $before) {
            self::save($payment, $history);
        }

        return $allow;
    }
}
