@extends('layouts.app')

@section('title', __('Cart') . ' | ' . ($storeSettings['store_name'] ?? 'Storefront'))

@section('content')
<section class="py-5 lc-page-shell">
    <div class="container">
        <div class="lc-cart-shell" data-cart-live-root>
            <div class="lc-cart-toolbar">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">
                    <div>
                        <div class="text-uppercase small text-muted fw-bold">{{ __('Cart') }}</div>
                        <h1 class="lc-section-title mb-2">{{ __('Review your cart') }}</h1>
                        <p class="text-muted mb-0">{{ __('Review your products, quantities, coupon, and total before checkout.') }}</p>
                    </div>
                    <span class="lc-badge"><i class="bi bi-bag-check"></i>{{ __('Ready for checkout') }}</span>
                </div>

                <div class="lc-progress-strip">
                    <div class="lc-progress-step is-active lc-state-pulse">
                        <span class="lc-progress-step__dot">1</span>
                        <div>
                            <div class="lc-progress-step__title">{{ __('Cart review') }}</div>
                            <div class="lc-progress-step__copy">{{ __('Quantities, coupon, and totals.') }}</div>
                        </div>
                    </div>
                    <div class="lc-progress-step">
                        <span class="lc-progress-step__dot">2</span>
                        <div>
                            <div class="lc-progress-step__title">{{ __('Checkout details') }}</div>
                            <div class="lc-progress-step__copy">{{ __('Address, payment, and final review.') }}</div>
                        </div>
                    </div>
                    <div class="lc-progress-step">
                        <span class="lc-progress-step__dot">3</span>
                        <div>
                            <div class="lc-progress-step__title">{{ __('Order placed') }}</div>
                            <div class="lc-progress-step__copy">{{ __('Confirmation and next steps.') }}</div>
                        </div>
                    </div>
                </div>

                @if(!empty($shippingGoal))
                    <div class="lc-card p-3 p-lg-4 cart-aov-progress">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                            <strong>{{ $shippingGoal['qualified'] ? __('Free shipping unlocked') : __('Get closer to free shipping') }}</strong>
                            <span class="lc-badge"><i class="bi bi-truck"></i>{{ __('Goal') }}: EGP {{ number_format($shippingGoal['goal'], 2) }}</span>
                        </div>
                        <div class="text-muted small mb-3">
                            {{ $shippingGoal['qualified'] ? __('Great. This order already qualifies for the shipping goal.') : __('Add :amount more to reach the shipping goal.', ['amount' => 'EGP ' . number_format($shippingGoal['remaining'], 2)]) }}
                        </div>
                        <div class="cart-aov-progress__bar"><span style="width: {{ $shippingGoal['progress'] }}%"></span></div>
                    </div>
                @endif

                @include('frontend.partials.behavioral-offers', ['cards' => $behavioralOffers['cards'] ?? collect()])

                <div class="cart-live-status small text-muted mt-2 d-none" data-cart-live-status role="status" aria-live="polite"></div>
                <a href="{{ route('cart.index') }}" data-cart-reload hidden>{{ __('Reload cart') }}</a>
            </div>

            @if($cart['items']->isEmpty())
                <div class="lc-empty-panel">
                    <div class="lc-section-empty__icon"><i class="bi bi-bag-x"></i></div>
                    <h2 class="h4 fw-bold mb-2">{{ __('Your cart is empty') }}</h2>
                    <p class="text-muted mb-4">{{ __('Start shopping and add the products you need to your cart.') }}</p>
                    <a href="{{ route('frontend.home') }}" class="btn lc-btn-primary">{{ __('Browse products') }}</a>
                </div>
            @else
                <div class="row g-4 align-items-start">
                    <div class="col-lg-8">
                        <div class="lc-card p-3 p-lg-4">
                            <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-4">
                                <div>
                                    <h4 class="fw-bold mb-1">{{ __('Cart items') }}</h4>
                                    <div class="text-muted small">{{ __('Review product details, quantity, and line totals before continuing.') }}</div>
                                </div>
                                <span class="lc-badge" data-cart-items-badge><i class="bi bi-box-seam"></i>{{ __(':count items', ['count' => $cart['items_count']]) }}</span>
                            </div>

                            <div class="d-grid gap-3">
                                @foreach($cart['items'] as $item)
                                    @php($productSlug = $item->meta['product_slug'] ?? optional($item->product)->slug)
                                    <article class="lc-cart-item" data-cart-item="{{ $item->id }}">
                                        @if($productSlug)
                                            <a href="{{ route('frontend.products.show', ['product' => $productSlug] + ($item->product_variant_id ? ['variant_id' => $item->product_variant_id] : [])) }}" class="lc-cart-item__media">
                                                <img src="{{ $item->image_url ?: asset('images/storefront-placeholder.svg') }}" alt="{{ $item->product_name }}">
                                            </a>
                                        @else
                                            <div class="lc-cart-item__media">
                                                <img src="{{ $item->image_url ?: asset('images/storefront-placeholder.svg') }}" alt="{{ $item->product_name }}">
                                            </div>
                                        @endif

                                        <div class="lc-cart-item__meta">
                                            <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
                                                <div>
                                                    @if($productSlug)
                                                        <a href="{{ route('frontend.products.show', ['product' => $productSlug] + ($item->product_variant_id ? ['variant_id' => $item->product_variant_id] : [])) }}" class="lc-cart-item__title text-dark">{{ $item->product_name }}</a>
                                                    @else
                                                        <div class="lc-cart-item__title text-dark">{{ $item->product_name }}</div>
                                                    @endif
                                                    @if($item->variant_name)
                                                        <div class="lc-cart-item__sub">{{ $item->variant_name }}</div>
                                                    @endif
                                                </div>
                                                <span class="lc-badge">{{ __('Price') }}: EGP {{ number_format($item->unit_price, 2) }}</span>
                                            </div>

                                            <div class="lc-inline-note">
                                                <i class="bi bi-info-circle"></i>
                                                <span>{{ __('Change quantity and the cart will refresh automatically.') }}</span>
                                            </div>

                                            <div class="d-flex justify-content-between align-items-center gap-3 flex-wrap">
                                                <form method="POST" action="{{ route('cart.update', $item) }}" class="d-flex align-items-center gap-2 cart-qty-auto-form">
                                                    @csrf
                                                    @method('PATCH')
                                                    <div class="lc-qty-shell">
                                                        <label for="cartQuantity{{ $item->id }}" class="small text-muted fw-bold">{{ __('Qty') }}</label>
                                                        <button type="button" class="btn lc-btn-soft cart-qty-step" data-cart-step="-1" aria-label="{{ __('Decrease quantity') }}">−</button>
                                                        <input id="cartQuantity{{ $item->id }}" type="number" name="quantity" min="1" step="1" inputmode="numeric" value="{{ $item->quantity }}" class="form-control lc-form-control text-center" required aria-required="true">
                                                        <button type="button" class="btn lc-btn-soft cart-qty-step" data-cart-step="1" aria-label="{{ __('Increase quantity') }}">+</button>
                                                    </div>
                                                    <button type="submit" class="btn lc-btn-soft cart-qty-update-fallback" data-loading-text="{{ __('Updating...') }}">{{ __('Updating...') }}</button>
                                                </form>

                                                <div class="lc-cart-item__actions d-flex align-items-center gap-2 ms-auto">
                                                    <div class="text-end">
                                                        <div class="small text-muted">{{ __('Line total') }}</div>
                                                        <div class="fw-bold fs-5">EGP <span data-cart-line-total>{{ number_format($item->line_total, 2) }}</span></div>
                                                    </div>
                                                    <form method="POST" action="{{ route('cart.destroy', $item) }}" data-submit-loading
                                                          data-confirm-title="{{ __('Remove item') }}"
                                                          data-confirm-message="{{ __('Remove this item from your cart?') }}"
                                                          data-confirm-subtitle="{{ __('You can add the product again later if you change your mind.') }}"
                                                          data-confirm-ok="{{ __('Remove item') }}"
                                                          data-confirm-cancel="{{ __('Keep item') }}">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button class="btn lc-btn-danger-soft" type="submit" data-loading-text="{{ __('Removing...') }}">{{ __('Remove') }}</button>
                                                    </form>
                                                </div>
                                            </div>
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-4">
                        <div class="lc-summary-card-sticky d-grid gap-3">
                            <div class="lc-card p-4 lc-coupon-box" data-cart-coupon-box>
                                <div class="d-flex justify-content-between align-items-center gap-3 mb-3">
                                    <div>
                                        <h4 class="fw-bold mb-1">{{ __('Coupon') }}</h4>
                                        <div class="text-muted small">{{ __('Apply an available code before checkout.') }}</div>
                                    </div>
                                    <span class="lc-status-badge lc-badge-completed" data-cart-coupon-code @if(!$cart['coupon_code']) hidden @endif>{{ $cart['coupon_code'] ?? '' }}</span>
                                </div>

                                <div data-cart-coupon-applied @if(!$cart['coupon']) hidden @endif>
                                    <div class="lc-note-card p-3 mb-3">
                                        <div class="fw-bold mb-1" data-cart-coupon-label>{{ $cart['coupon_label'] ?? '' }}</div>
                                        <div class="text-muted small">{{ __('Discount applied successfully to this cart.') }}</div>
                                    </div>
                                    <form method="POST" action="{{ route('cart.coupon.remove') }}" data-cart-coupon-remove>
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn lc-btn-soft w-100" type="submit" data-loading-text="{{ __('Removing...') }}">{{ __('Remove coupon') }}</button>
                                    </form>
                                </div>

                                <form method="POST" action="{{ route('cart.coupon.apply') }}" data-cart-coupon-apply @if($cart['coupon']) hidden @endif>
                                    @csrf
                                    <label class="visually-hidden" for="cartCouponCode">{{ __('Coupon code') }}</label>
                                    <div class="input-group">
                                        <input id="cartCouponCode" type="text" name="coupon_code" maxlength="50" value="{{ old('coupon_code') }}" class="form-control lc-form-control" placeholder="{{ __('Enter coupon code') }}" autocomplete="off" required aria-required="true">
                                        <button class="btn lc-btn-primary" type="submit" data-loading-text="{{ __('Applying...') }}">{{ __('Apply') }}</button>
                                    </div>
                                </form>
                            </div>

                            @if(($offerSignals ?? collect())->isNotEmpty())
                                <div class="lc-card p-4 cart-offers-card">
                                    <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                                        <div>
                                            <h4 class="fw-bold mb-1">{{ __('Available offers') }}</h4>
                                            <div class="text-muted small">{{ __('Offers and products available for this cart.') }}</div>
                                        </div>
                                        <span class="lc-badge"><i class="bi bi-magic"></i>{{ __('Suggested offers') }}</span>
                                    </div>
                                    <div class="d-grid gap-3">
                                        @foreach($offerSignals as $signal)
                                            <article class="cart-offer-signal">
                                                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                                    <span class="cart-offer-signal__chip">{{ $signal['chip'] }}</span>
                                                    <strong class="small">{{ $signal['emphasis'] }}</strong>
                                                </div>
                                                <div class="fw-bold mb-1">{{ $signal['headline'] }}</div>
                                                <div class="text-muted small">{{ $signal['copy'] }}</div>
                                            </article>
                                        @endforeach
                                    </div>
                                </div>
                            @endif

                            <div class="lc-card p-4">
                                <div class="d-flex justify-content-between align-items-start gap-2 mb-4">
                                    <div>
                                        <h4 class="fw-bold mb-1">{{ __('Order summary') }}</h4>
                                        <div class="text-muted small">{{ __('Check subtotal, discounts, shipping, and final total.') }}</div>
                                    </div>
                                    <span class="lc-badge"><i class="bi bi-bag-check"></i>{{ __('Ready') }}</span>
                                </div>

                                <div class="lc-summary-row"><span class="text-muted">{{ __('Items') }}</span><strong data-cart-items-count>{{ $cart['items_count'] }}</strong></div>
                                <div class="lc-summary-row"><span class="text-muted">{{ __('Subtotal') }}</span><strong>EGP <span data-cart-subtotal>{{ number_format($cart['subtotal'], 2) }}</span></strong></div>
                                <div class="lc-summary-row" data-cart-coupon-discount-row @if(($cart['coupon_discount'] ?? 0) <= 0) hidden @endif>
                                    <span class="text-muted">{{ __('Coupon discount') }}</span>
                                    <strong class="text-success">- EGP <span data-cart-coupon-discount>{{ number_format($cart['coupon_discount'] ?? 0, 2) }}</span></strong>
                                </div>
                                <div class="lc-summary-row" data-cart-promotion-discount-row @if(($cart['promotion_discount'] ?? 0) <= 0) hidden @endif>
                                    <span class="text-muted">{{ __('Promotion') }}</span>
                                    <strong class="text-success">- EGP <span data-cart-promotion-discount>{{ number_format($cart['promotion_discount'] ?? 0, 2) }}</span></strong>
                                </div>
                                <div class="lc-summary-row"><span class="text-muted">{{ __('Shipping') }}</span><strong>{{ __('Calculated at checkout') }}</strong></div>
                            @if(!empty($shippingGoal) && !$shippingGoal['qualified'])
                                <div class="lc-note-card p-3 mt-3">
                                    <div class="fw-bold mb-1">{{ __('Shipping goal') }}</div>
                                    <div class="small text-muted">{{ __('You are only :amount away from the shipping target.', ['amount' => 'EGP ' . number_format($shippingGoal['remaining'], 2)]) }}</div>
                                </div>
                            @endif
                                <div class="lc-summary-row"><span class="text-muted">{{ __('Tax') }}</span><strong>EGP <span data-cart-tax>{{ number_format($cart['tax'], 2) }}</span></strong></div>
                                <div class="lc-summary-divider"></div>
                                <div class="lc-summary-row fs-5"><span class="fw-bold">{{ __('Total before shipping') }}</span><span class="fw-bold">EGP <span data-cart-total>{{ number_format($cart['total'], 2) }}</span></span></div>

                                <div class="lc-note-card p-3 mb-3">
                                    <div class="fw-bold mb-1">{{ __('Before checkout') }}</div>
                                    <div class="text-muted small">{{ __('Continue to checkout to confirm your address and payment method.') }}</div>
                                </div>

                                @auth
                                    <a href="{{ route('checkout.index') }}" class="btn lc-btn-primary w-100" data-cart-checkout>{{ __('Proceed to checkout') }}</a>
                                @else
                                    <a href="{{ route('login') }}" class="btn lc-btn-primary w-100">{{ __('Login to continue') }}</a>
                                @endauth
                            </div>
                        </div>
                    </div>
                </div>

                @if(($upsellProducts ?? collect())->isNotEmpty())
                    <section class="mt-4">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">
                            <div>
                                <span class="lc-section-kicker">{{ __('Suggested products') }}</span>
                                <h2 class="h4 fw-bold mb-0">{{ __('You may also like') }}</h2>
                            </div>
                            <span class="lc-badge"><i class="bi bi-graph-up-arrow"></i>{{ __('More products') }}</span>
                        </div>
                        <div class="row g-4">
                            @foreach($upsellProducts as $product)
                                <div class="col-md-6 col-xl-4">
                                    @include('frontend.sections.partials.product-card', ['product' => $product])
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif


                @include('frontend.sections.ai-recommendation-strip', [
                    'products' => $aiRecommendedProducts ?? collect(),
                    'subtitle' => __('Recommended'),
                    'title' => __('Products you may also need'),
                    'description' => __('Useful products that can go well with your current cart.'),
                    'insight' => $aiRecommendationInsight ?? null,
                    'badge' => __('Recommended'),
                ])

                @include('frontend.sections.personalized-product-strip', [
                    'products' => $personalizedProducts ?? collect(),
                    'subtitle' => __('Recommended for you'),
                    'title' => __('More products to consider'),
                    'description' => __('A simple selection of products you may want to add before checkout.'),
                    'badge' => __('Suggested'),
                ])

                @include('frontend.sections.personalized-product-strip', [
                    'products' => $recentlyViewedProducts ?? collect(),
                    'subtitle' => __('Recently viewed'),
                    'title' => __('Still thinking about these?'),
                    'description' => __('Products you opened recently are saved here for easy access.'),
                    'badge' => __('Recently viewed'),
                ])
            @endif
        </div>
    </div>
