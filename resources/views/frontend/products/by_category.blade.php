@extends('layouts.app')

@section('title', ($category->name ?? __('Category')) . ' | ' . ($storeSettings['store_name'] ?? 'Storefront'))

@section('content')
@php
    $categoryImage = $category->image_url ?: asset('images/storefront-placeholder.svg');
    $filters = $filters ?? ['q' => '', 'availability' => 'all', 'offer' => 'all', 'sort' => 'latest'];
    $categoryStats = $categoryStats ?? [
        'total' => $products->total(),
        'in_stock' => $products->count(),
        'on_sale' => 0,
    ];
    $categoryLink = \App\Support\StorefrontNavigation::links($storeSettings ?? [], false)['categories'];
@endphp

<section class="storefront-category-page" data-live-list>
    <div class="container">
        <div class="lc-card category-hero-card overflow-hidden mb-4">
            <div class="row g-0 align-items-center">
                <div class="col-lg-7">
                    <div class="category-hero-copy">
                        <span class="lc-section-kicker mb-3">{{ __('Category collection') }}</span>
                        <h1 class="lc-section-title mb-3">{{ $category->name ?? __('Category Products') }}</h1>
                        <p class="text-muted mb-4">{{ $category->description ?: __('Explore available products, offers, and prices in this category.') }}</p>

                        <div class="category-hero-stats mb-4">
                            <div class="category-hero-stat">
                                <strong>{{ $categoryStats['total'] }}</strong>
                                <span>{{ __('products') }}</span>
                            </div>
                            <div class="category-hero-stat">
                                <strong>{{ $categoryStats['in_stock'] }}</strong>
                                <span>{{ __('available now') }}</span>
                            </div>
                            <div class="category-hero-stat">
                                <strong>{{ $categoryStats['on_sale'] }}</strong>
                                <span>{{ __('on offer') }}</span>
                            </div>
                        </div>

                        <div class="d-flex flex-wrap gap-3">
                            <a href="{{ $categoryLink ?? route('frontend.search') }}" class="btn lc-btn-soft">
                                <i class="bi bi-arrow-left me-2"></i>{{ $categoryLink ? __('Back to categories') : __('Browse products') }}
                            </a>
                            <a href="#category-grid" class="btn lc-btn-primary">
                                <i class="bi bi-grid me-2"></i>{{ __('Browse products') }}
                            </a>
                        </div>
                    </div>
                </div>
                <div class="col-lg-5">
                    <div class="category-hero-card__media h-100">
                        <img src="{{ $categoryImage }}" alt="{{ $category->name }}" class="img-fluid w-100 h-100 category-hero-card__image">
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4 align-items-start" id="category-grid">
            <div class="col-xl-3">
                <div class="lc-card category-filter-card sticky-xl-top" style="top: 100px;">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <div>
                            <span class="lc-section-kicker mb-2">{{ __('Filter & sort') }}</span>
                            <h2 class="h4 fw-bold mb-0">{{ __('Find the right product') }}</h2>
                        </div>
                    </div>

                    <form method="GET" action="{{ route('category.products', $category->id) }}" class="category-discovery-filter-form" data-live-filter>
                        <div>
                            <label class="form-label fw-bold" for="categoryCatalogSearch">{{ __('Search inside this category') }}</label>
                            <div class="position-relative">
                                <i class="bi bi-search category-filter-search-icon"></i>
                                <input id="categoryCatalogSearch" type="search" name="q" maxlength="100" data-live-search autocomplete="off" value="{{ $filters['q'] }}" class="form-control lc-form-control category-search-input" placeholder="{{ __('Product name or description') }}">
                            </div>
                        </div>

                        <div>
                            <label class="form-label fw-bold" for="categoryAvailability">{{ __('Availability') }}</label>
                            <select id="categoryAvailability" name="availability" class="form-select lc-form-select" data-live-filter-control>
                                <option value="all" @selected($filters['availability'] === 'all')>{{ __('All products') }}</option>
                                <option value="in_stock" @selected($filters['availability'] === 'in_stock')>{{ __('In stock only') }}</option>
                            </select>
                        </div>

                        <div>
                            <label class="form-label fw-bold" for="categoryOffer">{{ __('Offers') }}</label>
                            <select id="categoryOffer" name="offer" class="form-select lc-form-select" data-live-filter-control>
                                <option value="all" @selected($filters['offer'] === 'all')>{{ __('All offers') }}</option>
                                <option value="on_sale" @selected($filters['offer'] === 'on_sale')>{{ __('Discounted only') }}</option>
                            </select>
                        </div>

                        <div>
                            <label class="form-label fw-bold" for="categorySort">{{ __('Sort by') }}</label>
                            <select id="categorySort" name="sort" class="form-select lc-form-select" data-live-filter-control>
                                <option value="latest" @selected($filters['sort'] === 'latest')>{{ __('Newest first') }}</option>
                                <option value="price_low_high" @selected($filters['sort'] === 'price_low_high')>{{ __('Price: low to high') }}</option>
                                <option value="price_high_low" @selected($filters['sort'] === 'price_high_low')>{{ __('Price: high to low') }}</option>
                                <option value="name_az" @selected($filters['sort'] === 'name_az')>{{ __('Name: A to Z') }}</option>
                            </select>
                        </div>

                        <div class="d-grid gap-2 pt-2">
                            <button class="btn lc-btn-primary" type="submit">
                                <i class="bi bi-funnel me-2"></i>{{ __('Apply filters') }}
                            </button>
                            <a href="{{ route('category.products', $category->id) }}" class="btn lc-btn-soft" data-live-reset>
                                <i class="bi bi-arrow-counterclockwise me-2"></i>{{ __('Reset') }}
                            </a>
                        </div>
                    </form>
                    <div class="small mt-2" role="status" aria-live="polite" data-live-status
                         data-loading="{{ __('Updating results...') }}"
                         data-updated="{{ __('Results updated.') }}"
                         data-error="{{ __('Could not update results. Open the full page to retry.') }}"></div>
                    <a href="{{ route('category.products', $category->id) }}" class="small" data-live-fallback hidden>{{ __('Open full page') }}</a>
                </div>
            </div>

            <div class="col-xl-9">
                @include('frontend.products._category_results')
            </div>
        </div>
    </div>
