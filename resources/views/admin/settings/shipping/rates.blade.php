@extends('layouts.admin')

@section('title', __('Shipping rates') . ' | ' . __('Admin'))

@section('content')
<div class="admin-page-shell">
    <x-admin.page-header :kicker="__('Commerce setup')" :title="__('Shipping rates')" :description="__('Set one server-authoritative rate per shipping method and zone. Free-shipping thresholds are optional and require an explicit calculation basis.')">
    </x-admin.page-header>

    @include('admin.settings.shipping._nav', ['shippingSection' => 'rates'])
    @if($errors->any())
        <div class="alert alert-danger" role="alert">@foreach($errors->all() as $message)<div>{{ $message }}</div>@endforeach</div>
    @endif

    <div class="alert alert-info border-0 rounded-4">
        {{ __('Store pickup does not need a rate and is always quoted as zero shipping. Standard and Express shipping require an active zone rate before checkout can use them.') }}
    </div>

    <section class="admin-card mb-4" aria-labelledby="shippingPreviewHeading" data-shipping-preview>
        <div class="admin-card-body">
            <h4 id="shippingPreviewHeading">{{ __('Preview a shipping quote') }}</h4>
            <p class="small text-muted">{{ __('Use sample city, country and basket amounts to check the current shipping configuration. No order is created or settings changed.') }}</p>
            <form method="GET" action="{{ route('admin.settings.shipping.rates') }}" class="row g-3">
                <input type="hidden" name="quote_preview" value="1">
                <div class="col-md-4">
                    <label for="previewMethod" class="form-label">{{ __('Delivery method') }}</label>
                    <select id="previewMethod" name="preview_method" class="form-select" required>
                        @foreach($previewMethods as $method)
                            <option value="{{ $method->code }}" @selected(($previewInput['preview_method'] ?? '') === $method->code)>{{ $method->displayName() }}</option>
                        @endforeach
                    </select>
                </div>
                @foreach(['city'=>__('City'),'country'=>__('Country')] as $key=>$label)
                    <div class="col-md-4">
                        <label for="preview-{{ $key }}" class="form-label">{{ $label }}</label>
                        <input id="preview-{{ $key }}" name="preview_{{ $key }}" class="form-control" maxlength="120" value="{{ $previewInput['preview_'.$key] ?? '' }}">
                    </div>
                @endforeach
                @foreach(['subtotal'=>__('Subtotal'),'discount'=>__('Discount')] as $key=>$label)
                    <div class="col-md-4">
                        <label for="preview-{{ $key }}" class="form-label">{{ $label }}</label>
                        <input id="preview-{{ $key }}" name="preview_{{ $key }}" type="number" min="0" max="9999999999.99" step="0.01" class="form-control" value="{{ $previewInput['preview_'.$key] ?? '0.00' }}" required>
                    </div>
                @endforeach
                <div class="col-md-4 d-flex align-items-end"><button class="btn btn-primary w-100">{{ __('Calculate preview') }}</button></div>
            </form>
            @if($previewErrors)
                <div class="alert alert-warning mt-3 mb-0" role="alert">
                    @foreach($previewErrors as $message)<div>{{ $message }}</div>@endforeach
                </div>
            @elseif($previewQuote)
                <dl class="mt-3 mb-0 border rounded-3 p-3" data-shipping-preview-result>
                    <dt>{{ __('Delivery method') }}</dt><dd>{{ $previewQuote['method_name'] }}</dd>
                    <dt>{{ __('Shipping zone') }}</dt><dd>{{ $previewQuote['zone_name'] ?? '—' }}</dd>
                    <dt>{{ __('Shipping amount') }}</dt><dd dir="ltr">{{ number_format($previewQuote['amount'], 2, '.', '') }}</dd>
                    <dt>{{ __('Free shipping') }}</dt><dd>{{ $previewQuote['free_shipping_threshold'] === null ? __('Not applicable') : ($previewQuote['free_shipping_qualified'] ? __('Qualified') : __('Not qualified')) }}</dd>
                    @if($previewQuote['free_shipping_threshold'] !== null)
                        <dt>{{ __('Threshold basis') }}</dt><dd>{{ \App\Models\ShippingRate::thresholdBasisOptions()[$previewQuote['threshold_basis']] ?? '—' }} · {{ number_format($previewQuote['threshold_basis_amount'], 2, '.', '') }}</dd>
                        <dt>{{ __('Remaining amount for free shipping') }}</dt><dd dir="ltr">{{ number_format($previewQuote['free_shipping_remaining'], 2, '.', '') }}</dd>
                    @endif
                    <dt>{{ __('Estimated delivery') }}</dt><dd>{{ $previewQuote['eta_label'] ?? '—' }}</dd>
                </dl>
            @endif
        </div>
    </section>

    @forelse($zones as $zone)
        <div class="admin-card mb-4">
            <div class="admin-card-body">
                <div class="admin-table-toolbar">
                    <div>
                        <h4 class="mb-1">{{ $zone->displayName() }}</h4>
                        <div class="text-muted small">{{ $zone->country_name }} · {{ $zone->country_code }}</div>
                    </div>
                </div>

                <div class="row g-3">
                    @foreach($methods as $method)
                        @php
                            $rate = $rates->get($zone->id . ':' . $method->id);
                            $rateErrors = $errors->getBag('shipping_rate_'.$zone->id.'_'.$method->id);
                            $rateDraft = $rateErrors->any();
                            $rateValue = static function ($key, $saved) use ($rateDraft) {
                                $value = $rateDraft ? old($key, $saved) : $saved;
                                return is_scalar($value) || $value === null ? $value : $saved;
                            };
                        @endphp
                        <div class="col-xl-6">
                            <form method="POST" action="{{ route('admin.settings.shipping.rates.upsert') }}" class="border rounded-4 p-3 h-100" data-submit-loading>
                                @csrf
                                @if($rateDraft)
                                    <div class="alert alert-danger" role="alert">@foreach($rateErrors->all() as $message)<div>{{ $message }}</div>@endforeach</div>
                                @endif
                                <input type="hidden" name="shipping_zone_id" value="{{ $zone->id }}">
                                <input type="hidden" name="shipping_method_id" value="{{ $method->id }}">
                                <div class="d-flex justify-content-between gap-3 mb-3">
                                    <div><div class="fw-bold">{{ $method->displayName() }}</div><div class="text-muted small">{{ $method->code }}</div></div>
                                    <div>
                                        <input type="hidden" name="is_active" value="0">
                                        <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="shippingRateActive-{{ $zone->id }}-{{ $method->id }}" name="is_active" value="1" @checked($rateDraft ? in_array(old('is_active', 0), ['1', 1, true], true) : ($rate?->is_active ?? true))><label class="visually-hidden" for="shippingRateActive-{{ $zone->id }}-{{ $method->id }}">{{ __('Active') }}</label></div>
                                    </div>
                                </div>
                                <div class="row g-2">
                                    <div class="col-md-4">
                                        <label class="form-label small fw-semibold" for="shippingRateAmount-{{ $zone->id }}-{{ $method->id }}">{{ __('Rate amount') }}</label>
                                        <input id="shippingRateAmount-{{ $zone->id }}-{{ $method->id }}" type="number" name="amount" aria-required="true" min="0" step="0.01" class="form-control" value="{{ $rateValue('amount', $rate?->amount ?? '') }}" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-semibold" for="shippingRateThreshold-{{ $zone->id }}-{{ $method->id }}">{{ __('Free threshold') }}</label>
                                        <input id="shippingRateThreshold-{{ $zone->id }}-{{ $method->id }}" type="number" name="free_shipping_threshold" min="0.01" step="0.01" class="form-control" value="{{ $rateValue('free_shipping_threshold', $rate?->free_shipping_threshold ?? '') }}">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label small fw-semibold" for="shippingRateBasis-{{ $zone->id }}-{{ $method->id }}">{{ __('Threshold basis') }}</label>
                                        <select id="shippingRateBasis-{{ $zone->id }}-{{ $method->id }}" name="threshold_basis" class="form-select">
                                            <option value="">{{ __('Not applicable') }}</option>
                                            @foreach(\App\Models\ShippingRate::thresholdBasisOptions() as $value => $label)
                                                <option value="{{ $value }}" @selected($rateValue('threshold_basis', $rate?->threshold_basis) === $value)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                </div>
                                <button class="btn btn-primary w-100 mt-3">{{ $rate ? __('Update rate') : __('Create rate') }}</button>
                            </form>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @empty
        <div class="admin-card"><div class="admin-card-body text-center text-muted py-5">{{ __('Create an active shipping zone before configuring rates.') }}</div></div>
    @endforelse
</div>
@endsection
