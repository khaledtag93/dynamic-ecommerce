@extends('layouts.app')

@section('title', __('Order details') . ' | ' . ($storeSettings['store_name'] ?? 'Storefront'))

@section('content')
<section class="py-5 lc-page-shell customer-order-workspace">
    <div class="container">
        @php($latestPayment = $order->latestPayment)
        @php($currency = $order->display_currency)
        <div class="d-flex justify-content-between align-items-center mb-4 gap-3 flex-wrap">
            <div>
                <div class="text-uppercase small text-muted fw-bold mb-1">{{ __('Order details') }}</div>
                <h1 class="fw-bold mb-0 text-break"><bdi dir="ltr">{{ $order->order_number }}</bdi></h1>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <a href="{{ route('orders.index') }}" class="btn lc-btn-soft"><i class="bi bi-arrow-left me-2"></i>{{ __('My Orders') }}</a>
                <a href="{{ route('orders.receipt', $order) }}" class="btn lc-btn-soft" target="_blank" rel="noopener"><i class="bi bi-printer me-2"></i>{{ __('Print receipt') }}</a>
                @if($order->can_retry_online_payment && app(\App\Services\Commerce\PaymentService::class)->onlineGatewayConfigured())
                    <a href="{{ route('payments.paymob.redirect', $order) }}" class="btn lc-btn-primary" data-order-payment-retry>{{ __('Pay now securely') }}</a>
                @endif
                @if(($canRequestReturn ?? false) && ($remainingReturnableTotal ?? 0) > 0)
                    <a href="{{ route('returns.create', $order) }}" class="btn lc-btn-soft"><i class="bi bi-arrow-counterclockwise me-2"></i>{{ __('Request return') }}</a>
                @endif
                                @if($order->can_user_cancel && (($storeSettings['orders_allow_customer_cancellation'] ?? '1') === '1'))
                    <form method="POST" action="{{ route('orders.cancel', $order) }}" data-submit-loading class="d-flex gap-2 flex-wrap"
                        data-confirm-title="{{ __('Cancel order') }}"
                        data-confirm-message="{{ __('Are you sure you want to cancel this order?') }}"
                        data-confirm-subtitle="{{ __('If cancellation is still allowed, stock and the order timeline will be updated through the normal cancellation flow.') }}"
                        data-confirm-ok="{{ __('Cancel order') }}"
                        data-confirm-cancel="{{ __('Keep order') }}"
                        data-order-cancel-live>
                        @csrf
                        @method('PATCH')
                        <input type="hidden" name="cancelled_reason" value="Cancelled by customer from account area.">
                        <button type="submit" class="btn lc-btn-danger-soft" data-loading-text="{{ __('Cancelling...') }}"><i class="bi bi-x-circle me-2"></i>{{ __('Cancel order') }}</button>
                    </form>
                @endif
            </div>
        </div>

        <div class="small text-muted mb-3 d-none" data-order-live-status role="status" aria-live="polite"></div>

        <div class="row g-4">
            <div class="col-lg-8">
                <div class="lc-card p-4 mb-4">
                    <div class="d-flex justify-content-between flex-wrap gap-3 mb-4 align-items-start">
                        <div>
                            <div class="text-muted small text-uppercase fw-bold mb-2">{{ __('Status overview') }}</div>
                            <div class="d-flex gap-2 flex-wrap">
                                <div class="customer-order-status-item"><span class="small text-muted">{{ __('Order status') }}</span><span data-order-status class="lc-status-badge {{ $order->status === \App\Models\Order::STATUS_COMPLETED ? 'lc-badge-success' : ($order->status === \App\Models\Order::STATUS_CANCELLED ? 'lc-badge-danger' : 'lc-badge-processing') }}">{{ $order->status_label }}</span></div>
                                <div class="customer-order-status-item"><span class="small text-muted">{{ __('Payment status') }}</span><span data-order-payment-status class="lc-status-badge {{ $order->payment_status === \App\Models\Order::PAYMENT_STATUS_PAID ? 'lc-badge-success' : ($order->payment_status === \App\Models\Order::PAYMENT_STATUS_FAILED ? 'lc-badge-danger' : 'lc-badge-unpaid') }}">{{ $order->payment_status_label }}</span></div>
                                <div class="customer-order-status-item"><span class="small text-muted">{{ __('Delivery status') }}</span><span data-order-delivery-status class="lc-status-badge {{ $order->delivery_status === \App\Models\Order::DELIVERY_STATUS_DELIVERED ? 'lc-badge-success' : ($order->delivery_status === \App\Models\Order::DELIVERY_STATUS_CANCELLED ? 'lc-badge-danger' : 'lc-badge-processing') }}">{{ $order->delivery_status_label }}</span></div>
                            </div>
                        </div>
                        <div class="text-end">
                            <div class="text-muted small">{{ __('Placed at') }}</div>
                            <strong>{{ optional($order->placed_at ?? $order->created_at)->format('d M Y, h:i A') }}</strong>
                        </div>
                    </div>

                    @if($order->can_retry_online_payment && $latestPayment && !empty(data_get($latestPayment->meta, 'checkout_error')))
                        <div class="alert alert-warning rounded-4 mb-4" data-order-payment-retry-notice>
                            <div class="fw-semibold mb-1">{{ __('Secure payment session could not be opened.') }}</div>
                            <div class="small mb-0">{{ __('You can try opening the secure payment page again. If the problem continues, contact support with your order number.') }}</div>
                        </div>
                    @endif

                    <div class="table-responsive">
                        <table class="table align-middle lc-table-hover mb-0 customer-order-items" role="table" aria-label="{{ __('Items') }}">
                            <thead role="rowgroup">
                                <tr role="row">
                                    <th scope="col" role="columnheader">{{ __('Product') }}</th>
                                    <th scope="col" role="columnheader">{{ __('Price') }}</th>
                                    <th scope="col" role="columnheader">{{ __('Qty') }}</th>
                                    <th class="text-end" scope="col" role="columnheader">{{ __('Total') }}</th>
                                </tr>
                            </thead>
                            <tbody role="rowgroup">
                                @foreach($order->items as $item)
                                    <tr role="row">
                                        <td role="cell">
                                            <span class="customer-order-field" aria-hidden="true">{{ __('Product') }}</span>
                                            <div class="fw-semibold text-break" translate="no">{{ $item->product_name }}</div>
                                            @if($item->variant_name)
                                                <div class="small text-muted" data-order-item-variant translate="no">{{ $item->variant_name }}</div>
                                            @endif
                                            @if($item->sku)
                                                <div class="small text-muted">SKU: <bdi dir="ltr">{{ $item->sku }}</bdi></div>
                                            @endif
                                        </td>
                                        <td role="cell"><span class="customer-order-field" aria-hidden="true">{{ __('Price') }}</span><bdi dir="ltr">{{ $currency }} {{ number_format($item->unit_price, 2) }}</bdi></td>
                                        <td role="cell"><span class="customer-order-field" aria-hidden="true">{{ __('Qty') }}</span>{{ $item->quantity }}</td>
                                        <td role="cell" class="text-end fw-semibold"><span class="customer-order-field" aria-hidden="true">{{ __('Total') }}</span><bdi dir="ltr">{{ $currency }} {{ number_format($item->line_total, 2) }}</bdi></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="lc-card p-4 mb-4">
                    <h4 class="fw-bold mb-3">{{ __('Order summary') }}</h4>
                    <div class="lc-summary-list">
                        <div class="row-item"><span class="text-muted">{{ __('Subtotal') }}</span><strong>{{ $currency }} {{ number_format($order->subtotal, 2) }}</strong></div>
                        <div class="row-item"><span class="text-muted">{{ __('Discount') }}</span><strong>-{{ $currency }} {{ number_format($order->discount_total, 2) }}</strong></div>
                        <div class="row-item"><span class="text-muted">{{ __('Shipping') }}</span><strong>{{ $currency }} {{ number_format($order->shipping_total, 2) }}</strong></div>
                        <div class="row-item"><span class="text-muted">{{ __('Tax') }}</span><strong>{{ $currency }} {{ number_format($order->tax_total, 2) }}</strong></div>
                        <hr>
                        <div class="row-item fs-5"><span class="fw-bold">{{ __('Grand total') }}</span><strong>{{ $currency }} {{ number_format($order->grand_total, 2) }}</strong></div>
                    </div>
                </div>

                @if($order->returnRequests->isNotEmpty())
                    <div class="lc-card p-4 mb-4">
                        <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap mb-3">
                            <div>
                                <h4 class="fw-bold mb-1">{{ __('Return history') }}</h4>
                                <div class="text-muted small">{{ __('Return requests linked to this order.') }}</div>
                            </div>
                            <a href="{{ route('returns.index') }}" class="btn lc-btn-soft btn-sm">{{ __('My Returns') }}</a>
                        </div>
                        <div class="d-grid gap-2">
                            @foreach($order->returnRequests as $returnRequest)
                                <a href="{{ route('returns.show', $returnRequest) }}" class="border rounded-4 p-3 text-decoration-none text-body d-flex justify-content-between align-items-center gap-3 flex-wrap">
                                    <div>
                                        <div class="fw-bold">{{ $returnRequest->reference }}</div>
                                        <div class="text-muted small">{{ optional($returnRequest->requested_at)->format('d M Y, h:i A') }}</div>
                                    </div>
                                    <span class="lc-status-badge {{ $returnRequest->status === $returnRequest::STATUS_COMPLETED ? 'lc-badge-success' : (in_array($returnRequest->status, [$returnRequest::STATUS_REJECTED, $returnRequest::STATUS_CANCELLED], true) ? 'lc-badge-danger' : 'lc-badge-processing') }}">{{ $returnRequest->status_label }}</span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            <div class="col-lg-4">
                <div class="lc-card p-4 mb-4">
                    @if($order->sales_channel === $order::SALES_CHANNEL_POS)
                        <h4 class="fw-bold mb-3">{{ __('In-store purchase') }}</h4>
                        <div class="text-muted small">{{ __('This purchase was completed at the store counter. No shipping address is required.') }}</div>
                        <hr>
                        <div class="d-flex justify-content-between flex-wrap gap-2"><span class="text-muted">{{ __('Fulfillment') }}</span><strong>{{ __('Store pickup') }}</strong></div>
                    @elseif($order->delivery_method === $order::DELIVERY_METHOD_PICKUP || data_get($order->shipping_snapshot, 'pickup') === true)
                        <h4 class="fw-bold mb-3">{{ __('Store pickup') }}</h4>
                        <p class="text-muted small">{{ __('This order is for collection at the store. Contact support to confirm pickup arrangements.') }}</p>
                        <div class="d-flex justify-content-between flex-wrap gap-2"><span class="text-muted">{{ __('Delivery method') }}</span><strong>{{ $order->delivery_method_label }}</strong></div>
                    @else
                        <h4 class="fw-bold mb-3">{{ __('Shipping address') }}</h4>
                        <div class="text-muted small">{{ $order->shipping_address_line_1 }}<br>@if($order->shipping_address_line_2){{ $order->shipping_address_line_2 }}<br>@endif{{ $order->shipping_city }} {{ $order->shipping_state }}<br>{{ $order->shipping_country }}</div>
                        @if($order->tracking_number || $order->shipping_provider)
                            <hr>
                            <div class="d-flex justify-content-between flex-wrap gap-2"><span class="text-muted">{{ __('Courier') }}</span><strong>{{ $order->shipping_provider ?: '—' }}</strong></div>
                            <div class="d-flex justify-content-between flex-wrap gap-2"><span class="text-muted">{{ __('Tracking number') }}</span><strong>{{ $order->tracking_number ?: '—' }}</strong></div>
                        @endif
                    @endif
                </div>

                <div class="lc-card p-4 mb-4">
                    <h4 class="fw-bold mb-3">{{ __('Payment instructions') }}</h4>
                    <div class="text-muted small" data-order-payment-instructions>{{ $paymentInstructions }}</div>
                    @if($order->payment_method === \App\Models\Order::PAYMENT_METHOD_ONLINE && $latestPayment)
                        <hr>
                        <div class="small text-muted mb-2">{{ __('Payment status') }}</div>
                        <div class="fw-semibold mb-2">{{ $order->payment_status_label }}</div>
                        @if(!empty(data_get($latestPayment->meta, 'paymob_payment_key_created_at')))
                            <div class="small text-muted mb-2">{{ __('Last secure payment session created at') }}: {{ data_get($latestPayment->meta, 'paymob_payment_key_created_at') }}</div>
                        @endif
                        @if(!empty(data_get($latestPayment->meta, 'checkout_error_at')))
                            <div class="small text-danger">{{ __('Last checkout start failure') }}: {{ data_get($latestPayment->meta, 'checkout_error_at') }}</div>
                        @endif
                    @endif
                </div>

                <div class="lc-card p-4">
                    <h4 class="fw-bold mb-3">{{ __('Need help?') }}</h4>
                    <div class="text-muted small mb-3">{{ __('You can keep tracking payment and delivery updates from your account notifications.') }}</div>
                    <a href="{{ route('support.create', ['order_id' => $order->id]) }}" class="btn lc-btn-soft btn-sm">
                        <i class="bi bi-headset me-2"></i>{{ __('Contact support') }}
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.querySelector('form[data-order-cancel-live]');
    if (!form) return;

    form.addEventListener('submit', async function (event) {
        if (form.dataset.pending === '1') {
            event.preventDefault();
            event.stopImmediatePropagation();
            return;
        }
        if (form.dataset.confirmed !== '1') return;

        delete form.dataset.confirmed;
        event.preventDefault();
        event.stopImmediatePropagation();

        form.dataset.pending = '1';
        form.setAttribute('aria-busy', 'true');
        form.classList.add('lc-loading');

        const button = event.submitter || form.querySelector('button[type="submit"]');
        const originalButtonHtml = button?.innerHTML || '';
        const liveStatus = document.querySelector('[data-order-live-status]');

        if (button) {
            const loadingText = button.dataset.loadingText;
            button.disabled = true;
            button.setAttribute('aria-disabled', 'true');
            if (loadingText) {
                button.innerHTML = '<span class="lc-loading-spinner" aria-hidden="true"></span>' + loadingText;
            }
        }

        if (liveStatus) {
            liveStatus.textContent = '';
            liveStatus.classList.add('d-none');
            liveStatus.classList.remove('text-danger', 'text-success');
        }

        const release = () => {
            delete form.dataset.pending;
            form.removeAttribute('aria-busy');
            form.classList.remove('lc-loading');

            if (button) {
                button.disabled = false;
                button.removeAttribute('aria-disabled');
                button.innerHTML = originalButtonHtml;
            }
        };

        try {
            const response = await fetch(form.action, {
                method: 'PATCH',
                headers: {
                    'Accept': 'application/json',
                    'X-Order-Cancel-Live': '1',
                    'X-CSRF-TOKEN': form.querySelector('input[name="_token"]').value,
                    'Content-Type': 'application/json',
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    cancelled_reason: form.querySelector('input[name="cancelled_reason"]')?.value || null,
                }),
            });

            const payload = await response.json().catch(() => ({}));
            if (!response.ok) {
                const firstError = Object.values(payload.errors || {}).flat()[0];
                throw new Error(firstError || payload.message || @json(__('Could not cancel this order. Please try again.')));
            }
            const order = payload.order || {};
            const status = document.querySelector('[data-order-status]');
            const payment = document.querySelector('[data-order-payment-status]');
            const delivery = document.querySelector('[data-order-delivery-status]');

            if (status) {
                status.textContent = order.status_label || status.textContent;
                status.className = 'lc-status-badge lc-badge-danger';
            }
            if (payment) {
                payment.textContent = order.payment_status_label || payment.textContent;
                payment.className = 'lc-status-badge ' + (order.payment_status === 'paid' || order.payment_status === 'refunded' ? 'lc-badge-success' : (order.payment_status === 'failed' ? 'lc-badge-danger' : 'lc-badge-unpaid'));
            }
            if (delivery) {
                delivery.textContent = order.delivery_status_label || delivery.textContent;
                delivery.className = 'lc-status-badge lc-badge-danger';
            }
            if (liveStatus) {
                liveStatus.textContent = payload.message || @json(__('Order cancelled successfully. Stock was restored and the order timeline was updated.'));
                liveStatus.classList.remove('d-none', 'text-danger');
                liveStatus.classList.add('text-success');
            }

            document.querySelectorAll('[data-order-payment-retry], [data-order-payment-retry-notice]').forEach((element) => element.remove());
            const instructions = document.querySelector('[data-order-payment-instructions]');
            if (instructions && typeof order.payment_instructions === 'string') instructions.textContent = order.payment_instructions;
            form.remove();
        } catch (error) {
            release();
            if (liveStatus) {
                liveStatus.textContent = error.message;
                liveStatus.classList.remove('d-none', 'text-success');
                liveStatus.classList.add('text-danger');
            }
        }
    }, true);
});
</script>
@endpush

@push('styles')
<style>
.customer-order-status-item{display:grid;gap:.25rem;min-width:0}
.customer-order-workspace .row > *{min-width:0}
.customer-order-items td{overflow-wrap:anywhere}
.customer-order-field{display:none}
@media(max-width:767.98px){
.customer-order-workspace .lc-card{padding:1rem!important}
.customer-order-workspace .customer-order-items,.customer-order-items tbody{display:block;width:100%;min-width:0}
.customer-order-items thead{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}
.customer-order-items tbody tr{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.6rem;padding:.8rem;margin-bottom:.65rem;border:1px solid var(--lc-border);border-radius:var(--lc-control-radius)}
.customer-order-items tbody td{display:block;min-width:0;padding:0;border:0;text-align:start!important;white-space:normal;overflow-wrap:anywhere}
.customer-order-items tbody td:first-child,.customer-order-items tbody td:last-child{grid-column:1/-1}
.customer-order-field{display:block;font-size:.78rem;font-weight:600;color:var(--lc-muted);margin-bottom:.2rem}
.customer-order-workspace .row-item{gap:.65rem;flex-wrap:wrap}
.customer-order-workspace .btn{min-height:44px;white-space:normal}
}
</style>
@endpush
