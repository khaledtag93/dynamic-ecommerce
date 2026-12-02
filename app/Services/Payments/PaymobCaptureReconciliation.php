<?php

namespace App\Services\Payments;

use App\Models\Order;
use App\Models\OrderRefund;
use App\Models\Payment;
use App\Models\User;
use App\Services\Commerce\AdminActivityLogService;
use App\Services\Commerce\PaymentService;
use App\Services\Commerce\RefundAllocationService;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Records externally verified facts only. No provider API calls, payment
 * execution, stock transitions or commercial refund workflow here.
 */
final class PaymobCaptureReconciliation
{
    public function __construct(
        private PaymentService $payments,
        private RefundAllocationService $allocations,
        private AdminActivityLogService $activity,
    ) {
    }

    private static function reject(): never
    {
        throw ValidationException::withMessages([
            'reconciliation' => __('Payment reconciliation evidence is incomplete or conflicts with the ledger.'),
        ]);
    }

    private function authorize(User $actor): void
    {
        $fresh = User::query()->find($actor->id);
        abort_unless($fresh && $fresh->hasPermission('payments.view')
            && $fresh->hasPermission('payments.manage')
            && $fresh->hasPermission('orders.manage'), 403);
    }

    private function validated(array $input, bool $refund): array
    {
        $rules = [
            'transaction_id' => ['required', 'string', 'max:128', 'regex:/^[A-Za-z0-9_.:-]+$/D'],
            'provider_order_id' => ['required', 'string', 'max:32', 'regex:/^[1-9][0-9]*$/D'],
            'integration_id' => ['required', 'string', 'max:32', 'regex:/^[1-9][0-9]*$/D'],
            'amount_cents' => ['required', 'string', 'max:12', 'regex:/^[1-9][0-9]*$/D'],
            'currency' => ['required', 'string', 'regex:/^[A-Z]{3}$/D'],
            'provider_owner_id' => ['required', 'string', 'max:32', 'regex:/^[1-9][0-9]*$/D'],
            'merchant_account_reference' => ['required', 'string', 'max:128', 'regex:/^[A-Za-z0-9_.:-]+$/D'],
            'evidence_reference' => ['required', 'string', 'max:128', 'regex:/^[A-Za-z0-9_.:-]+$/D'],
            'provider_completed_at' => ['required', 'string', 'date_format:Y-m-d\TH:i:s\Z', 'before_or_equal:now'],
            'verified' => ['required', 'accepted'],
        ];
        if ($refund) {
            $rules['refund_transaction_id'] = ['required', 'string', 'max:128', 'regex:/^[A-Za-z0-9_.:-]+$/D'];
        }

        $evidence = Validator::make($input, $rules)->validate();
        unset($evidence['verified']);
        return $evidence;
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    private function lockedContext(Payment $payment, array $evidence): array
    {
        $order = Order::query()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
        $original = Payment::query()->whereKey($payment->id)->where('order_id', $order->id)
            ->lockForUpdate()->firstOrFail();
        if ($order->payment_method !== Order::PAYMENT_METHOD_ONLINE
            || $original->method !== Order::PAYMENT_METHOD_ONLINE || $original->provider !== 'paymob'
            || ! in_array($original->status, [Payment::STATUS_PAID, Payment::STATUS_REFUNDED], true)
            || $original->currency !== $evidence['currency'] || $order->currency !== $evidence['currency']
            || data_get($original->meta, 'paymob_reconciliation.original_payment_id')) {
            self::reject();
        }

        $history = PaymobAttemptHistory::history($original);
        $originalTransaction = $history['canonical_capture_transaction_id'] ?? null;
        if (! is_string($originalTransaction) || $originalTransaction === ''
            || $originalTransaction !== $original->transaction_reference
            || $originalTransaction === $evidence['transaction_id']) {
            self::reject();
        }

        // The independently supplied provider owner must also match the
        // signed original capture. Unknown pre-registry owner is not inferred.
        $originalOwners = collect($history['observations'])->filter(fn ($item) =>
            ($item['transaction_id'] ?? null) === $originalTransaction
            && ($item['status'] ?? null) === Payment::STATUS_PAID
        )->pluck('provider_owner_id')->unique()->values();
        if ($originalOwners->count() !== 1 || $originalOwners->first() !== $evidence['provider_owner_id']) {
            self::reject();
        }
        if (collect($history['observations'])->contains(fn ($item) =>
            ($item['transaction_id'] ?? null) === $evidence['transaction_id']
            && (($item['provider_order_id'] ?? null) !== $evidence['provider_order_id']
                || ($item['provider_owner_id'] ?? null) !== $evidence['provider_owner_id']))) {
            self::reject();
        }

        $matches = PaymobAttemptHistory::matchingPayments($evidence['provider_order_id']);
        $attempt = PaymobAttemptHistory::findAttempt($original, $evidence['provider_order_id']);
        if ($matches->count() !== 1 || (string) $matches->first()->id !== (string) $original->id
            || ! $attempt || $attempt['state'] !== 'issued'
            || $attempt['currency'] !== $evidence['currency']
            || $attempt['integration_id'] !== $evidence['integration_id']
            || $attempt['payment_id'] !== (string) $original->id
            || $attempt['order_id'] !== (string) $order->id) {
            self::reject();
        }

        $indices = array_keys(array_filter($history['attention'], fn ($item) =>
            ($item['kind'] ?? null) === 'distinct_success'
            && ($item['transaction_id'] ?? null) === $evidence['transaction_id']
            && ($item['provider_order_id'] ?? null) === $evidence['provider_order_id']
            && ($item['local_attempt_id'] ?? null) === $attempt['local_attempt_id']
            && ($item['amount_cents'] ?? null) === $attempt['amount_cents']
            && ($item['currency'] ?? null) === $attempt['currency']
            && ($item['integration_id'] ?? null) === $attempt['integration_id']
            && ($item['provider_owner_id'] ?? null) === $evidence['provider_owner_id']
            && ($item['status'] ?? null) === Payment::STATUS_PAID
            && data_get($item, 'signed_flags.success') === 'true'
            && data_get($item, 'signed_flags.pending') === 'false'
            && data_get($item, 'signed_flags.is_refunded') === 'false'
            && data_get($item, 'signed_flags.is_voided') === 'false'
            && data_get($item, 'signed_flags.error_occured') === 'false'
            && (data_get($item, 'signed_flags.is_auth') === 'false'
                || data_get($item, 'signed_flags.is_capture') === 'true')
        ));
        if (count($indices) !== 1) {
            self::reject();
        }

        $index = $indices[0];
        return [$order, $original, $history, $index, $attempt];
    }

    private function findExtra(Payment $original, array $evidence): ?Payment
    {
        $matches = Payment::query()->useWritePdo()->where('provider', 'paymob')
            ->where('transaction_reference', $evidence['transaction_id'])->lockForUpdate()->get();

        if ($matches->isEmpty()) {
            return null;
        }

        if ($matches->count() !== 1) {
            self::reject();
        }
        $extra = $matches->first();
        $link = data_get($extra->meta, 'paymob_reconciliation');
        if (! is_array($link)
            || ($link['original_payment_id'] ?? null) !== (string) $original->id
            || (string) $extra->order_id !== (string) $original->order_id
            || $extra->transaction_reference !== $evidence['transaction_id']
            || ($link['provider_order_id'] ?? null) !== $evidence['provider_order_id']
            || ($link['integration_id'] ?? null) !== $evidence['integration_id']
            || ($link['merchant_account_reference'] ?? null) !== $evidence['merchant_account_reference']
            || ($link['provider_owner_id'] ?? null) !== $evidence['provider_owner_id']
            || $extra->currency !== $evidence['currency']
            || ! in_array($extra->status, [Payment::STATUS_PAID, Payment::STATUS_REFUNDED], true)
            || filled(data_get($extra->meta, 'paymob_order_id'))) {
            self::reject();
        }
        return $extra;
    }

    private function assertNoOtherOwner(Payment $original, array $evidence): void
    {
        $conflict = Payment::query()->useWritePdo()->where('provider', 'paymob')
            ->where('id', '!=', $original->id)
            ->whereJsonContains('meta->paymob_attempts->observations', [
                'transaction_id' => $evidence['transaction_id'],
            ])->lockForUpdate()->first(['id']);
        if ($conflict) {
            self::reject();
        }
    }

    private function saveHistory(Payment $original, array $history): void
    {
        $history['needs_attention'] = collect($history['attention'])
            ->contains(fn ($item) => ($item['resolved'] ?? false) !== true);
        $meta = $original->meta ?? [];
        $meta['paymob_attempts'] = $history;
        $original->update(['meta' => $meta]);
    }

    private function sync(Order $order, ?\Illuminate\Support\Carbon $refundCompletedAt = null): void
    {
        // Do not call aggregate provider-reversal reconciliation here:
        // a refund of one capture cannot settle evidence for another.
        $order->unsetRelation('payments');
        $order->unsetRelation('refunds');
        $snapshot = $this->payments->inspectOrderPaymentSync($order);
        if ($refundCompletedAt !== null) {
            $snapshot['refunded_at'] = $order->refunded_at && $order->refunded_at->gt($refundCompletedAt)
                ? $order->refunded_at : $refundCompletedAt;
        }
        $order->update($snapshot);
    }

    public function capture(Payment $payment, User $actor, array $input): Payment
    {
        $this->authorize($actor);
        $evidence = $this->validated($input, false);

        return PaymobAttemptHistory::serialized(function () use ($payment, $actor, $evidence) {
            $this->authorize($actor);
            [$order, $original, $history, $index, $attempt] = $this->lockedContext($payment, $evidence);
            $this->assertNoOtherOwner($original, $evidence);
            if (OrderRefund::query()->useWritePdo()
                ->where('allocation->paymob_reconciliation->refund_transaction_id', $evidence['transaction_id'])
                ->lockForUpdate()->first(['id'])) {
                self::reject();
            }
            if ($evidence['amount_cents'] !== $attempt['amount_cents']) {
                self::reject();
            }

            $completedAt = \Illuminate\Support\Carbon::parse($evidence['provider_completed_at'])->setTimezone(config('app.timezone'));
            if (! is_string($history['attention'][$index]['provider_created_at'] ?? null)
                || $history['attention'][$index]['provider_created_at'] === '') {
                self::reject();
            }
            try {
                $createdAt = \Illuminate\Support\Carbon::parse($history['attention'][$index]['provider_created_at']);
            } catch (\Throwable) {
                self::reject();
            }
            if ($completedAt->lt($createdAt)) {
                self::reject();
            }
            $extra = $this->findExtra($original, $evidence);
            if ($extra) {
                if (PaymobAttemptHistory::cents($extra->amount) !== $evidence['amount_cents']
                    || data_get($history, "attention.$index.supplemental_payment_id") !== (string) $extra->id) {
                    self::reject();
                }
                foreach ($evidence as $key => $value) {
                    if (data_get($extra->meta, "paymob_reconciliation.$key") !== $value) {
                        self::reject();
                    }
                }
                return $extra;
            }

            if (($history['attention'][$index]['resolved'] ?? false)
                || isset($history['attention'][$index]['supplemental_payment_id'])) {
                self::reject();
            }

            // The original is already a full canonical capture of this
            // order. Never turn a missing/split commercial payment into excess.
            if (PaymobAttemptHistory::cents($original->amount) !== PaymobAttemptHistory::cents($order->grand_total)
                || PaymobAttemptHistory::cents($original->amount) !== $evidence['amount_cents']) {
                self::reject();
            }

            $link = $evidence + [
                'version' => 1,
                'original_payment_id' => (string) $original->id,
                'local_attempt_id' => $attempt['local_attempt_id'],
                'verified_by' => (int) $actor->id,
                'verified_at' => now()->toIso8601String(),
                'source' => 'authorized_external_evidence_attestation',
            ];
            $extra = $order->payments()->create([
                'method' => Order::PAYMENT_METHOD_ONLINE,
                'provider' => 'paymob',
                'provider_status' => 'verified_excess_capture',
                'status' => Payment::STATUS_PAID,
                'transaction_reference' => $evidence['transaction_id'],
                'amount' => self::money((int) $evidence['amount_cents']),
                'currency' => $evidence['currency'],
                'paid_at' => $completedAt,
                'meta' => ['paymob_reconciliation' => $link],
            ]);
            $history['attention'][$index]['supplemental_payment_id'] = (string) $extra->id;
            $this->saveHistory($original, $history);
            $this->sync($order);
            $this->activity->log('commerce', 'verified_excess_capture_recorded',
                __('Verified excess payment evidence recorded.'), $actor->id, $order,
                ['original_payment_id' => $original->id, 'supplemental_payment_id' => $extra->id,
                    'transaction_id' => $extra->transaction_reference, 'amount_cents' => $evidence['amount_cents']]);

            return $extra;
        });
    }

    public function refund(Payment $payment, User $actor, array $input): OrderRefund
    {
        $this->authorize($actor);
        $evidence = $this->validated($input, true);

        return PaymobAttemptHistory::serialized(function () use ($payment, $actor, $evidence) {
            $this->authorize($actor);
            [$order, $original, $history, $index, $attempt] = $this->lockedContext($payment, $evidence);
            $this->assertNoOtherOwner($original, $evidence);
            $extra = $this->findExtra($original, $evidence);
            if (! $extra || data_get($history, "attention.$index.supplemental_payment_id") !== (string) $extra->id
                || data_get($extra->meta, 'paymob_reconciliation.local_attempt_id') !== $attempt['local_attempt_id']
                || $evidence['refund_transaction_id'] === $evidence['transaction_id']) {
                self::reject();
            }

            $completedAt = \Illuminate\Support\Carbon::parse($evidence['provider_completed_at'])->setTimezone(config('app.timezone'));
            if (! $extra->paid_at || $completedAt->lt($extra->paid_at)) {
                self::reject();
            }
            if (Payment::query()->useWritePdo()->where('provider', 'paymob')
                ->where(function ($query) use ($evidence, $original) {
                    $query->where('transaction_reference', $evidence['refund_transaction_id'])
                        ->orWhere(function ($inner) use ($evidence, $original) {
                            $inner->where('id', '!=', $original->id)
                                ->whereJsonContains('meta->paymob_attempts->observations', [
                                    'transaction_id' => $evidence['refund_transaction_id'],
                                ]);
                        });
                })->lockForUpdate()->first(['id'])) {
                self::reject();
            }
            if (collect($history['observations'])->contains(fn ($item) =>
                ($item['transaction_id'] ?? null) === $evidence['refund_transaction_id']
                && (($item['provider_order_id'] ?? null) !== $evidence['provider_order_id']
                    || ($item['provider_owner_id'] ?? null) !== $evidence['provider_owner_id']
                    || ($item['provider_refunded'] ?? false) !== true))) {
                self::reject();
            }
            $refundKey = hash('sha256', 'paymob:verified-refund:'.$evidence['refund_transaction_id']);
            $existing = OrderRefund::query()->useWritePdo()->where(function ($query) use ($refundKey, $evidence) {
                $query->where('idempotency_key', $refundKey)
                    ->orWhere('allocation->paymob_reconciliation->refund_transaction_id', $evidence['refund_transaction_id']);
            })->lockForUpdate()->get();
            if ($existing->isNotEmpty()) {
                if ($existing->count() !== 1) {
                    self::reject();
                }
                $record = $existing->first();
                $link = data_get($record->allocation, 'paymob_reconciliation');
                if ((string) $record->order_id !== (string) $order->id
                    || ($link['supplemental_payment_id'] ?? null) !== (string) $extra->id
                    || $record->idempotency_key !== $refundKey
                    || data_get($record->allocation, 'scope') !== RefundAllocationService::SCOPE_PAYMENT_EXCESS
                    || PaymobAttemptHistory::cents($record->amount) !== $evidence['amount_cents']) {
                    self::reject();
                }
                foreach ($evidence as $key => $value) {
                    if (($link[$key] ?? null) !== $value) {
                        self::reject();
                    }
                }
                return $record;
            }

            if ($extra->status !== Payment::STATUS_PAID || ($history['attention'][$index]['resolved'] ?? false)) {
                self::reject();
            }
            $prior = $order->refunds()->where('allocation->paymob_reconciliation->supplemental_payment_id', (string) $extra->id)
                ->lockForUpdate()->get();
            $already = (int) $prior->sum(fn (OrderRefund $refund) => (int) PaymobAttemptHistory::cents($refund->amount));
            $amount = (int) $evidence['amount_cents'];
            $captured = (int) PaymobAttemptHistory::cents($extra->amount);
            $gross = (int) $order->payments()
                ->whereIn('status', [Payment::STATUS_PAID, Payment::STATUS_REFUNDED])
                ->lockForUpdate()->get(['amount'])
                ->sum(fn (Payment $row) => (int) PaymobAttemptHistory::cents($row->amount));
            $refunded = (int) $order->refunds()->lockForUpdate()->get(['amount'])
                ->sum(fn (OrderRefund $row) => (int) PaymobAttemptHistory::cents($row->amount));
            $exchange = app(\App\Services\Commerce\OrderRevenueAllocationService::class)
                ->completedExchangeCompensationCents($order);
            if ($already + $amount > $captured || $amount > max(0, $gross - $refunded - $exchange)) {
                self::reject();
            }

            $order->unsetRelation('payments');
            $order->unsetRelation('refunds');
            $allocation = $this->allocations->allocateNewRefund(
                $order, self::money($amount), RefundAllocationService::SCOPE_PAYMENT_EXCESS
            );
            $allocation['paymob_reconciliation'] = $evidence + [
                'version' => 1,
                'original_payment_id' => (string) $original->id,
                'supplemental_payment_id' => (string) $extra->id,
                'local_attempt_id' => $attempt['local_attempt_id'],
                'verified_by' => (int) $actor->id,
                'verified_at' => now()->toIso8601String(),
                'source' => 'authorized_external_evidence_attestation',
            ];
            $record = $order->refunds()->create([
                'idempotency_key' => $refundKey,
                'amount' => self::money($amount),
                'allocation' => $allocation,
                'reason' => __('Verified excess payment refund'),
                'processed_by' => $actor->id,
                'processed_at' => $completedAt,
            ]);
            if ($already + $amount === $captured) {
                $latestRefundAt = $prior->pluck('processed_at')->filter()->push($completedAt)
                    ->sortBy(fn ($at) => $at->getTimestamp())->last();
                $extra->update(['status' => Payment::STATUS_REFUNDED, 'refunded_at' => $latestRefundAt]);
                $history['attention'][$index]['resolved'] = true;
                $history['attention'][$index]['resolved_at'] = now()->toIso8601String();
                $history['attention'][$index]['resolved_by'] = (int) $actor->id;
                $this->saveHistory($original, $history);
            }
            $this->sync($order, $completedAt);
            $this->activity->log('commerce', 'verified_excess_refund_recorded',
                __('Verified excess payment evidence recorded.'), $actor->id, $order,
                ['original_payment_id' => $original->id, 'supplemental_payment_id' => $extra->id,
                    'refund_id' => $record->id, 'refund_transaction_id' => $evidence['refund_transaction_id'],
                    'amount_cents' => $evidence['amount_cents']]);
            return $record;
        });
    }
}
