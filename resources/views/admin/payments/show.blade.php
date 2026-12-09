@extends('layouts.admin')

@section('title', ($payment->transaction_reference ?: __('Payment')) . ' | ' . __('Admin'))

@section('content')
<x-admin.page-header :kicker="__('Payment details')" :title="($payment->transaction_reference ?: __('Payment record'))" :description="__('Linked order: :order', ['order' => optional($payment->order)->order_number ?: __('Missing order')])">
    <a href="{{ route('admin.payments.index') }}" class="btn btn-light border btn-text-icon"><i class="mdi mdi-arrow-left"></i><span>{{ __('Back to payments') }}</span></a>
</x-admin.page-header>

<div class="admin-page-shell">
<div class="row g-3 mb-4">
    @foreach([
        ['label'=>__('Payment status'),'value'=>$payment->status_label,'icon'=>'mdi-cash-check'],
        ['label'=>__('Amount'),'value'=>$payment->display_currency.' '.number_format((float)$payment->amount,2),'icon'=>'mdi-cash-multiple'],
        ['label'=>__('Payment method'),'value'=>$payment->method_label,'icon'=>'mdi-credit-card-outline'],
        ['label'=>__('Gateway verification'),'value'=>data_get($payment->meta,'paymob_hmac_valid') === true ? __('Verified') : (data_get($payment->meta,'paymob_hmac_valid') === false ? __('Failed') : __('Not available')),'icon'=>'mdi-shield-check-outline'],
    ] as $card)<div class="col-md-6 col-xl-3"><div class="admin-card admin-stat-card h-100"><span class="admin-stat-icon"><i class="mdi {{ $card['icon'] }}"></i></span><div class="admin-stat-label">{{ $card['label'] }}</div><div class="admin-stat-value admin-stat-value-sm">{{ $card['value'] }}</div></div></div>@endforeach
</div>

@if(data_get($payment->meta, 'paymob_attempts.needs_attention') === true)
    <div class="alert alert-warning border-0 mb-4">
        <strong>{{ __('Needs attention') }}</strong>
        <div class="small">{{ __('Technical transaction evidence for troubleshooting and payment verification. Gateway capture does not prove merchant payout or bank settlement.') }}</div>
        @foreach(data_get($payment->meta, 'paymob_attempts.attention', []) as $evidence)
            <div class="border-top mt-2 pt-2 small">
                <div>{{ __('Provider status') }}: {{ $evidence['kind'] ?? 'â€”' }}</div>
                <div>{{ __('Paymob order id') }}: {{ $evidence['provider_order_id'] ?? 'â€”' }}</div>
                <div>{{ __('Paymob transaction id') }}: {{ $evidence['transaction_id'] ?? 'â€”' }}</div>
                @if(isset($evidence['amount_cents'], $evidence['currency']))
                    <div>{{ __('Amount') }}: {{ $evidence['currency'] }} {{ number_format(((int) $evidence['amount_cents']) / 100, 2) }}</div>
                @endif
                <div>{{ __('Created') }}: {{ $evidence['observed_at'] ?? 'â€”' }}</div>
            </div>
        @endforeach
    </div>
@endif

@if(auth()->user()?->hasPermission('payments.manage') && auth()->user()?->hasPermission('orders.manage') && auth()->user()?->hasPermission('payments.view'))
    @foreach(data_get($payment->meta, 'paymob_attempts.attention', []) as $item)
        @if(($item['kind'] ?? null) === 'distinct_success' && !($item['resolved'] ?? false) && filled($item['provider_owner_id'] ?? null))
            @php($recordRefund = filled($item['supplemental_payment_id'] ?? null))
            <div class="admin-card mb-4"><div class="admin-card-body">
                <h5>{{ $recordRefund ? __('Record verified excess refund') : __('Record verified excess capture') }}</h5>
                <p class="small text-muted">{{ __('Confirm the completed transaction against an independent provider statement outside Flowra. Enter non-secret evidence references only. This action records evidence; it does not initiate a payment or refund.') }}</p>
                <form method="POST" action="{{ route($recordRefund ? 'admin.payments.reconcile-refund' : 'admin.payments.reconcile-capture', $payment) }}" class="row g-3">
                    @csrf
                    @foreach([
                        'transaction_id' => __('Paymob transaction id'),
                        'provider_order_id' => __('Paymob order id'),
                        'integration_id' => __('Paymob integration ID'),
                        'provider_owner_id' => __('Provider owner ID'),
                        'currency' => __('Currency'),
                        'amount_cents' => __('Amount in minor units'),
                        'merchant_account_reference' => __('Merchant account reference'),
                        'evidence_reference' => __('Independent evidence reference'),
                        'provider_completed_at' => __('Provider completion time (UTC, YYYY-MM-DDTHH:MM:SSZ)'),
                    ] + ($recordRefund ? ['refund_transaction_id' => __('Provider refund transaction ID')] : []) as $field => $label)
                        <div class="col-md-6">
                            <label class="form-label" for="reconcile-{{ $loop->parent->index }}-{{ $field }}">{{ $label }}</label>
                            <input class="form-control" id="reconcile-{{ $loop->parent->index }}-{{ $field }}" name="{{ $field }}" required aria-required="true" maxlength="{{ $field === 'currency' ? 3 : ($field === 'amount_cents' ? 12 : 128) }}" @if($field === 'amount_cents') inputmode="numeric" @endif autocomplete="off">
                        </div>
                    @endforeach
                    <div class="col-12 form-check ms-2">
                        <input class="form-check-input" type="checkbox" value="1" required name="verified" id="reconcile-{{ $loop->index }}-verified">
                        <label class="form-check-label" for="reconcile-{{ $loop->index }}-verified">{{ __('I independently verified that this exact transaction completed at the provider.') }}</label>
                    </div>
                    <div class="col-12"><button type="submit" class="btn btn-warning">{{ $recordRefund ? __('Record verified excess refund') : __('Record verified excess capture') }}</button></div>
                </form>
            </div></div>
        @endif
    @endforeach
