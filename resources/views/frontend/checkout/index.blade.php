@extends('layouts.app')

@section('title', __('Checkout') . ' | ' . ($storeSettings['store_name'] ?? 'Storefront'))

@section('content')
<section class="py-5 lc-page-shell checkout-page-shell">
    <div class="container">
        <div class="lc-checkout-shell">
            <div class="lc-checkout-toolbar checkout-hero-toolbar">
                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3">
                    <div>
                        <div class="text-uppercase small text-muted fw-bold">{{ __('Checkout') }}</div>
                        <h1 class="lc-section-title mb-2">{{ __('Place your order') }}</h1>
                        <p class="text-muted mb-0">{{ $storeSettings['checkout_support_note'] ?? __('Complete your order using accurate customer, shipping, and payment details.') }}</p>
                    </div>
                    <span class="lc-badge"><i class="bi bi-shield-lock"></i>{{ __('Protected checkout flow') }}</span>
                </div>

                <div class="lc-progress-strip">
                    <div class="lc-progress-step is-complete">
                        <span class="lc-progress-step__dot">1</span>
                        <div>
                            <div class="lc-progress-step__title">{{ __('Cart review') }}</div>
                            <div class="lc-progress-step__copy">{{ __('Products and totals are ready.') }}</div>
                        </div>
                    </div>
                    <div class="lc-progress-step is-active lc-state-pulse">
                        <span class="lc-progress-step__dot">2</span>
                        <div>
                            <div class="lc-progress-step__title">{{ __('Checkout details') }}</div>
                            <div class="lc-progress-step__copy">{{ __('Address, payment, and final confirmation.') }}</div>
                        </div>
                    </div>
                    <div class="lc-progress-step">
                        <span class="lc-progress-step__dot">3</span>
                        <div>
                            <div class="lc-progress-step__title">{{ __('Order placed') }}</div>
                            <div class="lc-progress-step__copy">{{ __('Success page and next steps.') }}</div>
                        </div>
                    </div>
                </div>

                <div class="checkout-trust-row mt-4">
                    <span><i class="bi bi-lock"></i>{{ __('Secure checkout') }}</span>
                    <span><i class="bi bi-truck"></i>{{ __('Delivery details first') }}</span>
                    <span><i class="bi bi-credit-card"></i>{{ __('Trusted payment methods') }}</span>
                    <span><i class="bi bi-headset"></i>{{ __('Support-ready order flow') }}</span>
                </div>
            </div>

            @include('frontend.partials.behavioral-offers', ['cards' => $behavioralOffers['cards'] ?? collect()])

            @if ($errors->has('cart') || $errors->has('quote_reference'))
                <div class="alert alert-danger mb-0" role="alert">{{ $errors->first('quote_reference') ?: $errors->first('cart') }}</div>
            @endif

            <form id="checkoutForm" method="POST" action="{{ route('checkout.store') }}" data-submit-loading data-shipping-quote-form data-shipping-quote-url="{{ route('checkout.shipping-quote') }}">
                @csrf
                <input type="hidden" name="quote_reference" value="">
                @if(!empty($shippingGoal))
                    <div class="lc-card p-3 p-lg-4 mb-4 checkout-aov-progress">
                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                            <strong>{{ $shippingGoal['qualified'] ? __('Shipping goal reached') : __('One more push before you place the order') }}</strong>
                            <span class="lc-badge"><i class="bi bi-truck"></i>{{ __('Goal') }}: EGP {{ number_format($shippingGoal['goal'], 2) }}</span>
                        </div>
                        <div class="text-muted small mb-3">{{ $shippingGoal['qualified'] ? __('This order already qualifies for the shipping goal.') : __('Add :amount more to reach the shipping goal.', ['amount' => 'EGP ' . number_format($shippingGoal['remaining'], 2)]) }}</div>
                        <div class="checkout-aov-progress__bar"><span style="width: {{ $shippingGoal['progress'] }}%"></span></div>
                    </div>
                @endif

                <div class="row g-4 align-items-start">
                    <div class="col-lg-8">
                        <div class="lc-card p-4 mb-4 checkout-step-card">
                            <div class="checkout-section-head mb-3">
                                <div>
                                    <div class="checkout-step-index">01</div>
                                    <h4 class="fw-bold mb-1">{{ __('Customer details') }}</h4>
                                    <div class="text-muted small">{{ __('We use this information for order confirmation and delivery communication.') }}</div>
                                </div>
                                <span class="lc-badge"><i class="bi bi-person-check"></i>{{ __('Required details') }}</span>
                            </div>

                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="visually-hidden" for="checkoutCustomerName">{{ __('Full name') }}</label>
                                    <input id="checkoutCustomerName" name="customer_name" maxlength="255" autocomplete="name" aria-required="true" value="{{ old('customer_name', $selectedShippingAddress?->recipient_name ?? auth()->user()->name) }}" class="form-control lc-form-control @error('customer_name') is-invalid @enderror" placeholder="{{ __('Full name') }}" required>
                                    @error('customer_name') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-6">
                                    <label class="visually-hidden" for="checkoutCustomerEmail">{{ __('Email address') }}</label>
                                    <input id="checkoutCustomerEmail" type="email" name="customer_email" maxlength="255" autocomplete="email" aria-required="true" value="{{ old('customer_email', auth()->user()->email) }}" class="form-control lc-form-control @error('customer_email') is-invalid @enderror" placeholder="{{ __('Email address') }}" required>
                                    @error('customer_email') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-6">
                                    <label class="visually-hidden" for="checkoutCustomerPhone">{{ __('Phone number') }}</label>
                                    <input id="checkoutCustomerPhone" name="customer_phone" maxlength="50" autocomplete="tel" aria-required="true" value="{{ old('customer_phone', $selectedShippingAddress?->phone) }}" class="form-control lc-form-control @error('customer_phone') is-invalid @enderror" placeholder="{{ __('Phone number') }}" required>
                                    @error('customer_phone') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-6">
                                    <label class="visually-hidden" for="checkoutDeliveryMethod">{{ __('Delivery method') }}</label>
                                    <select id="checkoutDeliveryMethod" name="delivery_method" aria-required="true" class="form-select lc-form-select @error('delivery_method') is-invalid @enderror" required data-shipping-method>
                                        @forelse($deliveryOptions as $value => $label)
                                            <option value="{{ $value }}" @selected(old('delivery_method', array_key_first($deliveryOptions)) === $value)>{{ $label }}</option>
                                        @empty
                                            <option value="">{{ __('No delivery methods are currently available') }}</option>
                                        @endforelse
                                    </select>
                                    @error('delivery_method') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                    <div id="checkoutShippingQuoteStatus" class="small text-muted mt-2" data-shipping-quote-status role="status" aria-live="polite">{{ __('Shipping is calculated from the selected method and destination.') }}</div>
                                </div>
                            </div>
                        </div>

                        <div class="lc-card p-4 mb-4 checkout-step-card">
                            <div class="checkout-section-head mb-3">
                                <div>
                                    <div class="checkout-step-index">02</div>
                                    <h4 class="fw-bold mb-1">{{ __('Payment method') }}</h4>
                                    <div class="text-muted small">{{ __('Choose the payment method that works best for you.') }}</div>
                                </div>
                                <span class="lc-badge"><i class="bi bi-shield-check"></i>{{ __('Secure checkout') }}</span>
                            </div>

                            <div class="payment-icons-row mb-3" aria-label="{{ __('Available payment methods') }}">
                                @foreach($paymentOptions as $option)
                                    <span><i class="bi bi-wallet2"></i>{{ $option['label'] }}</span>
                                @endforeach
                                <span><i class="bi bi-shield-check"></i>{{ __('Protected checkout') }}</span>
                            </div>

                            @if($paymentOptions === [])
                                <div class="alert alert-warning mb-0" role="alert">
                                    {{ __('No payment methods are currently available. Please contact support or try again later.') }}
                                </div>
                            @else
                            <div class="row g-3" role="radiogroup" aria-label="{{ __('Payment method') }}" aria-required="true">
                                @foreach($paymentOptions as $value => $option)
                                    @php
                                        $note = match($value) {
                                            \App\Models\Order::PAYMENT_METHOD_COD => $storeSettings['checkout_cod_note'] ?? $option['description'],
                                            \App\Models\Order::PAYMENT_METHOD_BANK_TRANSFER => $storeSettings['checkout_bank_transfer_note'] ?? $option['description'],
                                            default => $storeSettings['checkout_online_note'] ?? $option['description'],
                                        };
                                    @endphp
                                    <div class="col-md-6">
                                        <label class="lc-payment-option" data-payment-card>
                                            <input class="form-check-input" type="radio" name="payment_method" value="{{ $value }}" required @checked(old('payment_method', array_key_first($paymentOptions)) === $value)>
                                            <div class="lc-payment-option__card">
                                                <div class="lc-payment-option__header">
                                                    <div class="fw-bold">{{ $option['label'] }}</div>
                                                    <span class="lc-payment-option__badge">{{ __('Available') }}</span>
                                                </div>
                                                <div class="text-muted small">{{ $note }}</div>
                                            </div>
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                            @endif
                            @error('payment_method') <div class="invalid-feedback d-block mt-2">{{ $message }}</div> @enderror
                        </div>

                        <div class="lc-card p-4 mb-4 checkout-step-card">
                            <div class="checkout-section-head mb-3">
                                <div>
                                    <div class="checkout-step-index">03</div>
                                    <h4 class="fw-bold mb-1">{{ __('Shipping address') }}</h4>
                                    <div class="text-muted small">{{ __('Make sure the shipping destination is complete and easy for the courier to confirm.') }}</div>
                                </div>
                                <span class="lc-badge"><i class="bi bi-geo-alt"></i>{{ __('Shipping details') }}</span>
                            </div>
                            @if($savedAddresses->isNotEmpty())
                                <div class="mb-4">
                                    <div class="fw-bold mb-2">{{ __('Choose a saved address') }}</div>
                                    <p class="text-muted small mb-2">{{ __('Choose before completing the rest of the form. You can still edit the filled fields for this order.') }}</p>
                                    <div class="d-flex flex-wrap gap-2">
                                        @foreach($savedAddresses as $savedAddress)
                                            <button
                                                type="button"
                                                class="btn btn-sm {{ $selectedShippingAddress?->id === $savedAddress->id ? 'lc-btn-primary' : 'lc-btn-soft' }}"
                                                data-checkout-saved-address
                                                data-recipient-name="{{ $savedAddress->recipient_name }}"
                                                data-phone="{{ $savedAddress->phone }}"
                                                data-address-line-1="{{ $savedAddress->address_line_1 }}"
                                                data-address-line-2="{{ $savedAddress->address_line_2 }}"
                                                data-city="{{ $savedAddress->city }}"
                                                data-state="{{ $savedAddress->state }}"
                                                data-postal-code="{{ $savedAddress->postal_code }}"
                                                data-country="{{ $savedAddress->country }}"
                                                aria-pressed="{{ $selectedShippingAddress?->id === $savedAddress->id ? 'true' : 'false' }}"
                                            >
                                                {{ $savedAddress->label }} · {{ $savedAddress->city }}
                                            </button>
                                        @endforeach
                                        <button
                                            type="button"
                                            class="btn btn-sm {{ $selectedShippingAddress ? 'lc-btn-soft' : 'lc-btn-primary' }}"
                                            data-checkout-new-address
                                            aria-pressed="{{ $selectedShippingAddress ? 'false' : 'true' }}"
                                        >{{ __('Enter a new address') }}</button>
                                    </div>
                                    <a href="{{ route('account.addresses.index') }}" class="small d-inline-block mt-2">{{ __('Manage saved addresses') }}</a>
                                </div>
                            @endif
                            <div class="row g-3">
                                <div class="col-12">
                                    <label class="visually-hidden" for="checkoutShippingAddress1">{{ __('Address line 1') }}</label>
                                    <input id="checkoutShippingAddress1" name="shipping_address_line_1" maxlength="255" autocomplete="shipping address-line1" aria-required="true" value="{{ old('shipping_address_line_1', $selectedShippingAddress?->address_line_1) }}" class="form-control lc-form-control @error('shipping_address_line_1') is-invalid @enderror" placeholder="{{ __('Address line 1') }}" required>
                                    @error('shipping_address_line_1') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-12">
                                    <label class="visually-hidden" for="checkoutShippingAddress2">{{ __('Address line 2 (optional)') }}</label>
                                    <input id="checkoutShippingAddress2" name="shipping_address_line_2" maxlength="255" autocomplete="shipping address-line2" value="{{ old('shipping_address_line_2', $selectedShippingAddress?->address_line_2) }}" class="form-control lc-form-control @error('shipping_address_line_2') is-invalid @enderror" placeholder="{{ __('Address line 2 (optional)') }}">
                                    @error('shipping_address_line_2') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-4">
                                    <label class="visually-hidden" for="checkoutShippingCity">{{ __('City') }}</label>
                                    <input id="checkoutShippingCity" name="shipping_city" maxlength="255" autocomplete="shipping address-level2" aria-required="true" data-shipping-city value="{{ old('shipping_city', $selectedShippingAddress?->city) }}" class="form-control lc-form-control @error('shipping_city') is-invalid @enderror" placeholder="{{ __('City') }}" required>
                                    @error('shipping_city') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-4">
                                    <label class="visually-hidden" for="checkoutShippingState">{{ __('State / Area') }}</label>
                                    <input id="checkoutShippingState" name="shipping_state" maxlength="255" autocomplete="shipping address-level1" value="{{ old('shipping_state', $selectedShippingAddress?->state) }}" class="form-control lc-form-control @error('shipping_state') is-invalid @enderror" placeholder="{{ __('State / Area') }}">
                                    @error('shipping_state') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-4">
                                    <label class="visually-hidden" for="checkoutShippingPostal">{{ __('Postal code') }}</label>
                                    <input id="checkoutShippingPostal" name="shipping_postal_code" maxlength="50" autocomplete="shipping postal-code" value="{{ old('shipping_postal_code', $selectedShippingAddress?->postal_code) }}" class="form-control lc-form-control @error('shipping_postal_code') is-invalid @enderror" placeholder="{{ __('Postal code') }}">
                                    @error('shipping_postal_code') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                                <div class="col-md-6">
                                    <label class="visually-hidden" for="checkoutShippingCountry">{{ __('Country') }}</label>
                                    <input id="checkoutShippingCountry" name="shipping_country" maxlength="120" autocomplete="shipping country-name" aria-required="true" data-shipping-country value="{{ old('shipping_country', $selectedShippingAddress?->country ?? 'Egypt') }}" class="form-control lc-form-control @error('shipping_country') is-invalid @enderror" placeholder="{{ __('Country') }}" required>
                                    @error('shipping_country') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                </div>
                            </div>
                        </div>

                        <div class="lc-card p-4 checkout-step-card">
                            @php($billingSame = old('billing_same_as_shipping', $defaultBillingAddress && $defaultBillingAddress->id !== $selectedShippingAddress?->id ? '0' : '1') === '1')
                            <div class="checkout-section-head mb-3">
                                <div>
                                    <div class="checkout-step-index">04</div>
                                    <h4 class="fw-bold mb-1">{{ __('Billing & notes') }}</h4>
                                    <div class="text-muted small">{{ __('Keep billing aligned with shipping unless the order requires a separate invoice destination.') }}</div>
                                </div>
                            </div>

                            <div class="checkout-toggle-card mb-3">
                                <div class="checkout-toggle-card__copy">
                                    <label class="fw-bold mb-1" for="billingSame">{{ __('Billing address is the same as shipping') }}</label>
                                    <div class="text-muted small">{{ __('Turn this off only when the invoice needs a different billing address.') }}</div>
                                </div>
                                <div class="form-check form-switch m-0">
                                    <input type="hidden" name="billing_same_as_shipping" value="0">
                                    <input class="form-check-input" type="checkbox" role="switch" id="billingSame" name="billing_same_as_shipping" value="1" data-billing-same @checked($billingSame)>
                                </div>
                            </div>

                            <div id="billingFields" class="{{ $billingSame ? 'd-none' : '' }}">
                                <h4 class="fw-bold mb-3">{{ __('Billing address') }}</h4>
                                <div class="row g-3">
                                    <div class="col-12">
                                        <label class="visually-hidden" for="checkoutBillingAddress1">{{ __('Address line 1') }}</label>
                                        <input id="checkoutBillingAddress1" name="billing_address_line_1" maxlength="255" autocomplete="billing address-line1" value="{{ old('billing_address_line_1', $defaultBillingAddress?->address_line_1) }}" class="form-control lc-form-control @error('billing_address_line_1') is-invalid @enderror" placeholder="{{ __('Address line 1') }}">
                                        @error('billing_address_line_1') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="col-12">
                                        <label class="visually-hidden" for="checkoutBillingAddress2">{{ __('Address line 2') }}</label>
                                        <input id="checkoutBillingAddress2" name="billing_address_line_2" maxlength="255" autocomplete="billing address-line2" value="{{ old('billing_address_line_2', $defaultBillingAddress?->address_line_2) }}" class="form-control lc-form-control @error('billing_address_line_2') is-invalid @enderror" placeholder="{{ __('Address line 2') }}">
                                        @error('billing_address_line_2') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="col-md-4">
                                        <label class="visually-hidden" for="checkoutBillingCity">{{ __('City') }}</label>
                                        <input id="checkoutBillingCity" name="billing_city" maxlength="255" autocomplete="billing address-level2" value="{{ old('billing_city', $defaultBillingAddress?->city) }}" class="form-control lc-form-control @error('billing_city') is-invalid @enderror" placeholder="{{ __('City') }}">
                                        @error('billing_city') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="col-md-4">
                                        <label class="visually-hidden" for="checkoutBillingState">{{ __('State / Area') }}</label>
                                        <input id="checkoutBillingState" name="billing_state" maxlength="255" autocomplete="billing address-level1" value="{{ old('billing_state', $defaultBillingAddress?->state) }}" class="form-control lc-form-control @error('billing_state') is-invalid @enderror" placeholder="{{ __('State / Area') }}">
                                        @error('billing_state') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="col-md-4">
                                        <label class="visually-hidden" for="checkoutBillingPostal">{{ __('Postal code') }}</label>
                                        <input id="checkoutBillingPostal" name="billing_postal_code" maxlength="50" autocomplete="billing postal-code" value="{{ old('billing_postal_code', $defaultBillingAddress?->postal_code) }}" class="form-control lc-form-control @error('billing_postal_code') is-invalid @enderror" placeholder="{{ __('Postal code') }}">
                                        @error('billing_postal_code') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                    </div>
                                    <div class="col-md-6">
                                        <label class="visually-hidden" for="checkoutBillingCountry">{{ __('Country') }}</label>
                                        <input id="checkoutBillingCountry" name="billing_country" maxlength="120" autocomplete="billing country-name" value="{{ old('billing_country', $defaultBillingAddress?->country ?? 'Egypt') }}" class="form-control lc-form-control @error('billing_country') is-invalid @enderror" placeholder="{{ __('Country') }}">
                                        @error('billing_country') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="mt-3">
                                <label class="visually-hidden" for="checkoutNotes">{{ __('Order notes (optional)') }}</label>
                                <textarea id="checkoutNotes" name="notes" rows="4" maxlength="1000" class="form-control lc-form-control @error('notes') is-invalid @enderror" placeholder="{{ __('Order notes (optional)') }}">{{ old('notes') }}</textarea>
                                @error('notes') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-4">
                        <div class="lc-card p-4 lc-summary-card-sticky checkout-summary-card">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-4">
                                <div>
                                    <h4 class="fw-bold mb-1">{{ __('Order summary') }}</h4>
                                    <div class="text-muted small">{{ __('Final preview before you place the order.') }}</div>
                                </div>
                                <span class="lc-badge"><i class="bi bi-bag-heart"></i>{{ __('Review') }}</span>
                            </div>

                            <div class="checkout-summary-products d-grid gap-3 mb-3">
                                @foreach($cart['items'] as $item)
                                    @php($productSlug = $item->meta['product_slug'] ?? optional($item->product)->slug)
                                    <div class="checkout-summary-product">
                                        <div class="checkout-summary-product__media">
                                            <img src="{{ $item->image_url ?: asset('images/storefront-placeholder.svg') }}" alt="{{ $item->product_name }}">
                                        </div>
                                        <div class="checkout-summary-product__body">
                                            @if($productSlug)
                                                <a href="{{ route('frontend.products.show', ['product' => $productSlug] + ($item->product_variant_id ? ['variant_id' => $item->product_variant_id] : [])) }}" class="checkout-summary-product__title">{{ $item->product_name }}</a>
                                            @else
                                                <div class="checkout-summary-product__title">{{ $item->product_name }}</div>
                                            @endif
                                            <div class="text-muted small">{{ __('Qty') }}: {{ $item->quantity }}{{ $item->variant_name ? ' • ' . $item->variant_name : '' }}</div>
                                            <div class="checkout-summary-product__price" data-quote-line="{{ $item->id }}" data-quote-product="{{ $item->product_id }}" data-quote-variant="{{ $item->product_variant_id }}" data-quote-quantity="{{ $item->quantity }}">EGP {{ number_format($item->line_total, 2) }}</div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <div class="lc-summary-row"><span class="text-muted">{{ __('Subtotal') }}</span><strong data-quote-subtotal>EGP {{ number_format($cart['subtotal'], 2) }}</strong></div>
                            <div class="lc-summary-row {{ $cart['coupon_discount'] > 0 ? '' : 'd-none' }}" data-quote-coupon-row><span class="text-muted">{{ __('Coupon') }} <span data-quote-coupon-label>{{ $cart['coupon_code'] }}</span></span><strong class="text-success" data-quote-coupon>- EGP {{ number_format($cart['coupon_discount'], 2) }}</strong></div>
                            <div class="lc-summary-row {{ $cart['promotion_discount'] > 0 ? '' : 'd-none' }}" data-quote-promotion-row><span class="text-muted">{{ __('Promotion') }} <span data-quote-promotion-label>{{ $cart['promotion_label'] }}</span></span><strong class="text-success" data-quote-promotion>- EGP {{ number_format($cart['promotion_discount'], 2) }}</strong></div>
                            <div class="lc-summary-row"><span class="text-muted">{{ __('Shipping') }}</span><strong data-shipping-amount>—</strong></div>
                            <div class="small text-muted mb-2" data-shipping-meta>{{ __('Enter a supported city and choose a delivery method to calculate shipping.') }}</div>
                            <div class="lc-summary-row"><span class="text-muted">{{ __('Tax') }}</span><strong data-quote-tax>EGP {{ number_format($cart['tax'], 2) }}</strong></div>
                            <div class="lc-summary-divider"></div>
                            <div class="lc-summary-row fs-5"><span class="fw-bold">{{ __('Total') }}</span><span class="fw-bold" data-shipping-total aria-live="polite">—</span></div>

                            <div class="checkout-quote-feedback mb-3" data-quote-feedback>
                                <p class="small text-muted mb-2" data-quote-review-status role="status" aria-live="polite">{{ __('Shipping quote is required before placing the order.') }}</p>
                                <button type="button" class="btn lc-btn-soft btn-sm" data-quote-retry>{{ __('Retry') }}</button>
                            </div>
                            <button type="submit" class="btn lc-btn-primary w-100" data-loading-text="{{ __('Placing order...') }}" data-shipping-submit disabled>{{ __('Place order') }}</button>
                            <div class="checkout-legal-note mt-3">{{ __('By placing the order, you confirm the entered information and continue under the store terms, shipping, and refund policies.') }}</div>

                            @if(($upsellProducts ?? collect())->isNotEmpty())
                                <div class="checkout-upsell-stack mb-3">
                                    <div class="small text-uppercase fw-bold text-muted mb-2">{{ __('You may also like') }}</div>
                                    @foreach($upsellProducts as $upsellProduct)
                                        <div class="checkout-upsell-item">
                                            <div class="d-flex align-items-center gap-3">
                                                <img src="{{ $upsellProduct->main_image_url ?: asset('images/storefront-placeholder.svg') }}" alt="{{ $upsellProduct->name }}">
                                                <div>
                                                    <div class="fw-bold">{{ $upsellProduct->name }}</div>
                                                    <div class="small text-muted">{{ __('Quick add-on before placing the order') }}</div>
                                                </div>
                                            </div>
                                            <div class="text-end">
                                                <div class="fw-bold">EGP {{ number_format((float) ($upsellProduct->current_price ?? 0), 2) }}</div>
                                                <a href="{{ route('frontend.products.show', $upsellProduct->slug) }}" class="small fw-semibold">{{ __('View') }}</a>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif

                            @if(($offerSignals ?? collect())->isNotEmpty())
                                <div class="checkout-personalized-offers mb-3">
                                    <div class="small text-uppercase fw-bold text-muted mb-2">{{ __('Available offers') }}</div>
                                    @foreach($offerSignals as $signal)
                                        <article class="checkout-personalized-offer-card">
                                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                                <span class="checkout-personalized-offer-card__chip">{{ $signal['chip'] }}</span>
                                                <strong class="small">{{ $signal['emphasis'] }}</strong>
                                            </div>
                                            <div class="fw-bold mb-1">{{ $signal['headline'] }}</div>
                                            <div class="small text-muted">{{ $signal['copy'] }}</div>
                                        </article>
                                    @endforeach
                                </div>
                            @endif

                            <div class="checkout-confirmation-stack my-3">
                                <div class="lc-note-card p-3">
                                    <div class="fw-bold mb-1">{{ __('Need confidence before placing the order?') }}</div>
                                    <div class="small text-muted">{{ $storeSettings['checkout_secure_notice'] ?? __('Review your summary, choose the right payment method, and place the order when everything looks correct.') }}</div>
                                </div>
                                <div class="checkout-assurance-list">
                                    <div><i class="bi bi-lock"></i>{{ __('Order details reviewed before submission') }}</div>
                                    <div><i class="bi bi-credit-card"></i>{{ __('Payment method shown clearly') }}</div>
                                    <div><i class="bi bi-geo-alt"></i>{{ __('Delivery address confirmed before order') }}</div>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>

    @include('frontend.sections.ai-recommendation-strip', [
        'products' => $aiRecommendedProducts ?? collect(),
        'subtitle' => __('Recommended'),
        'title' => __('Useful products before payment'),
        'description' => __('A small selection of useful products before you place the order.'),
        'insight' => $aiRecommendationInsight ?? null,
        'badge' => __('Recommended'),
    ])

    @include('frontend.sections.personalized-product-strip', [
        'products' => $personalizedProducts ?? collect(),
        'subtitle' => __('Recommended for you'),
        'title' => __('You may also like'),
        'description' => __('Optional products you can add before placing the order.'),
        'badge' => __('Suggested'),
    ])

    @include('frontend.sections.personalized-product-strip', [
        'products' => $recentlyViewedProducts ?? collect(),
        'subtitle' => __('Recently viewed'),
        'title' => __('Last look before placing the order'),
        'description' => __('Products you viewed recently for quick access before placing the order.'),
        'badge' => __('Recently viewed'),
    ])
