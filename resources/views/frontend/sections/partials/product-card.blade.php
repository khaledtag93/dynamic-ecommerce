@php
    use Illuminate\Support\Str;

    $productUrl = route('frontend.products.show', $product->slug);
    $imageUrl = $product->main_image_url ?: asset('images/storefront-placeholder.svg');
    $requiresOption = (bool) $product->has_variants;
    $displayVariant = $product->preferredStorefrontVariant();
    $hasDisplayPrice = !$requiresOption || $displayVariant !== null;
    $basePrice = (float) ($displayVariant ? $displayVariant->price : $product->base_price);
    $currentPrice = (float) ($displayVariant?->current_price ?? $product->current_price);
    $hasDiscount = $hasDisplayPrice && $currentPrice > 0 && $basePrice > $currentPrice;
    $discountPercent = $hasDiscount ? max(1, (int) round((($basePrice - $currentPrice) / $basePrice) * 100)) : 0;
    $categoryName = $product->category->name ?? '';
    $categoryNameText = trim((string) $categoryName);
    $isDemoCategory = $categoryNameText === '' || Str::contains(Str::lower($categoryNameText), ['demo', 'growth', 'validation']);
    $displayCategoryName = $isDemoCategory ? null : $categoryNameText;
    $stockQty = (int) ($product->quantity_value ?? 0);
    $isLowStock = $product->in_stock && $stockQty > 0 && $stockQty <= max(5, (int) ($product->low_stock_threshold ?? 3));
    $showQuickView = $showQuickView ?? false;
@endphp

<article class="commerce-product-card-v4 h-100">
    <a href="{{ $productUrl }}" class="commerce-product-card-v4__media" aria-label="{{ $product->name }}">
        <img src="{{ $imageUrl }}" alt="{{ $product->name }}" loading="lazy">

        @if($hasDiscount)
            <span class="commerce-product-card-v4__chip commerce-product-card-v4__chip--sale">{{ __('Save :percent%', ['percent' => $discountPercent]) }}</span>
        @endif
    </a>

    <div class="commerce-product-card-v4__body">
        @if($displayCategoryName)
            <span class="commerce-product-card-v4__category">{{ $displayCategoryName }}</span>
        @endif
        <div class="commerce-product-card-v4__meta">
            <span>{{ $product->in_stock ? __('In stock') : __('Unavailable') }}</span>
            @if($isLowStock)
                <em>{{ __('Only :count left', ['count' => $stockQty]) }}</em>
            @endif
        </div>

        <h3 class="commerce-product-card-v4__title">
            <a href="{{ $productUrl }}">{{ $product->name }}</a>
        </h3>

        <div class="commerce-product-card-v4__price">
            @if($hasDisplayPrice)
                <strong><bdi dir="ltr">EGP {{ number_format($currentPrice, 2) }}</bdi></strong>
                @if($requiresOption && $displayVariant)<small class="text-muted">{{ $displayVariant->variant_name }}</small>@endif
            @else
                <strong>{{ __('View details') }}</strong>
            @endif
            @if($hasDiscount)
                <span>EGP {{ number_format($basePrice, 2) }}</span>
            @endif
        </div>

        <div class="commerce-product-card-v4__actions">
            @if($requiresOption)
                <a class="commerce-product-card-v4__cart" data-choose-product-option href="{{ $productUrl }}"><span>{{ __('Choose variant') }}</span><i class="bi bi-arrow-up-right"></i></a>
            @else
            <form action="{{ route('cart.store', $product) }}" method="POST" data-submit-loading data-live-cart-add>
                @csrf
                <button class="commerce-product-card-v4__cart" type="submit" data-loading-text="{{ __('Adding...') }}" {{ $product->in_stock ? '' : 'disabled' }}>
                    <span>{{ $product->in_stock ? __('Add to cart') : __('Unavailable') }}</span>
                    <i class="bi bi-bag-plus"></i>
                </button>
            </form>
            @endif

            @if($showQuickView)
                <button type="button" class="commerce-product-card-v4__view lc-quick-view-trigger" data-bs-toggle="modal" data-bs-target="#quickViewModal" data-product-name="{{ e($product->name) }}" data-product-url="{{ $productUrl }}" data-image-url="{{ $imageUrl }}" data-description="{{ e($product->description ?: __('Clear details, price, and availability.')) }}" data-category="{{ e($displayCategoryName) }}" data-price="{{ $hasDisplayPrice ? 'EGP '.number_format($currentPrice, 2) : __('View details') }}" data-requires-option="{{ $requiresOption ? '1' : '0' }}" data-base-price="{{ $hasDiscount ? 'EGP ' . number_format($basePrice, 2) : '' }}" data-discount="{{ $hasDiscount ? __('Save :percent%', ['percent' => $discountPercent]) : '' }}" data-stock="{{ $product->in_stock ? ($isLowStock ? __('Only :count left', ['count' => $stockQty]) : __('Ready to ship')) : __('Currently unavailable') }}" data-add-to-cart="{{ route('cart.store', $product) }}" data-product-in-stock="{{ $product->in_stock ? '1' : '0' }}" aria-label="{{ __('Quick view') }}: {{ $product->name }}">
                    <i class="bi bi-search"></i>
                </button>
            @else
                <a href="{{ $productUrl }}" class="commerce-product-card-v4__view" aria-label="{{ __('View details') }}">
                    <i class="bi bi-arrow-up-right"></i>
                </a>
            @endif
        </div>
    </div>