@endif

@php($providerReversalEvidence = data_get($payment->meta, 'provider_reversal_evidence'))
@if(is_array($providerReversalEvidence) && !($providerReversalEvidence['canonical_refund_recorded'] ?? false))
    <div class="alert alert-warning border-0 mb-4">
        <div class="d-flex gap-2 align-items-start">
            <i class="mdi mdi-alert-outline fs-5"></i>
            <div>
                <strong>{{ __('Needs attention') }}</strong>
                <div class="small mt-1">{{ __('Provider status') }}: {{ \Illuminate\Support\Str::headline((string) ($providerReversalEvidence['type'] ?? $payment->provider_status ?? '')) }}</div>
                @if(is_numeric($providerReversalEvidence['provider_refunded_amount_cents'] ?? null) && (int) $providerReversalEvidence['provider_refunded_amount_cents'] > 0)
                    <div class="small">{{ __('Amount') }}: {{ $payment->currency }} {{ number_format(((int) $providerReversalEvidence['provider_refunded_amount_cents']) / 100, 2) }}</div>
                @endif
                <div class="small">{{ __('Created') }}: {{ $providerReversalEvidence['observed_at'] ?? '—' }}</div>
            </div>
        </div>
    </div>
@endif

<div class="row g-4">
    <div class="col-xl-8">
        <div class="admin-card mb-4"><div class="admin-card-body">
            <div class="row g-4">
                <div class="col-md-6"><div class="admin-inline-label">{{ __('Method') }}</div><div class="fw-semibold">{{ $payment->method_label }}</div></div>
                <div class="col-md-6"><div class="admin-inline-label">{{ __('Status') }}</div><span class="badge admin-status-badge {{ $payment->status_badge_class }}">{{ $payment->status_label }}</span></div>
                <div class="col-md-6"><div class="admin-inline-label">{{ __('Provider') }}</div><div>{{ $payment->provider ?: '—' }}</div></div>
                <div class="col-md-6"><div class="admin-inline-label">{{ __('Provider status') }}</div><div>{{ $payment->provider_status ?: '—' }}</div></div>
                <div class="col-md-6"><div class="admin-inline-label">{{ __('Amount') }}</div><div class="fw-semibold"><bdi dir="ltr">{{ $payment->display_currency }} {{ number_format((float) $payment->amount, 2) }}</bdi></div></div>
                <div class="col-md-6"><div class="admin-inline-label">{{ __('Created') }}</div><div>{{ optional($payment->created_at)->format('d M Y, h:i A') ?: '—' }}</div></div>
                <div class="col-md-6"><div class="admin-inline-label">{{ __('Paid at') }}</div><div>{{ optional($payment->paid_at)->format('d M Y, h:i A') ?: '—' }}</div></div>
                <div class="col-md-6"><div class="admin-inline-label">{{ __('Reference') }}</div><div><span translate="no">{{ $payment->transaction_reference ?: '—' }}</span></div></div>
                @if($payment->method === \App\Models\Order::PAYMENT_METHOD_BANK_TRANSFER)
                    <div class="col-md-6"><div class="admin-inline-label">{{ __('Bank transfer reference') }}</div><div>{{ data_get($payment->meta, 'bank_transfer_reference') ?: '—' }}</div></div>
                @endif
            </div>
            @if($payment->notes)
                <hr>
                <div class="admin-inline-label">{{ __('Notes') }}</div>
                <div><span translate="no">{{ $payment->notes }}</span></div>
            @endif
        </div></div>

        @if($payment->order)
            <div class="admin-card mb-4"><div class="admin-card-body">
                <h4 class="mb-3">{{ __('Order snapshot') }}</h4>
                <div class="row g-4">
                    <div class="col-md-6"><div class="admin-inline-label">{{ __('Order') }}</div>@if(auth()->user()?->hasPermission('orders.view'))<a href="{{ route('admin.orders.show', $payment->order) }}" class="fw-semibold" data-payment-order-link><span translate="no">{{ $payment->order->order_number }}</span></a>@else<span class="fw-semibold"><span translate="no">{{ $payment->order->order_number }}</span></span>@endif</div>
                    <div class="col-md-6"><div class="admin-inline-label">{{ __('Customer') }}</div><div><span translate="no">{{ $payment->order->customer_name }}</span></div></div>
                    <div class="col-md-6"><div class="admin-inline-label">{{ __('Order status') }}</div><span class="badge admin-status-badge {{ $payment->order->status_badge_class }}">{{ $payment->order->status_label }}</span></div>
                    <div class="col-md-6"><div class="admin-inline-label">{{ __('Payment status') }}</div><span class="badge admin-status-badge {{ $payment->order->payment_status_badge_class }}">{{ $payment->order->payment_status_label }}</span></div>
                </div>
            </div></div>
        @endif

        <div class="admin-card"><div class="admin-card-body">
            <div class="d-flex justify-content-between align-items-center gap-2 mb-3"><div><h4 class="mb-1">{{ __('Gateway logs') }}</h4><p class="text-muted small mb-0">{{ __('Technical transaction evidence for troubleshooting and payment verification. Gateway capture does not prove merchant payout or bank settlement.') }}</p></div><span class="badge {{ data_get($payment->meta,'paymob_hmac_valid') === true ? 'badge-soft-success' : 'badge-soft-secondary' }}">{{ data_get($payment->meta,'paymob_hmac_valid') === true ? __('Verified') : __('Verification unavailable') }}</span></div>
            <div class="row g-4 mb-4">
                <div class="col-md-6"><div class="admin-inline-label">{{ __('Paymob order id') }}</div><div>{{ data_get($payment->meta, 'paymob_order_id') ?: '—' }}</div></div>
                <div class="col-md-6"><div class="admin-inline-label">{{ __('Paymob transaction id') }}</div><div>{{ data_get($payment->meta, 'paymob_transaction_id') ?: '—' }}</div></div>
                <div class="col-md-6"><div class="admin-inline-label">{{ __('Payment key created at') }}</div><div>{{ data_get($payment->meta, 'paymob_payment_key_created_at') ?: '—' }}</div></div>
                <div class="col-md-6"><div class="admin-inline-label">{{ __('HMAC valid') }}</div><div>{{ data_get($payment->meta, 'paymob_hmac_valid') === true ? __('Yes') : (data_get($payment->meta, 'paymob_hmac_valid') === false ? __('No') : '—') }}</div></div>
                <div class="col-md-6"><div class="admin-inline-label">{{ __('Last gateway transition') }}</div><div>{{ data_get($payment->meta, 'last_gateway_transition.status') ? \Illuminate\Support\Str::headline(data_get($payment->meta, 'last_gateway_transition.status')) : '—' }}</div><div class="small text-muted">{{ data_get($payment->meta, 'last_gateway_transition.at') ?: '—' }}</div></div>
                <div class="col-md-6"><div class="admin-inline-label">{{ __('Gateway transaction reference') }}</div><div class="text-break"><span translate="no">{{ data_get($payment->meta, 'last_gateway_transition.transaction_id') ?: $payment->transaction_reference ?: '—' }}</span></div></div>
                @if($payment->method === \App\Models\Order::PAYMENT_METHOD_ONLINE)
                    <div class="col-md-6"><div class="admin-inline-label">{{ __('Merchant settlement') }}</div><div>{{ __('Not tracked in Flowra V1') }}</div></div>
                @endif
            </div>

            <h5 class="mb-3">{{ __('Payment events timeline') }}</h5>
            <div class="d-flex flex-column gap-3">
                @forelse(data_get($payment->meta, 'events', []) as $event)
                    <div class="border rounded-4 p-3 bg-light-subtle">
                        <div class="fw-semibold">{{ $event['message'] ?? ($event['event'] ?? __('Payment event')) }}</div>
                        <div class="small text-muted mt-1">{{ $event['event'] ?? __('Event') }} • {{ $event['at'] ?? '—' }}</div>
                    </div>
                @empty
                    <div class="text-muted small">{{ __('No gateway events were recorded yet.') }}</div>
                @endforelse
            </div>

            @if(!empty(data_get($payment->meta, 'paymob_callback')))
                <hr>
                <h5 class="mb-3">{{ __('Last callback payload') }}</h5>
                <pre class="small admin-code-block mb-0" style="max-height: 420px;">{{ json_encode(data_get($payment->meta, 'paymob_callback'), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
            @endif
        </div></div>
    </div>

    <div class="col-xl-4">
        <div class="admin-card admin-card-sticky"><div class="admin-card-body">
            <div class="d-flex justify-content-between align-items-start gap-2 mb-3"><div><h4 class="mb-1">{{ __('Update payment status') }}</h4><p class="text-muted small mb-0">{{ __('Manual status changes affect the financial record and should match verified payment evidence.') }}</p></div><i class="mdi mdi-shield-alert-outline fs-4 text-muted"></i></div>
            @if($paymentLocked)
                <div class="alert alert-success border-0 mb-3">
                    <div class="d-flex gap-2 align-items-start">
                        <i class="mdi mdi-lock-check-outline fs-5"></i>
                        <div><strong>{{ __('Financial state locked') }}</strong><div class="small mt-1">{{ __('Paid and refunded payments cannot be changed manually. Use the order refund workflow when money is returned.') }}</div></div>
                    </div>
                </div>
            @else
                <div class="alert alert-info border-0 small">{{ __('Only safe next statuses are available. Manual changes should be backed by provider or transaction evidence.') }}</div>
            @endif
            <form method="POST" action="{{ route('admin.payments.update-status', $payment) }}" data-submit-loading data-payment-status-form data-current-status="{{ $payment->status }}" data-paid-status="{{ \App\Models\Payment::STATUS_PAID }}" data-failed-status="{{ \App\Models\Payment::STATUS_FAILED }}">
                @csrf
                @method('PATCH')
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="paymentDetailStatus">{{ __('Status') }}</label>
                    <select id="paymentDetailStatus" class="form-select" name="status" required aria-required="true" @disabled($paymentLocked)>
                        @foreach($statusOptions as $value => $label)
                            <option value="{{ $value }}" @selected($payment->status === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="paymentDetailProviderStatus">{{ __('Provider status') }}</label>
                    <input id="paymentDetailProviderStatus" type="text" name="provider_status" maxlength="255" class="form-control" @disabled($paymentLocked) value="{{ old('provider_status', $payment->provider_status) }}" placeholder="{{ __('Optional gateway status') }}">
                </div>
                @if($payment->method === \App\Models\Order::PAYMENT_METHOD_BANK_TRANSFER)
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="paymentDetailBankTransferReference">{{ __('Bank transfer reference') }}</label>
                        <input id="paymentDetailBankTransferReference" type="text" name="bank_transfer_reference" maxlength="255" class="form-control" @disabled($paymentLocked) value="{{ old('bank_transfer_reference', data_get($payment->meta, 'bank_transfer_reference')) }}" placeholder="{{ __('Bank transaction or transfer reference') }}">
                        <div class="form-text">{{ __('Required before a bank transfer can be marked Paid manually.') }}</div>
                    </div>
                @endif
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="paymentDetailNotes">{{ __('Notes') }}</label>
                    <textarea id="paymentDetailNotes" name="notes" rows="4" maxlength="1000" class="form-control" @disabled($paymentLocked) placeholder="{{ __('Optional internal payment notes') }}">{{ old('notes', $payment->notes) }}</textarea>
                </div>
                @unless($paymentLocked)<div class="alert alert-warning border-0 small">{{ __('Check the provider or transaction evidence before marking a payment as paid or failed.') }}</div>@endunless<button type="submit" class="btn btn-primary w-100 btn-text-icon" data-loading-text="{{ __('Saving...') }}" @disabled($paymentLocked)><i class="mdi mdi-content-save-check-outline"></i><span>{{ __('Save payment update') }}</span></button>
            </form>
        </div></div>
    </div>
</div>
</div>
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.querySelector('[data-payment-status-form]');
    if (!form) return;

    const status = form.querySelector('[name="status"]');

    form.addEventListener('submit', function () {
        if (!status || status.value === form.dataset.currentStatus) {
            form.removeAttribute('data-confirm-message');
            form.removeAttribute('data-confirm-ok');
            form.removeAttribute('data-confirm-cancel');
            return;
        }

        let message = null;
        if (status.value === form.dataset.paidStatus) {
            message = @json(__('Mark this payment as Paid manually? Confirm that the provider or transaction evidence proves the money was received.'));
        } else if (status.value === form.dataset.failedStatus) {
            message = @json(__('Mark this payment as Failed manually? For online payments this can release the active stock reservation.'));
        }

        if (message) {
            form.setAttribute('data-confirm-message', message);
            form.setAttribute('data-confirm-ok', @json(__('Confirm status change')));
            form.setAttribute('data-confirm-cancel', @json(__('Keep current status')));
        } else {
            form.removeAttribute('data-confirm-message');
            form.removeAttribute('data-confirm-ok');
            form.removeAttribute('data-confirm-cancel');
        }
    });
});
</script>
@endpush

@endsection