</section>
@endsection


@push('styles')
<style>
.cart-offers-card{background:linear-gradient(180deg,var(--lc-surface) 0%,color-mix(in srgb,var(--lc-soft) 76%, white) 100%)}.cart-offer-signal{padding:.95rem;border-radius:1rem;background:color-mix(in srgb,var(--lc-surface) 92%,transparent);border:1px solid color-mix(in srgb,var(--lc-border) 80%, white);box-shadow:0 12px 30px color-mix(in srgb,var(--lc-primary) 7%, transparent)}.cart-offer-signal__chip{display:inline-flex;align-items:center;padding:.35rem .6rem;border-radius:999px;background:color-mix(in srgb,var(--lc-soft) 82%,var(--lc-surface));border:1px solid color-mix(in srgb,var(--lc-primary) 18%,var(--lc-border));color:var(--lc-primary-dark);font-size:.75rem;font-weight:800}
.cart-aov-progress__bar{height:10px;border-radius:999px;background:color-mix(in srgb,var(--lc-border) 70%, white);overflow:hidden}.cart-aov-progress__bar span{display:block;height:100%;border-radius:inherit;background:linear-gradient(90deg,var(--lc-primary),var(--lc-secondary))}.cart-aov-progress{background:linear-gradient(180deg,var(--lc-surface) 0%,color-mix(in srgb,var(--lc-soft) 72%, white) 100%)}
.cart-qty-step{display:none}.cart-live-enabled .lc-qty-shell{gap:.25rem;max-width:100%;flex-wrap:wrap}.cart-live-enabled .lc-qty-shell .form-control{width:64px;min-width:0}.cart-live-enabled .cart-qty-step{display:inline-flex;align-items:center;justify-content:center;flex:0 0 auto}.cart-live-enabled .cart-qty-update-fallback{display:none}.cart-remove-btn{font-weight:900}.cart-qty-auto-form[aria-busy="true"] input{opacity:.65}.cart-live-status{min-height:1.25rem}
</style>
@endpush


