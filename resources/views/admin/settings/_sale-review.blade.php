<section class="merchant-card" data-merchant-sale-review aria-labelledby="sale-review-heading" id="sale-review">
    <div>
        <h2 id="sale-review-heading">{{ __('Prepare your first sale') }}</h2>
        <p class="merchant-note">{{ __('Check one catalog item against current sellable stock, shipping and checkout payment options. This is a read-only sample, not a checkout quote or proof of commercial readiness.') }}</p>
    </div>
    <div class="merchant-grid">
        <div class="border rounded-3 p-3">
            <h3 class="h6">{{ __('Review public content') }}</h3>
            <dl class="mb-2">
                @foreach(['privacy'=>__('Privacy Policy'),'terms'=>__('Terms & Conditions'),'refund'=>__('Refund Policy'),'shipping'=>__('Shipping Policy')] as $key=>$label)
                    <div class="mb-2">
                        <dt>{{ $label }}</dt>
                        <dd class="small mb-0">AR: {{ $review['policies'][$key]['ar'] ? __('Content available') : __('No policy text available') }} · EN: {{ $review['policies'][$key]['en'] ? __('Content available') : __('No policy text available') }}</dd>
                    </div>
                @endforeach
            </dl>
            <p class="merchant-note">{{ __('Saved content only, including language fallback. Availability does not establish legal approval.') }}</p>
            <a class="btn btn-light border mt-2" href="{{ route('admin.settings.content',['section'=>'privacy']) }}">{{ __('Store content') }}</a>
        </div>
        <div class="border rounded-3 p-3">
            <h3 class="h6">{{ __('Select a sample product') }}</h3>
            <p class="merchant-note">{{ __('Search by catalog name or SKU. Up to 30 matching products are shown.') }}</p>
            <form action="{{ route('admin.settings.control') }}#sale-review" method="GET" class="mb-3">
                <label for="reviewSearch" class="form-label">{{ __('Search products') }}</label>
                <div class="d-flex gap-2 flex-wrap">
                    <input id="reviewSearch" name="review_search" class="form-control flex-fill" maxlength="100" value="{{ $review['search'] }}">
                    <button class="btn btn-light border">{{ __('Search') }}</button>
                </div>
            </form>
            <form action="{{ route('admin.settings.control') }}#sale-review" method="GET" class="mb-3">
                <input type="hidden" name="review_search" value="{{ $review['search'] }}">
                <label for="reviewProduct" class="form-label">{{ __('Product') }}</label>
                <select id="reviewProduct" class="form-select" name="review_product" required>
                    <option value="">{{ __('Select product') }}</option>
                    @if($review['selected'] && !$review['products']->contains('id',$review['selected']->id))
                        <option value="{{ $review['selected']->id }}" selected>{{ $review['selected']->name }}</option>
                    @endif
                    @foreach($review['products'] as $product)
                        <option value="{{ $product->id }}" @selected($review['selected']?->id === $product->id)>{{ $product->name }} @if(!$product->status) · {{ __('Disabled') }} @endif</option>
                    @endforeach
                </select>
                <button class="btn btn-light border mt-2">{{ __('Select product') }}</button>
                <a class="btn btn-light mt-2" href="{{ route('admin.products.index') }}">{{ __('Products') }}</a>
            </form>
            @if($review['selected'])
                <form action="{{ route('admin.settings.control') }}#sale-review" method="GET" class="d-grid gap-2">
                    <input type="hidden" name="review_search" value="{{ $review['search'] }}">
                    <input type="hidden" name="review_product" value="{{ $review['selected']->id }}">
                    <input type="hidden" name="review_run" value="1">
                    @if($review['selected']->has_variants)
                        <label for="reviewVariant">{{ __('Variant') }}</label>
                        <select id="reviewVariant" name="review_variant" class="form-select" required>
                            <option value="">{{ __('Select variant') }}</option>
                            @foreach($review['selected']->activeVariants as $variant)
                                <option value="{{ $variant->id }}" @selected((string)($review['input']['review_variant']??'')===(string)$variant->id)>{{ $variant->sku ?: '#'.$variant->id }}</option>
                            @endforeach
                        </select>
                    @endif
                    <label for="reviewDelivery">{{ __('Delivery method') }}</label>
                    <select id="reviewDelivery" name="review_delivery" class="form-select" required>
                        @foreach($review['methods'] as $code=>$label)<option value="{{ $code }}" @selected(($review['input']['review_delivery']??'')===$code)>{{ $label }}</option>@endforeach
                    </select>
                    <label for="reviewCity">{{ __('City') }}</label>
                    <input id="reviewCity" name="review_city" maxlength="120" class="form-control" value="{{ $review['input']['review_city']??'' }}">
                    <label for="reviewCountry">{{ __('Country') }}</label>
                    <input id="reviewCountry" name="review_country" maxlength="120" class="form-control" value="{{ $review['input']['review_country']??'' }}">
                    <label for="reviewPayment">{{ __('Payment method') }}</label>
                    <select id="reviewPayment" name="review_payment" class="form-select" required>
                        @foreach($review['paymentOptions'] as $code=>$option)<option value="{{ $code }}" @selected(($review['input']['review_payment']??'')===$code)>{{ $option['label'] }}</option>@endforeach
                    </select>
                    @if(!$review['methods'] || !$review['paymentOptions'])
                        <p class="text-muted">{{ __('Configure at least one available delivery and payment option.') }}</p>
                    @endif
                    <button class="btn btn-primary" @disabled(!$review['methods'] || !$review['paymentOptions'])>{{ __('Review sample sale') }}</button>
                </form>
                <div class="merchant-actions mt-2">
                    <a class="btn btn-light border" href="{{ route('admin.products.edit',$review['selected']) }}">{{ __('Open product') }}</a>
                    <a class="btn btn-light border" href="{{ route('admin.settings.shipping.rates') }}">{{ __('Shipping setup') }}</a>
                    <a class="btn btn-light border" href="{{ route('admin.settings.payments',['section'=>'methods']) }}">{{ __('Payment methods') }}</a>
                </div>
            @endif
        </div>
    </div>
    @if($review['errors'])
        <div class="alert alert-warning mb-0" role="alert" data-sale-review-errors>@foreach($review['errors'] as $error)<div>{{ $error }}</div>@endforeach</div>
    @endif
    @if($review['result'])
        <div class="border rounded-3 p-3" data-sale-review-result>
            <h3 class="h6">{{ __('Sample sale checks completed') }}</h3>
            <strong>{{ $review['result']['product'] }} @if($review['result']['variant']) · {{ $review['result']['variant'] }} @endif</strong>
            <dl class="merchant-contract-grid mt-2 mb-2">
                <div><dt>{{ __('Sellable stock') }}</dt><dd>{{ $review['result']['stock'] }}</dd></div>
                <div><dt>{{ __('Unit price') }}</dt><dd dir="ltr">{{ $review['result']['price'] }}</dd></div>
                <div><dt>{{ __('Shipping amount') }}</dt><dd dir="ltr">{{ $review['result']['shipping'] }}</dd></div>
                <div><dt>{{ __('Delivery method') }}</dt><dd>{{ $review['result']['method'] }} · {{ $review['result']['zone'] ?? '—' }}</dd></div>
                <div><dt>{{ __('Payment method') }}</dt><dd>{{ $review['result']['payment'] }}</dd></div>
            </dl>
            <p class="merchant-note">{{ __('One unit before discounts and tax. No cart, order or payment was created. Provider connectivity, legal requirements and actual checkout acceptance remain separate.') }}</p>
        </div>
    @endif
</section>