</section>

<div class="modal fade" id="quickViewModal" tabindex="-1" aria-hidden="true" aria-labelledby="quickViewName">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content quick-view-modal-content border-0">
            <div class="modal-body p-0">
                <div class="row g-0">
                    <div class="col-md-5">
                        <div class="quick-view-media-wrap h-100">
                            <img src="{{ asset('images/storefront-placeholder.svg') }}" alt="" id="quickViewImage" class="quick-view-image w-100 h-100">
                        </div>
                    </div>
                    <div class="col-md-7">
                        <div class="p-4 p-lg-5">
                            <div class="d-flex justify-content-between align-items-start gap-3 mb-3">
                                <div>
                                    <span class="lc-badge mb-2" id="quickViewCategory">{{ __('Category') }}</span>
                                    <h3 class="h3 fw-bold mb-2" id="quickViewName">{{ __('Product') }}</h3>
                                </div>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Close') }}"></button>
                            </div>

                            <div class="d-flex align-items-center gap-3 flex-wrap mb-3">
                                <strong class="fs-3" id="quickViewPrice">EGP 0.00</strong>
                                <span class="lc-price-original" id="quickViewBasePrice"></span>
                                <span class="lc-product-discount-note" id="quickViewDiscount" style="display:none;"></span>
                            </div>

                            <div class="quick-view-stock mb-3" id="quickViewStock">{{ __('Ready to ship') }}</div>
                            <p class="text-muted mb-4" id="quickViewDescription">{{ __('Short overview') }}</p>

                            <form method="POST" action="#" id="quickViewCartForm" class="d-grid gap-2" data-live-cart-add>
                                @csrf
                                <button type="submit" class="btn lc-btn-primary" data-loading-text="{{ __('Adding...') }}">
                                    <i class="bi bi-bag-plus me-2"></i>{{ __('Add to cart') }}
                                </button>
                                <button type="submit" name="redirect_to" value="checkout" class="btn lc-btn-soft" data-loading-text="{{ __('Preparing checkout...') }}">
                                    <i class="bi bi-lightning-charge-fill me-2"></i>{{ __('Buy now') }}
                                </button>
                                <a href="#" class="btn lc-btn-soft" id="quickViewOpenProduct">
                                    <i class="bi bi-eye me-2"></i>{{ __('Open full product page') }}
                                </a>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('styles')