</article>

@once
    @push('styles')
    <style>
    .commerce-product-card-v4{min-width:0;position:relative;display:flex;flex-direction:column;border-radius:var(--lc-card-radius);background:var(--lc-surface);border:1px solid var(--lc-border);overflow:hidden}
    .commerce-product-card-v4:hover{border-color:var(--lc-primary)}
    .commerce-product-card-v4__media{position:relative;display:block;margin:.4rem;border-radius:var(--lc-control-radius);overflow:hidden;background:color-mix(in srgb,var(--lc-soft) 35%,var(--lc-surface))}
    .commerce-product-card-v4__media img{width:100%;aspect-ratio:1/1;object-fit:contain;padding:.55rem;display:block}
    .commerce-product-card-v4__chip{position:absolute;inset-block-start:.4rem;inset-inline-start:.4rem;max-width:calc(100% - .8rem);padding:.35rem .5rem;border-radius:var(--lc-badge-radius);background:var(--lc-primary-dark);color:var(--lc-btn-text);font-size:.7rem;font-weight:700;overflow-wrap:anywhere}
    .commerce-product-card-v4__body{display:flex;flex-direction:column;gap:.35rem;padding:.35rem .75rem .75rem;flex:1;min-width:0}
    .commerce-product-card-v4__category{font-size:.73rem;color:var(--lc-muted);overflow-wrap:anywhere}
    .commerce-product-card-v4__meta{display:flex;flex-wrap:wrap;gap:.2rem .45rem;color:var(--lc-muted);font-size:.72rem;line-height:1.4}
    .commerce-product-card-v4__meta em{font-style:normal;color:var(--lc-primary-dark)}
    .commerce-product-card-v4__title{margin:0;font-size:.95rem;font-weight:750;line-height:1.4;min-height:2.66em;overflow-wrap:anywhere}
    .commerce-product-card-v4__title a{color:var(--lc-text);display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
    .commerce-product-card-v4__price{display:flex;flex-wrap:wrap;align-items:baseline;gap:.2rem .45rem;overflow-wrap:anywhere}
    .commerce-product-card-v4__price strong{font-size:1.05rem;font-weight:800;color:var(--lc-text)}
    .commerce-product-card-v4__price span{text-decoration:line-through;color:var(--lc-muted);font-size:.78rem}
    .commerce-product-card-v4__actions{display:grid;grid-template-columns:minmax(0,1fr) 44px;gap:.35rem;margin-top:auto}
    .commerce-product-card-v4__actions form{min-width:0}
    .commerce-product-card-v4__cart,.commerce-product-card-v4__view{min-height:44px;border-radius:var(--lc-control-radius);display:flex;align-items:center;justify-content:center;font-size:.8rem;font-weight:700;text-align:center}
    .commerce-product-card-v4__cart{width:100%;gap:.35rem;padding:.4rem;border:0;background:var(--lc-primary-dark);color:var(--lc-btn-text);line-height:1.25;white-space:normal;overflow-wrap:anywhere}
    .commerce-product-card-v4__cart:disabled{opacity:.55;cursor:not-allowed}
    .commerce-product-card-v4__cart i{flex:none}
    .commerce-product-card-v4__view{border:1px solid var(--lc-border);background:var(--lc-surface);color:var(--lc-primary-dark)}
    .commerce-product-card-v4 :is(a,button):focus-visible{outline:2px solid var(--lc-primary);outline-offset:-3px}
    [dir="rtl"] .commerce-product-card-v4__view i{transform:scaleX(-1)}
    @media(max-width:575.98px){
       .commerce-product-card-v4__body{padding:.3rem .55rem .55rem}
       .commerce-product-card-v4__title{font-size:.86rem}
       .commerce-product-card-v4__price strong{font-size:.95rem}
       .commerce-product-card-v4__actions{grid-template-columns:1fr}
       .commerce-product-card-v4__cart{min-height:44px}
       .commerce-product-card-v4__view{min-height:44px}
    }
    </style>
    @endpush
@endonce