</section>
@endsection

@push('styles')
<style>
.checkout-hero-toolbar{overflow:hidden}
.checkout-toggle-card{display:flex;align-items:center;justify-content:space-between;gap:1rem;padding:1rem 1.05rem;border-radius:1rem;background:color-mix(in srgb,var(--lc-soft) 48%,var(--lc-surface));border:1px solid color-mix(in srgb,var(--lc-border) 84%,#fff)}.checkout-toggle-card__copy{min-width:0}.checkout-toggle-card .form-check{padding:0;min-height:0;flex:0 0 auto}.checkout-toggle-card .form-check-input{float:none;margin:0;width:3rem;height:1.55rem}
.checkout-trust-row,.payment-icons-row{display:flex;flex-wrap:wrap;gap:.75rem}.checkout-trust-row span,.payment-icons-row span{display:inline-flex;align-items:center;gap:.45rem;padding:.7rem .9rem;border-radius:999px;background:rgba(255,255,255,.8);border:1px solid color-mix(in srgb,var(--lc-border) 80%, white);font-weight:700;color:var(--lc-primary-dark)}
.checkout-step-card{position:relative;overflow:hidden}.checkout-step-card::before{content:"";position:absolute;inset-inline-start:0;top:0;bottom:0;width:4px;background:linear-gradient(180deg,var(--lc-primary),var(--lc-secondary));opacity:.85}.checkout-section-head{display:flex;justify-content:space-between;align-items:flex-start;gap:1rem;flex-wrap:wrap}.checkout-step-index{font-size:.78rem;font-weight:800;letter-spacing:.12em;color:var(--lc-primary-dark);margin-bottom:.5rem}
.checkout-summary-card{background:linear-gradient(180deg,#ffffff 0%, color-mix(in srgb,var(--lc-soft) 70%, white) 100%)}
.checkout-summary-product{display:grid;grid-template-columns:72px 1fr;gap:.9rem;padding:.9rem;border-radius:1rem;background:rgba(255,255,255,.84);border:1px solid color-mix(in srgb,var(--lc-border) 80%, white)}.checkout-summary-product__media img{width:72px;height:72px;object-fit:cover;border-radius:.95rem}.checkout-summary-product__title{font-weight:800;color:var(--lc-text);display:block;margin-bottom:.2rem}.checkout-summary-product__price{font-weight:800;margin-top:.35rem}
.checkout-assurance-list{display:grid;gap:.7rem}.checkout-assurance-list div{display:flex;align-items:center;gap:.6rem;padding:.8rem .9rem;border-radius:1rem;background:rgba(255,255,255,.82);border:1px solid color-mix(in srgb,var(--lc-border) 80%, white);font-weight:700;color:var(--lc-text)}.checkout-assurance-list i{color:var(--lc-primary-dark)}
.checkout-legal-note{font-size:.88rem;color:var(--lc-muted);text-align:center}.checkout-personalized-offers{display:grid;gap:.75rem}.checkout-personalized-offer-card{padding:.9rem;border-radius:1rem;background:rgba(255,255,255,.84);border:1px solid color-mix(in srgb,var(--lc-border) 80%, white)}.checkout-personalized-offer-card__chip{display:inline-flex;align-items:center;padding:.34rem .6rem;border-radius:999px;background:#eff6ff;border:1px solid #bfdbfe;color:#1d4ed8;font-size:.75rem;font-weight:800}.checkout-aov-progress__bar{height:10px;border-radius:999px;background:color-mix(in srgb,var(--lc-border) 70%, white);overflow:hidden}.checkout-aov-progress__bar span{display:block;height:100%;border-radius:inherit;background:linear-gradient(90deg,var(--lc-primary),var(--lc-secondary))}.checkout-aov-progress{background:linear-gradient(180deg,#fff 0%,color-mix(in srgb,var(--lc-soft) 72%, white) 100%)}.checkout-upsell-stack{display:grid;gap:.75rem}.checkout-upsell-item{display:flex;align-items:center;justify-content:space-between;gap:1rem;padding:.9rem;border-radius:1rem;background:rgba(255,255,255,.82);border:1px solid color-mix(in srgb,var(--lc-border) 80%, white)}.checkout-upsell-item img{width:64px;height:64px;object-fit:cover;border-radius:.9rem}
 .checkout-summary-product{grid-template-columns:72px minmax(0,1fr);overflow-wrap:anywhere}
.checkout-quote-feedback button,[data-shipping-submit]{min-height:44px}
.checkout-summary-card .lc-summary-row{gap:.75rem;flex-wrap:wrap}
@media (max-width: 767.98px){
    .checkout-summary-product{grid-template-columns:56px minmax(0,1fr);padding:.7rem}
    .checkout-summary-product__media img{width:56px;height:56px}
    .checkout-page-shell .checkout-step-card,.checkout-page-shell .checkout-summary-card{padding:1rem!important}
    .checkout-page-shell .lc-progress-step__copy{display:none}
    .checkout-page-shell .checkout-trust-row{gap:.4rem}
    .checkout-page-shell .checkout-trust-row span{font-size:.76rem;padding:.35rem .55rem}
    .checkout-page-shell .checkout-section-head{gap:.5rem}
    .checkout-page-shell .checkout-step-card .form-control,.checkout-page-shell .checkout-step-card .form-select{min-width:0;max-width:100%}
}
</style>
@endpush

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.querySelector('[data-shipping-quote-form]');
    if (!form) return;

    const method = form.querySelector('[data-shipping-method]');
    const city = form.querySelector('[data-shipping-city]');
    const country = form.querySelector('[data-shipping-country]');
    const status = form.querySelector('[data-shipping-quote-status]');
    const amount = form.querySelector('[data-shipping-amount]');
    const meta = form.querySelector('[data-shipping-meta]');
    const total = form.querySelector('[data-shipping-total]');
    const submit = form.querySelector('[data-shipping-submit]');
    const quoteReference = form.querySelector('input[name="quote_reference"]');
    const reviewStatus = form.querySelector('[data-quote-review-status]');
    const retry = form.querySelector('[data-quote-retry]');
    const quoteLines = Array.from(form.querySelectorAll('[data-quote-line]'));
    const paymentMethodsAvailable = form.querySelector('input[name="payment_method"]') !== null;
    const token = form.querySelector('input[name="_token"]')?.value;
    const billingSame = form.querySelector('[data-billing-same]');
    const billingFields = form.querySelector('#billingFields');
    const billingRequiredFields = [
        form.querySelector('#checkoutBillingAddress1'),
        form.querySelector('#checkoutBillingCity'),
        form.querySelector('#checkoutBillingCountry'),
    ].filter(Boolean);
    let timer = null;
    let controller = null;
    let checkoutSubmitting = false;
    let quoteGeneration = 0;

    const money = (value, currency) => currency + ' ' + Number(value || 0).toFixed(2);

    const invalidate = (message) => {
        quoteGeneration++;
        controller?.abort();
        quoteReference.value = '';
        submit.disabled = true;
        submit.setAttribute('aria-disabled', 'true');
        amount.textContent = '—';
        total.textContent = '—';
        status.textContent = message || @json(__('Shipping quote is required before placing the order.'));
        reviewStatus.textContent = status.textContent;
        retry.disabled = false;
        meta.textContent = '';
    };

    const requestQuote = async () => {
        invalidate(@json(__('Calculating shipping...')));
        const generation = quoteGeneration;
        const methodValue = method?.value || '';
        const cityValue = city?.value.trim() || '';
        const countryValue = country?.value.trim() || '';

        if (!methodValue) {
            invalidate(@json(__('No delivery method is selected.')));
            return;
        }

        if (methodValue !== 'store_pickup' && (!cityValue || !countryValue)) {
            invalidate(@json(__('Enter a city and country to calculate shipping.')));
            return;
        }

        controller?.abort();
        controller = new AbortController();
        submit.disabled = true;
        status.textContent = @json(__('Calculating shipping...'));
        reviewStatus.textContent = status.textContent;
        retry.disabled = true;

        try {
            const response = await fetch(form.dataset.shippingQuoteUrl, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': token,
                },
                body: JSON.stringify({
                    delivery_method: methodValue,
                    shipping_city: cityValue,
                    shipping_country: countryValue,
                }),
                signal: controller.signal,
            });

            const payload = await response.json();

            if (generation !== quoteGeneration) return;
            if (!response.ok) {
                const errors = payload.errors || {};
                const message = errors.shipping_city?.[0]
                    || errors.delivery_method?.[0]
                    || errors.cart?.[0]
                    || payload.message
                    || @json(__('Shipping could not be calculated.'));
                invalidate(message);
                return;
            }

            const breakdown = payload.breakdown;
            if (!payload.quote_reference || !breakdown || !Array.isArray(breakdown.lines)
                || breakdown.lines.length !== quoteLines.length
                || quoteLines.some(node => !breakdown.lines.some(line =>
                    String(line.id) === node.dataset.quoteLine && String(line.product_id) === node.dataset.quoteProduct
                    && String(line.variant_id ?? '') === node.dataset.quoteVariant && String(line.quantity) === node.dataset.quoteQuantity))) {
                invalidate(@json(__('Your cart has changed. Reload checkout to review it.')));
                return;
            }

            const currency = breakdown.currency;
            quoteLines.forEach(node => {
                const line = breakdown.lines.find(item => String(item.id) === node.dataset.quoteLine);
                node.textContent = money(line.line_cents / 100, currency);
            });
            form.querySelector('[data-quote-subtotal]').textContent = money(breakdown.subtotal_cents / 100, currency);
            form.querySelector('[data-quote-tax]').textContent = money(breakdown.tax_cents / 100, currency);
            for (const kind of ['coupon', 'promotion']) {
                const cents = breakdown[kind + '_cents'];
                form.querySelector('[data-quote-' + kind + '-row]').classList.toggle('d-none', cents <= 0);
                form.querySelector('[data-quote-' + kind + ']').textContent = '- ' + money(cents / 100, currency);
                form.querySelector('[data-quote-' + kind + '-label]').textContent =
                    (kind === 'coupon' ? breakdown.coupon_code : breakdown.promotion_label) || '';
            }
            amount.textContent = money(breakdown.shipping_cents / 100, currency);
            total.textContent = money(breakdown.total_cents / 100, currency);
            quoteReference.value = payload.quote_reference;

            const details = [];
            if (payload.zone_name) details.push(payload.zone_name);
            if (payload.eta_label) details.push(payload.eta_label);
            if (payload.pickup) details.push(@json(__('Free store pickup')));
            if (payload.free_shipping_qualified) {
                details.push(@json(__('Free shipping applied')));
            } else if (payload.free_shipping_remaining !== null && payload.free_shipping_remaining !== undefined) {
                details.push(@json(__('Add :amount more for free shipping.')).replace(':amount', money(payload.free_shipping_remaining, payload.currency || 'EGP')));
            }

            meta.textContent = details.join(' · ');
            status.textContent = @json(__('Review the current total before placing your order.'));
            reviewStatus.textContent = status.textContent;
            retry.disabled = false;
            if (!checkoutSubmitting && paymentMethodsAvailable) {
                submit.disabled = false;
                submit.setAttribute('aria-disabled', 'false');
            }
        } catch (error) {
            if (error.name === 'AbortError' || generation !== quoteGeneration) return;
            invalidate(@json(__('Shipping could not be calculated. Try again.')));
        }
    };

    const scheduleQuote = () => {
        invalidate(@json(__('Calculating shipping...')));
        clearTimeout(timer);
        timer = setTimeout(requestQuote, 350);
    };

    const syncBillingRequired = () => {
        const sameAsShipping = billingSame?.checked ?? true;
        billingFields?.classList.toggle('d-none', sameAsShipping);

        billingRequiredFields.forEach((field) => {
            field.required = !sameAsShipping;
            field.setAttribute('aria-required', sameAsShipping ? 'false' : 'true');
        });
    };

    const addressButtons = Array.from(form.querySelectorAll('[data-checkout-saved-address]'));
    const newAddressButton = form.querySelector('[data-checkout-new-address]');
    const addressFields = {
        line1: form.querySelector('#checkoutShippingAddress1'),
        line2: form.querySelector('#checkoutShippingAddress2'),
        city: form.querySelector('#checkoutShippingCity'),
        state: form.querySelector('#checkoutShippingState'),
        postal: form.querySelector('#checkoutShippingPostal'),
        country: form.querySelector('#checkoutShippingCountry'),
        customerName: form.querySelector('#checkoutCustomerName'),
        customerPhone: form.querySelector('#checkoutCustomerPhone'),
    };

    const setAddressButtonState = (activeButton = null) => {
        [...addressButtons, newAddressButton].filter(Boolean).forEach((button) => {
            const active = button === activeButton;
            button.classList.toggle('lc-btn-primary', active);
            button.classList.toggle('lc-btn-soft', !active);
            button.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
    };

    addressButtons.forEach((button) => {
        button.addEventListener('click', () => {
            if (addressFields.customerName && button.dataset.recipientName) {
                addressFields.customerName.value = button.dataset.recipientName;
            }
            if (addressFields.customerPhone && button.dataset.phone) {
                addressFields.customerPhone.value = button.dataset.phone;
            }

            if (addressFields.line1) addressFields.line1.value = button.dataset.addressLine1 || '';
            if (addressFields.line2) addressFields.line2.value = button.dataset.addressLine2 || '';
            if (addressFields.city) addressFields.city.value = button.dataset.city || '';
            if (addressFields.state) addressFields.state.value = button.dataset.state || '';
            if (addressFields.postal) addressFields.postal.value = button.dataset.postalCode || '';
            if (addressFields.country) addressFields.country.value = button.dataset.country || '';

            setAddressButtonState(button);
            requestQuote();
        });
    });

    newAddressButton?.addEventListener('click', () => {
        if (addressFields.line1) addressFields.line1.value = '';
        if (addressFields.line2) addressFields.line2.value = '';
        if (addressFields.city) addressFields.city.value = '';
        if (addressFields.state) addressFields.state.value = '';
        if (addressFields.postal) addressFields.postal.value = '';
        if (addressFields.country) addressFields.country.value = @json(old('shipping_country', 'Egypt'));

        setAddressButtonState(newAddressButton);
        invalidate(@json(__('Enter a city and country to calculate shipping.')));
        addressFields.line1?.focus({ preventScroll: true });
    });

    billingSame?.addEventListener('change', syncBillingRequired);
    syncBillingRequired();

    form.addEventListener('submit', function (event) {
        if (!paymentMethodsAvailable) {
            event.preventDefault();
            return;
        }
        if (!quoteReference.value) {
            event.preventDefault();
            return;
        }

        if (checkoutSubmitting) {
            event.preventDefault();
            return;
        }

        checkoutSubmitting = true;
        retry.disabled = true;
        clearTimeout(timer);
        controller?.abort();
        submit.disabled = true;
        submit.setAttribute('aria-disabled', 'true');
    });

    retry.addEventListener('click', () => {
        if (checkoutSubmitting) return;
        clearTimeout(timer);
        requestQuote();
    });
    method?.addEventListener('change', requestQuote);
    city?.addEventListener('input', scheduleQuote);
    country?.addEventListener('input', scheduleQuote);

    requestQuote();
});
</script>
@endpush
