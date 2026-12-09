@extends('layouts.admin')

@section('title', __('Payment Settings') . ' | ' . __('Admin'))

@section('content')
<x-admin.page-header :kicker="__('Settings')" :title="__('Payment Settings')" :description="__('Enable methods safely and prepare gateway configuration without breaking checkout flow.')" />

<div class="admin-page-shell settings-page">
<div class="admin-card">
    <div class="admin-card-body">
        <form class="admin-form-shell" method="POST" action="{{ route('admin.settings.payments.update') }}" data-admin-section-tabs="payment-settings" data-admin-section-history="true" data-admin-error-fields="{{ json_encode($errors->keys()) }}">
            @csrf
            @method('PUT')
            @if($errors->any())
                <div class="alert alert-danger" role="alert">
                    @foreach($errors->all() as $message)<div>{{ $message }}</div>@endforeach
                </div>
            @endif

            <x-admin.section-tabs id="payment-settings" :sections="[
                'methods' => __('Payment methods'),
                'gateway' => __('Gateway & stock'),
                'paymob' => __('Paymob setup'),
                'bank' => __('Bank transfer'),
            ]" />

            <div id="payment-settings-panel-methods" role="tabpanel" aria-labelledby="payment-settings-tab-methods" data-admin-section-panel="methods">
            <div class="row g-4 mb-4 admin-settings-section">
                <div class="col-12">
                    <div class="rounded-4 border p-4 bg-light-subtle">
                        <div class="d-flex justify-content-between gap-3 flex-wrap align-items-start mb-3">
                            <div>
                                <h4 class="mb-1">{{ __('Production readiness') }}</h4>
                                <p class="text-muted mb-0">{{ __('Use the exact HTTPS callback URL below inside Paymob dashboard and keep the website legal pages/contact page publicly accessible before requesting review.') }}</p>
                            </div>
                            <span class="badge text-bg-success">{{ __('Paymob review prep') }}</span>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" for="paymobProcessedCallback">{{ __('Transaction Processed Callback URL') }}</label>
                                <input id="paymobProcessedCallback" type="text" class="form-control" value="{{ route('payments.paymob.callback') }}" readonly>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" for="paymobResponseCallback">{{ __('Transaction Response Callback URL') }}</label>
                                <input id="paymobResponseCallback" type="text" class="form-control" value="{{ route('payments.paymob.callback') }}" readonly>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="row g-4 mb-4 admin-settings-section">
                <div class="col-md-4">
                    <label class="form-check admin-switch-card h-100 d-block p-3 rounded-4 border">
                        <input type="hidden" name="payment_cod_enabled" value="0">
                        <input type="checkbox" class="form-check-input me-2" name="payment_cod_enabled" value="1" @checked(in_array(old('payment_cod_enabled', $storeSettings['payment_cod_enabled'] ?? '1'), ['1', 1, true], true))>
                        <span class="fw-bold">{{ __('Cash on Delivery') }}</span>
                        <div class="text-muted small mt-2">{{ __('Keep COD available for manual doorstep collection.') }}</div>
                    </label>
                </div>
                <div class="col-md-4">
                    <label class="form-check admin-switch-card h-100 d-block p-3 rounded-4 border">
                        <input type="hidden" name="payment_bank_transfer_enabled" value="0">
                        <input type="checkbox" class="form-check-input me-2" name="payment_bank_transfer_enabled" value="1" @checked(in_array(old('payment_bank_transfer_enabled', $storeSettings['payment_bank_transfer_enabled'] ?? '1'), ['1', 1, true], true))>
                        <span class="fw-bold">{{ __('Bank Transfer') }}</span>
                        <div class="text-muted small mt-2">{{ __('Allow manual transfer flow with localized instructions.') }}</div>
                    </label>
                </div>
                <div class="col-md-4">
                    <label class="form-check admin-switch-card h-100 d-block p-3 rounded-4 border">
                        <input type="hidden" name="payment_online_enabled" value="0">
                        <input type="checkbox" class="form-check-input me-2" name="payment_online_enabled" value="1" @checked(in_array(old('payment_online_enabled', $storeSettings['payment_online_enabled'] ?? '1'), ['1', 1, true], true))>
                        <span class="fw-bold">{{ __('Online Payment') }}</span>
                        <div class="text-muted small mt-2">{{ __('Use the configured hosted gateway for secure online payment.') }}</div>
                    </label>
                </div>
            </div>

            </div>

            <div id="payment-settings-panel-gateway" role="tabpanel" aria-labelledby="payment-settings-tab-gateway" data-admin-section-panel="gateway">
            <div class="row g-4 mb-4 admin-settings-section">
                <div class="col-md-4">
                    <label class="form-label fw-semibold" for="paymentGatewayProvider">{{ __('Gateway provider') }}</label>
                    <input id="paymentGatewayProvider" type="text" class="form-control" name="payment_gateway_provider" value="{{ old('payment_gateway_provider', $storeSettings['payment_gateway_provider'] ?? 'paymob') }}">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold" for="paymentGatewayMode">{{ __('Gateway mode') }}</label>
                    <select id="paymentGatewayMode" name="payment_gateway_mode" class="form-select">
                        <option value="sandbox" @selected(old('payment_gateway_mode', $storeSettings['payment_gateway_mode'] ?? 'sandbox') === 'sandbox')>{{ __('Sandbox') }}</option>
                        <option value="live" @selected(old('payment_gateway_mode', $storeSettings['payment_gateway_mode'] ?? 'sandbox') === 'live')>{{ __('Live') }}</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold" for="paymentStockReservationMinutes">{{ __('Online stock reservation') }}</label>
                    <div class="input-group">
                        <input id="paymentStockReservationMinutes" type="number" min="5" max="1440" name="payment_stock_reservation_minutes" aria-required="true" class="form-control" value="{{ old('payment_stock_reservation_minutes', $storeSettings['payment_stock_reservation_minutes'] ?? 30) }}" required>
                        <span class="input-group-text">{{ __('minutes') }}</span>
                    </div>
                    <div class="text-muted small mt-2">{{ __('Unpaid online orders hold stock for this period. Failed, cancelled, or expired reservations release stock safely.') }}</div>
                </div>
                <div class="col-12">
                    <div class="rounded-4 border p-3 bg-light-subtle">
                        <div class="fw-semibold mb-2">{{ __('Server-managed credential status') }}</div>
                        <div class="d-flex gap-2 flex-wrap">
                            <span class="badge {{ filled(config('services.paymob.api_key')) ? 'text-bg-success' : 'text-bg-secondary' }}">{{ __('Legacy API key') }}: {{ filled(config('services.paymob.api_key')) ? __('Configured') : __('Missing') }}</span>
                            <span class="badge {{ filled(config('services.paymob.hmac_secret')) ? 'text-bg-success' : 'text-bg-secondary' }}">{{ __('HMAC secret') }}: {{ filled(config('services.paymob.hmac_secret')) ? __('Configured') : __('Missing') }}</span>
                            <span class="badge {{ filled(config('services.paymob.secret_key')) ? 'text-bg-success' : 'text-bg-secondary' }}">{{ __('Unified secret key') }}: {{ filled(config('services.paymob.secret_key')) ? __('Configured') : __('Missing') }}</span>
                            <span class="badge {{ filled(config('services.paymob.public_key')) ? 'text-bg-success' : 'text-bg-secondary' }}">{{ __('Unified public key') }}: {{ filled(config('services.paymob.public_key')) ? __('Configured') : __('Missing') }}</span>
                        </div>
                        <div class="text-muted small mt-2">{{ __('Provider secrets are managed only in the server environment and are never displayed or stored from this admin page.') }}</div>
                    </div>
                </div>
            </div>


            </div>

            <div id="payment-settings-panel-paymob" role="tabpanel" aria-labelledby="payment-settings-tab-paymob" data-admin-section-panel="paymob">
            <div class="row g-4 mb-4 admin-settings-section">
                <div class="col-12">
                    <div class="rounded-4 border p-4 bg-light-subtle">
                        <div class="d-flex justify-content-between gap-3 flex-wrap align-items-start mb-3">
                            <div>
                                <h4 class="mb-1">{{ __('Paymob configuration') }}</h4>
                                <p class="text-muted mb-0">{{ __('Recommended for Egypt. Fill these fields to activate real online checkout without changing the storefront flow.') }}</p>
                            </div>
                            <span class="badge text-bg-warning">{{ __('Keep live keys private') }}</span>
                        </div>
                        <div class="row g-3">
                            <div class="col-12">
                                <div class="alert alert-info mb-0">{{ __('Paymob API/HMAC/Secret credentials are server-managed. Only non-secret integration identifiers are editable here.') }}</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" for="paymobIntegrationId">{{ __('Paymob integration ID') }}</label>
                                <input id="paymobIntegrationId" type="text" class="form-control" name="paymob_integration_id" value="{{ old('paymob_integration_id', $storeSettings['paymob_integration_id'] ?? '') }}">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label fw-semibold" for="paymobIframeId">{{ __('Paymob iframe ID') }}</label>
                                <input id="paymobIframeId" type="text" class="form-control" name="paymob_iframe_id" value="{{ old('paymob_iframe_id', $storeSettings['paymob_iframe_id'] ?? '') }}">
                            </div>

                        </div>
                    </div>
                </div>
            </div>

            </div>

            <div id="payment-settings-panel-bank" role="tabpanel" aria-labelledby="payment-settings-tab-bank" data-admin-section-panel="bank">
            <div class="row g-4 mb-4 admin-settings-section">
                <div class="col-md-6">
                    <label class="form-label fw-semibold" for="bankTransferInstructionsEn">{{ __('Bank transfer instructions (EN)') }}</label>
                    <textarea id="bankTransferInstructionsEn" name="bank_transfer_instructions_en" rows="6" class="form-control">{{ old('bank_transfer_instructions_en', $storeSettings['bank_transfer_instructions_en'] ?? 'Transfer to your business bank account, then send the transfer reference to support.') }}</textarea>
                </div>
                <div class="col-md-6">
                    <label class="form-label fw-semibold" for="bankTransferInstructionsAr">{{ __('Bank transfer instructions (AR)') }}</label>
                    <textarea id="bankTransferInstructionsAr" name="bank_transfer_instructions_ar" rows="6" class="form-control">{{ old('bank_transfer_instructions_ar', $storeSettings['bank_transfer_instructions_ar'] ?? 'حوّل المبلغ على الحساب البنكي الخاص بالمتجر ثم احتفظ برقم التحويل للتأكيد مع الدعم.') }}</textarea>
                </div>
            </div>

            </div>

            <div class="admin-form-actions mt-4">
                <div class="admin-form-actions-copy">
                    <div class="admin-form-actions-title">{{ __('Ready to save?') }}</div>
                    <div class="admin-form-actions-subtitle">{{ __('Review enabled methods, gateway details, and Paymob configuration, then save the payment workspace when you are ready.') }}</div>
                </div>
                <div class="admin-form-actions-buttons">
                    <button type="submit" class="btn btn-primary">{{ __('Save payment settings') }}</button>
                </div>
            </div>
        </form>
    </div>
</div>
</div>
@endsection