<style>
.category-hero-card{background:linear-gradient(135deg,color-mix(in srgb,var(--lc-surface) 98%, transparent),color-mix(in srgb,var(--lc-soft) 86%, white))}
.category-hero-card__media{min-height:100%}.category-hero-card__image{object-fit:cover;min-height:340px}
.category-hero-stats{display:flex;flex-wrap:wrap;gap:.9rem}.category-hero-stat{min-width:120px;padding:1rem;border-radius:1rem;background:var(--lc-surface);border:1px solid color-mix(in srgb,var(--lc-border) 80%, white);box-shadow:0 12px 26px color-mix(in srgb,var(--lc-primary) 8%, transparent)}.category-hero-stat strong{display:block;font-size:1.45rem;line-height:1}.category-hero-stat span{display:block;margin-top:.35rem;color:var(--lc-muted);font-weight:700;font-size:.82rem;text-transform:uppercase;letter-spacing:.05em}
.category-grid-meta,.category-results-active-filters{display:flex;align-items:center;gap:.6rem;flex-wrap:wrap}.category-grid-meta span,.category-results-active-filters span,.category-results-bar{display:inline-flex;align-items:center;gap:.45rem;padding:.6rem .9rem;border-radius:999px;background:color-mix(in srgb,var(--lc-soft) 72%, white);border:1px solid color-mix(in srgb,var(--lc-border) 80%, white);font-weight:700;color:var(--lc-primary-dark)}
.category-results-bar{justify-content:space-between;display:flex;flex-wrap:wrap}
.category-filter-card{background:linear-gradient(180deg,color-mix(in srgb,var(--lc-surface) 98%, transparent),color-mix(in srgb,var(--lc-soft) 82%, white))}
.category-filter-search-icon{position:absolute;top:50%;transform:translateY(-50%);left:1rem;color:var(--lc-muted)}
body[dir="rtl"] .category-filter-search-icon{left:auto;right:1rem}
.category-empty-state .lc-empty-icon{width:80px;height:80px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:color-mix(in srgb,var(--lc-soft) 82%, white);font-size:2rem;color:var(--lc-primary-dark);margin-bottom:1rem}
.category-pagination-wrap nav{display:flex;justify-content:center}.category-pagination-wrap .pagination{gap:.45rem;flex-wrap:wrap}.category-pagination-wrap .page-link{border:none;border-radius:.9rem;padding:.72rem .95rem;color:var(--lc-primary-dark);background:color-mix(in srgb,var(--lc-soft) 72%, white);font-weight:800;box-shadow:none}.category-pagination-wrap .page-item.active .page-link{background:linear-gradient(135deg,var(--lc-primary),var(--lc-secondary));color:#fff}
.quick-view-modal-content{border-radius:1.5rem;overflow:hidden}.quick-view-media-wrap{background:linear-gradient(180deg,color-mix(in srgb,var(--lc-soft) 78%, white),color-mix(in srgb,var(--lc-surface) 96%, transparent));min-height:100%}.quick-view-image{object-fit:contain;min-height:360px;padding:1.25rem}.quick-view-stock{display:inline-flex;align-items:center;gap:.45rem;padding:.55rem .85rem;border-radius:999px;background:color-mix(in srgb,var(--lc-primary) 10%,var(--lc-surface));border:1px solid color-mix(in srgb,var(--lc-primary) 18%,var(--lc-border));font-weight:800;color:var(--lc-primary-dark)}
@media (max-width: 1199.98px){.storefront-category-page .sticky-xl-top{position:static!important;top:auto!important}}
@media (max-width: 991.98px){.category-hero-card__image{min-height:240px}.category-results-bar{border-radius:1.2rem}}

/* Compact category discovery. The actual form, modal, results and server contracts remain unchanged. */
.storefront-category-page{padding-block:clamp(1.5rem,3vw,3rem)}
.storefront-category-page .category-hero-card{border-radius:20px;box-shadow:0 5px 20px color-mix(in srgb,var(--lc-secondary) 7%,transparent)}
.storefront-category-page .category-hero-copy{padding:clamp(1.1rem,3vw,2rem)}
.storefront-category-page .category-hero-copy .lc-section-title{font-size:clamp(1.8rem,3vw,2.8rem);line-height:1.2;overflow-wrap:anywhere}
.storefront-category-page .category-hero-card__media{min-height:0}
.storefront-category-page .category-hero-card__image{min-height:0;height:clamp(180px,22vw,270px)!important;object-fit:cover}
.storefront-category-page .category-hero-stats{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.55rem}
.storefront-category-page .category-hero-stat{min-width:0;padding:.7rem;border-radius:12px;box-shadow:none}
.storefront-category-page .category-hero-stat strong{font-size:1.3rem}
.storefront-category-page .category-hero-stat span{text-transform:none;letter-spacing:normal;line-height:1.35;font-size:.79rem;overflow-wrap:anywhere}
.storefront-category-page .category-hero-copy .btn{min-height:44px;display:inline-flex;align-items:center;justify-content:center;gap:.35rem}
.storefront-category-page .category-filter-card{padding:1.15rem;border-radius:18px;background:var(--lc-surface);box-shadow:none}
.storefront-category-page .category-discovery-filter-form{display:grid;gap:.9rem;grid-template-columns:minmax(0,1fr)}
.storefront-category-page .category-discovery-filter-form > div{min-width:0}
.storefront-category-page .category-discovery-filter-form .form-control,.storefront-category-page .category-discovery-filter-form .form-select{min-height:48px;width:100%;font-size:.95rem}
.storefront-category-page .category-discovery-filter-form .category-search-input{padding-inline-start:3rem;padding-inline-end:.85rem}
.storefront-category-page .category-filter-search-icon{left:auto;right:auto;inset-inline-start:1rem;pointer-events:none}
body[dir="rtl"] .storefront-category-page .category-filter-search-icon{left:auto;right:auto;inset-inline-start:1rem}
.storefront-category-page .category-discovery-filter-form .btn{min-height:44px}
.storefront-category-page [data-live-results] .commerce-product-card-v4{width:100%;min-width:0;box-shadow:0 5px 18px color-mix(in srgb,var(--lc-secondary) 7%,transparent)}
.storefront-category-page :is(a,button,input,select):focus-visible{outline:2px solid var(--lc-primary);outline-offset:3px}
.storefront-category-page #category-grid{scroll-margin-top:14rem}
@media(max-width:1199.98px){
    .storefront-category-page .category-discovery-filter-form{grid-template-columns:repeat(2,minmax(0,1fr));gap:.75rem}
    .storefront-category-page .category-discovery-filter-form > :first-child,.storefront-category-page .category-discovery-filter-form > :last-child{grid-column:1/-1}
}
@media(max-width:767.98px){
    .storefront-category-page .category-hero-card__image{height:clamp(105px,30vw,155px)!important}
    .storefront-category-page .category-hero-copy{padding:1rem}
    .storefront-category-page .category-hero-copy > p{margin-block-end:.9rem!important}
    .storefront-category-page .category-hero-stats{margin-block-end:.9rem!important}
    .storefront-category-page .category-hero-stat{padding:.55rem}
    .storefront-category-page .category-hero-stat span{font-size:.72rem}
    .storefront-category-page .category-hero-copy .d-flex{gap:.5rem!important}
    .storefront-category-page .category-hero-copy .btn{flex:1 1 130px;font-size:.85rem;padding:.5rem .6rem}
    .storefront-category-page .category-discovery-filter-form > :nth-child(4){grid-column:1/-1}
    .storefront-category-page .category-discovery-filter-form > :last-child{grid-template-columns:repeat(2,minmax(0,1fr))}
    .storefront-category-page .category-discovery-filter-form > :last-child .btn{font-size:.85rem;padding:.5rem .6rem}
    .storefront-category-page .category-grid-meta{gap:.35rem}
    .storefront-category-page .category-grid-meta span{font-size:.75rem;padding:.35rem .55rem}
    .storefront-category-page #category-grid{scroll-margin-top:11rem}
}
</style>
@endpush

@push('scripts')
<script defer src="{{ asset('admin/js/live-list.js') }}"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const quickViewModal = document.getElementById('quickViewModal');
    if (!quickViewModal) return;

    const elements = {
        image: document.getElementById('quickViewImage'),
        category: document.getElementById('quickViewCategory'),
        name: document.getElementById('quickViewName'),
        price: document.getElementById('quickViewPrice'),
        basePrice: document.getElementById('quickViewBasePrice'),
        discount: document.getElementById('quickViewDiscount'),
        stock: document.getElementById('quickViewStock'),
        description: document.getElementById('quickViewDescription'),
        cartForm: document.getElementById('quickViewCartForm'),
        openProduct: document.getElementById('quickViewOpenProduct')
    };

    document.addEventListener('click', function (event) {
        const button = event.target.closest('.lc-quick-view-trigger');
        if (!button) return;

        const productName = button.getAttribute('data-product-name') || '';
        elements.image.src = button.getAttribute('data-image-url') || elements.image.src;
        elements.image.alt = productName;
        elements.category.textContent = button.getAttribute('data-category') || '';
        elements.name.textContent = productName;
        elements.price.textContent = button.getAttribute('data-price') || '';
        elements.basePrice.textContent = button.getAttribute('data-base-price') || '';
        elements.description.textContent = button.getAttribute('data-description') || '';
        elements.stock.textContent = button.getAttribute('data-stock') || '';
        elements.cartForm.action = button.getAttribute('data-add-to-cart') || '#';
        const inStock = button.getAttribute('data-product-in-stock') === '1';
        elements.cartForm.querySelectorAll('button[type="submit"]').forEach((cartButton) => {
            cartButton.disabled = !inStock;
            cartButton.setAttribute('aria-disabled', inStock ? 'false' : 'true');
        });
        elements.openProduct.href = button.getAttribute('data-product-url') || '#';

        const discount = button.getAttribute('data-discount') || '';
        elements.discount.textContent = discount;
        elements.discount.style.display = discount ? 'inline-flex' : 'none';
    });
});
</script>
@endpush