@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const root = document.querySelector('[data-cart-live-root]');
    if (!root || typeof window.fetch !== 'function') return;

    root.classList.add('cart-live-enabled');

    const status = root.querySelector('[data-cart-live-status]');
    const itemsLabelTemplate = @json(__(':count items', ['count' => '__COUNT__']));
    const formatter = new Intl.NumberFormat(document.documentElement.lang || 'en', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    });

    const money = (value) => formatter.format(Number(value || 0));
    const showStatus = (message, isError = false) => {
        if (!status) return;
        status.textContent = message || '';
        status.classList.toggle('text-danger', isError);
        status.classList.toggle('text-success', !isError && Boolean(message));
        status.classList.toggle('text-muted', !message);
        status.classList.toggle('d-none', !message);
    };

    const updateSummary = (cart) => {
        const setText = (selector, value) => {
            const node = root.querySelector(selector);
            if (node) node.textContent = value;
        };

        setText('[data-cart-items-count]', String(cart.items_count));
        document.querySelectorAll('[data-layout-cart-count]').forEach(node => { node.textContent = String(cart.items_count); });
        setText('[data-cart-subtotal]', money(cart.subtotal));
        setText('[data-cart-coupon-discount]', money(cart.coupon_discount));
        setText('[data-cart-promotion-discount]', money(cart.promotion_discount));
        setText('[data-cart-tax]', money(cart.tax));
        setText('[data-cart-total]', money(cart.total));

        const badge = root.querySelector('[data-cart-items-badge]');
        if (badge) {
            badge.innerHTML = '<i class="bi bi-box-seam"></i>' +
                itemsLabelTemplate.replace('__COUNT__', String(cart.items_count));
        }

        const couponRow = root.querySelector('[data-cart-coupon-discount-row]');
        if (couponRow) couponRow.hidden = Number(cart.coupon_discount || 0) <= 0;

        const promotionRow = root.querySelector('[data-cart-promotion-discount-row]');
        if (promotionRow) promotionRow.hidden = Number(cart.promotion_discount || 0) <= 0;
    };

    const updateCouponState = (coupon) => {
        const code = root.querySelector('[data-cart-coupon-code]');
        const applied = root.querySelector('[data-cart-coupon-applied]');
        const label = root.querySelector('[data-cart-coupon-label]');
        const applyForm = root.querySelector('[data-cart-coupon-apply]');

        if (code) {
            code.textContent = coupon?.code || '';
            code.hidden = !coupon;
        }
        if (label) label.textContent = coupon?.label || '';
        if (applied) applied.hidden = !coupon;
        if (applyForm) {
            applyForm.hidden = Boolean(coupon);
            const input = applyForm.querySelector('input[name="coupon_code"]');
            if (coupon && input) input.value = '';
        }
    };

    // All quantity and coupon writes share one ordered queue, not independent
    // requests that can overwrite the latest summary or race checkout.
    const queue = [], drafts = new Map();
    const checkout = root.querySelector('[data-cart-checkout]');
    const reload = root.querySelector('[data-cart-reload]');
    const checkoutUrl = checkout?.getAttribute('href');
    let running = false, uncertain = false;
    const pendingMessage = @json(__('Cart updates are pending. Please wait for the confirmed totals.'));
    const unknownMessage = @json(__('The cart state could not be confirmed. Reload before continuing. Do not repeat the last action until you review the cart.'));
    const skippedMessage = @json(__('Some pending edits were not sent. Review the cart and repeat only the missing actions.'));
    const blocked = () => uncertain || running || queue.length > 0 || drafts.size > 0;
    const sync = () => {
        if (checkout) {
            checkout.setAttribute('aria-disabled', String(blocked()));
            if (blocked()) checkout.removeAttribute('href');
            else if (checkoutUrl) checkout.setAttribute('href', checkoutUrl);
        }
        if (reload) reload.hidden = !uncertain;
    };
    // Coupon actions are blocked from enqueue through completion, including
    // time spent waiting for a preceding quantity mutation.
    const couponButtonState = new WeakMap();
    const setCouponPending = (form, pending) => {
        const button = form.querySelector('button[type="submit"]');
        if (pending) {
            form.dataset.cartCouponPending = '1';
            form.setAttribute('aria-busy', 'true');
            form.classList.add('lc-loading');
            if (button && !couponButtonState.has(button)) {
                couponButtonState.set(button, {disabled: button.disabled, ariaDisabled: button.getAttribute('aria-disabled'), children: [...button.childNodes]});
                button.disabled = true;
                button.setAttribute('aria-disabled', 'true');
                const spinner = document.createElement('span');
                spinner.className = 'lc-loading-spinner';
                spinner.setAttribute('aria-hidden', 'true');
                button.replaceChildren(spinner, document.createTextNode(button.dataset.loadingText || button.textContent));
            }
        } else {
            delete form.dataset.cartCouponPending;
            form.removeAttribute('aria-busy');
            form.classList.remove('lc-loading');
            const previous = button && couponButtonState.get(button);
            if (previous) {
                button.replaceChildren(...previous.children);
                button.disabled = previous.disabled;
                if (previous.ariaDisabled === null) button.removeAttribute('aria-disabled');
                else button.setAttribute('aria-disabled', previous.ariaDisabled);
                couponButtonState.delete(button);
            }
        }
    };
    const resetPending = () => {
        const skipped = queue.length > 0 || drafts.size > 0;
        for (const job of queue) if (!job.input) setCouponPending(job.form, false);
        queue.length = 0;
        for (const draft of drafts.values()) clearTimeout(draft.timer);
        drafts.clear();
        root.querySelectorAll('.cart-qty-auto-form input[name="quantity"]').forEach(input => {
            input.value = input.dataset.lastQuantity || input.value;
        });
        return skipped;
    };
    const pendingValue = input => {
        if (drafts.has(input)) return drafts.get(input).value;
        for (let i=queue.length-1; i>=0; i--) {
            if (queue[i].input === input) return queue[i].value;
        }
        return null;
    };
    const drain = async () => {
        if (running || uncertain || !queue.length) return;
        running = true; sync();
        try {
            while (queue.length) {
                const job = queue.shift();
                if (job.input && job.value === job.input.dataset.lastQuantity) continue;
                const form = job.form;
                form.setAttribute('aria-busy', 'true');
                showStatus(@json(__('Updating...')));
                try {
                    const body = job.body || new FormData(form);
                    if (job.input) body.set('quantity',job.value);
                    const response = await fetch(form.action,{
                        method:'POST', credentials:'same-origin', cache:'no-store', redirect:'error',
                        headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest',
                            ...(job.input ? {'X-Cart-Live': '1'} : {'X-Cart-Coupon-Live': '1'})}, body,
                    });
                    const payload = await response.json();
                    if (response.status === 422) {
                        const skipped = resetPending();
                        const message = Object.values(payload.errors || {}).flat()[0] || payload.message || @json(__('Unable to update the cart right now.'));
                        showStatus(message + (skipped ? ' '+skippedMessage : ''),true);
                        break;
                    }
                    if (!response.ok || !payload.cart || !Number.isFinite(Number(payload.cart.total)) ||
                        !Number.isFinite(Number(payload.cart.items_count))) throw new Error('Unconfirmed cart');
                    if (job.input) {
                        if (!payload.item || String(payload.item.id) !== form.closest('[data-cart-item]').dataset.cartItem ||
                            !Number.isInteger(Number(payload.item.quantity))) throw new Error('Invalid cart item');
                        job.input.dataset.lastQuantity = String(payload.item.quantity);
                        job.input.value = pendingValue(job.input) ?? job.input.dataset.lastQuantity;
                        const line = form.closest('[data-cart-item]').querySelector('[data-cart-line-total]');
                        if (line) line.textContent = money(payload.item.line_total);
                    }
                    if (Object.hasOwn(payload,'coupon')) updateCouponState(payload.coupon);
                    updateSummary(payload.cart);
                    showStatus(payload.message || @json(__('Cart updated successfully.')));
                } finally {
                    if (job.input) form.removeAttribute('aria-busy');
                    else setCouponPending(form, false);
                }
            }
        } catch (error) {
            resetPending(); uncertain = true;
            showStatus(unknownMessage,true);
        } finally {
            running=false; sync();
            if (queue.length && !uncertain) drain();
        }
    };
    const flush = (input, start = true) => {
        const draft = drafts.get(input);
        if (!draft) return;
        clearTimeout(draft.timer); drafts.delete(input);
        const raw = draft.value.trim();
        if (!/^\d+$/.test(raw) || !Number.isSafeInteger(Number(raw)) || Number(raw)<1) {
            input.value = pendingValue(input) ?? input.dataset.lastQuantity;
            showStatus(@json(__('Enter a valid whole quantity.')),true);
        } else {
            queue.push({input,form:input.form,value:String(Number(raw))});
        }
        sync(); if (start) drain();
    };
    const stage = (input, immediate = false) => {
        if (uncertain) { showStatus(unknownMessage,true); return; }
        const previous=drafts.get(input);
        if (previous) clearTimeout(previous.timer);
        drafts.set(input,{value:input.value,timer:null});
        if (immediate) flush(input);
        else {
            drafts.get(input).timer=setTimeout(()=>flush(input),250);
            sync();
        }
    };
    root.querySelectorAll('.cart-qty-auto-form').forEach(form=>{
        const input=form.querySelector('input[name="quantity"]');
        if (!input) return;
        input.dataset.lastQuantity=input.value;
        input.addEventListener('input',()=>stage(input));
        input.addEventListener('change',()=>stage(input,true));
    });
    root.addEventListener('click',event=>{
        const step=event.target.closest('[data-cart-step]');
        if (step) {
            event.preventDefault();
            if (uncertain) { showStatus(unknownMessage,true); return; }
            const input=step.form.elements.quantity;
            const value=Number(input.value || input.dataset.lastQuantity)+Number(step.dataset.cartStep);
            if (value<1 || !Number.isSafeInteger(value)) return;
            input.value=String(value); stage(input); return;
        }
        if (event.target.closest('[data-cart-checkout]') && blocked()) {
            event.preventDefault(); event.stopImmediatePropagation();
            showStatus(uncertain ? unknownMessage : pendingMessage,true);
        }
    },true);
    root.addEventListener('submit',event=>{
        const form=event.target;
        if (form.matches('.cart-qty-auto-form,[data-cart-coupon-apply],[data-cart-coupon-remove]')) {
            event.preventDefault(); event.stopImmediatePropagation();
            if (uncertain) { showStatus(unknownMessage,true); return; }
            if (form.matches('.cart-qty-auto-form')) {
                stage(form.elements.quantity,true); return;
            }
            if (queue.some(job=>job.form===form) || form.getAttribute('aria-busy')==='true') return;
            for (const input of [...drafts.keys()]) flush(input,false);
            const body = new FormData(form);
            setCouponPending(form, true);
            queue.push({form,body}); sync(); drain();
        } else if (blocked()) {
            event.preventDefault(); event.stopImmediatePropagation();
            showStatus(uncertain ? unknownMessage : pendingMessage,true);
        }
    },true);
    window.addEventListener('beforeunload',event=>{
        if (!uncertain && blocked()) { event.preventDefault(); event.returnValue=''; }
    });
    sync();
});
</script>
@endpush
