@extends('layouts.app')

@section('title', ($category->name ?? __('Category')) . ' | ' . ($storeSettings['store_name'] ?? 'Storefront'))

@section('content')
@php
    $filters = $filters ?? ['q' => '', 'availability' => 'all', 'offer' => 'all', 'sort' => 'latest'];
    $categoryLink = \App\Support\StorefrontNavigation::links($storeSettings ?? [], false)['categories'];
@endphp

<section class="storefront-category-page" data-live-list>
    <div class="container">
        <header class="category-browse-heading">
            <nav class="category-browse-path" aria-label="{{ __('Browse categories') }}">
                <a href="{{ route('frontend.home') }}">{{ __('Home') }}</a>
                <i class="bi bi-chevron-right" aria-hidden="true"></i>
                <a href="{{ $categoryLink ?? route('frontend.search') }}">{{ $categoryLink ? __('Browse categories') : __('Browse products') }}</a>
                <i class="bi bi-chevron-right" aria-hidden="true"></i>
                <span aria-current="page">{{ $category->name ?? __('Category Products') }}</span>
            </nav>
            <h1>{{ $category->name ?? __('Category Products') }}</h1>
            @if(filled($category->description))
                <p>{{ $category->description }}</p>
            @endif
        </header>

        <div class="category-browse-toolbar">
                <form method="GET" action="{{ route('category.products', $category->id) }}" class="category-browse-form" data-live-filter>
                    <div class="category-browse-query">
                        <div>
                            <label class="form-label fw-bold" for="categoryCatalogSearch">{{ __('Search inside this category') }}</label>
                            <div class="position-relative">
                                <i class="bi bi-search category-filter-search-icon"></i>
                                <input id="categoryCatalogSearch" type="search" name="q" maxlength="100" data-live-search autocomplete="off" value="{{ $filters['q'] }}" class="form-control lc-form-control category-search-input" placeholder="{{ __('Product name or description') }}">
                            </div>
                        </div>
                        <button class="btn lc-btn-primary category-browse-submit" type="submit" aria-label="{{ __('Apply filters') }}">
                            <i class="bi bi-search" aria-hidden="true"></i>{{ __('Search') }}
                        </button>
                    </div>
                    <div class="category-browse-options">
                        <details class="category-browse-disclosure" @if($filters['availability'] !== 'all' || $filters['offer'] !== 'all' || $filters['sort'] !== 'latest') open @endif>
                            <summary>
                                <i class="bi bi-sliders" aria-hidden="true"></i>
                                <span>{{ __('Filter & sort') }}</span>
                                <i class="bi bi-chevron-down category-browse-chevron" aria-hidden="true"></i>
                            </summary>
                            <div class="category-browse-advanced">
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
                            </div>
                        </details>
                        <a href="{{ route('category.products', $category->id) }}" class="category-browse-reset" data-live-reset>
                            <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>{{ __('Reset') }}
                        </a>
                    </div>
                </form>
                <div class="category-browse-status small" role="status" aria-live="polite" data-live-status
                     data-loading="{{ __('Updating results...') }}"
                     data-updated="{{ __('Results updated.') }}"
                     data-error="{{ __('Could not update results. Open the full page to retry.') }}"></div>
                <a href="{{ route('category.products', $category->id) }}" class="small" data-live-fallback hidden>{{ __('Open full page') }}</a>
        </div>

        <div id="category-grid">
            @include('frontend.products._category_results')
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
.storefront-category-page{padding-block:clamp(1.2rem,2.7vw,2.5rem);background:linear-gradient(180deg,color-mix(in srgb,var(--lc-soft) 30%,var(--lc-surface)),var(--lc-surface) 19rem)}
.storefront-category-page .category-browse-heading{margin-block-end:1.25rem;min-width:0}
.storefront-category-page .category-browse-path{display:flex;align-items:center;gap:.45rem;flex-wrap:wrap;font-size:.8rem;color:var(--lc-muted);margin-block-end:.85rem}
.storefront-category-page .category-browse-path a{color:var(--lc-text);font-weight:600;text-decoration:none;min-height:28px;display:inline-flex;align-items:center}
.storefront-category-page .category-browse-path a:hover{text-decoration:underline}
.storefront-category-page .category-browse-path span{overflow-wrap:anywhere}
[dir="rtl"] .storefront-category-page .category-browse-path i{transform:scaleX(-1)}
.storefront-category-page .category-browse-heading h1{font-size:clamp(2rem,3.6vw,3.15rem);font-weight:800;line-height:1.14;color:var(--lc-text);margin:0;overflow-wrap:anywhere}
.storefront-category-page .category-browse-heading p{margin:.55rem 0 0;color:var(--lc-muted);max-width:75ch;line-height:1.65;overflow-wrap:anywhere}
.storefront-category-page .category-browse-toolbar{border:1px solid var(--lc-border);background:var(--lc-surface);border-radius:16px;padding:1rem;margin-block-end:1.35rem;box-shadow:0 4px 16px color-mix(in srgb,var(--lc-secondary) 5%,transparent)}
.storefront-category-page .category-browse-form{display:grid;gap:.65rem}
.storefront-category-page .category-browse-query{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:.65rem;align-items:end}
.storefront-category-page .category-browse-query > div,.storefront-category-page .category-browse-advanced > div{min-width:0}
.storefront-category-page .category-browse-form .form-label{font-size:.82rem;font-weight:700;color:var(--lc-text);margin-block-end:.35rem}
.storefront-category-page .category-browse-form :is(.form-control,.form-select){width:100%;min-height:46px;font-size:.95rem;box-shadow:none}
.storefront-category-page .category-browse-form .category-search-input{padding-inline-start:2.75rem;padding-inline-end:.7rem}
.storefront-category-page .category-filter-search-icon{position:absolute;top:50%;transform:translateY(-50%);inset-inline-start:.95rem;color:var(--lc-muted);pointer-events:none}
.storefront-category-page .category-browse-submit{display:inline-flex;align-items:center;justify-content:center;gap:.45rem;min-height:46px;padding:.6rem 1.1rem;white-space:nowrap}
.storefront-category-page .category-browse-options{display:flex;align-items:flex-start;gap:.8rem}
.storefront-category-page .category-browse-disclosure{flex:1;min-width:0}
.storefront-category-page .category-browse-disclosure summary{display:inline-flex;align-items:center;gap:.45rem;cursor:pointer;list-style:none;min-height:44px;font-size:.9rem;font-weight:700;color:var(--lc-text)}
.storefront-category-page .category-browse-disclosure summary::-webkit-details-marker{display:none}
.storefront-category-page .category-browse-chevron{font-size:.75rem;color:var(--lc-muted)}
.storefront-category-page .category-browse-disclosure[open] .category-browse-chevron{transform:rotate(180deg)}
.storefront-category-page .category-browse-advanced{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.65rem;padding-block-end:.4rem}
.storefront-category-page .category-browse-reset{display:inline-flex;align-items:center;gap:.35rem;min-height:44px;color:var(--lc-text);font-size:.86rem;font-weight:600;flex:none;text-decoration:none}
.storefront-category-page .category-browse-reset:hover{text-decoration:underline}
.storefront-category-page .category-browse-status{color:var(--lc-muted)}
.storefront-category-page .category-browse-status:not(:empty){margin-block-start:.5rem}
.storefront-category-page #category-grid{scroll-margin-top:14rem}
.storefront-category-page .category-browse-results-head{display:flex;justify-content:space-between;align-items:center;gap:.75rem;flex-wrap:wrap;padding-block-end:.85rem;margin-block-end:1rem;border-block-end:1px solid var(--lc-border)}
.storefront-category-page .category-browse-results-head h2{font-size:clamp(1.15rem,2vw,1.5rem);line-height:1.4;color:var(--lc-text);font-weight:800;margin:0;overflow-wrap:anywhere}
.storefront-category-page .category-results-active-filters{display:flex;align-items:center;gap:.35rem;flex-wrap:wrap;min-width:0}
.storefront-category-page .category-results-active-filters span{padding:.3rem .55rem;border-radius:8px;background:var(--lc-soft);color:var(--lc-text);font-weight:600;font-size:.78rem;overflow-wrap:anywhere;max-width:100%}
.storefront-category-page [data-live-results] > .row{--bs-gutter-x:1rem;--bs-gutter-y:1rem}
.storefront-category-page [data-live-results] .commerce-product-card-v4{width:100%;min-width:0;box-shadow:0 5px 18px color-mix(in srgb,var(--lc-secondary) 7%,transparent)}
.storefront-category-page .category-empty-state{padding:clamp(1.25rem,4vw,2.5rem)!important;border-style:dashed}
.storefront-category-page .category-empty-state .lc-empty-icon{width:56px;height:56px;border-radius:50%;display:flex;align-items:center;justify-content:center;background:var(--lc-soft);color:var(--lc-text);font-size:1.4rem;margin-bottom:.85rem}
.storefront-category-page .category-pagination-wrap nav{display:flex;justify-content:center}
.storefront-category-page .category-pagination-wrap .pagination{gap:.35rem;flex-wrap:wrap}
.storefront-category-page .category-pagination-wrap .page-link{border:1px solid var(--lc-border);border-radius:var(--lc-control-radius);min-width:44px;min-height:44px;padding:.6rem .8rem;text-align:center;color:var(--lc-text);background:var(--lc-surface);font-weight:700}
.storefront-category-page .category-pagination-wrap .page-item.active .page-link{background:var(--lc-secondary);color:var(--lc-btn-text);border-color:var(--lc-secondary)}
.storefront-category-page :is(a,button,input,select,summary):focus-visible{outline:2px solid var(--lc-primary);outline-offset:3px}
@media(max-width:767.98px){
    .storefront-category-page .category-browse-heading{margin-block-end:.9rem}
    .storefront-category-page .category-browse-toolbar{padding:.8rem;margin-block-end:1rem}
    .storefront-category-page .category-browse-submit{padding:.55rem .75rem}
    .storefront-category-page .category-browse-advanced{grid-template-columns:repeat(2,minmax(0,1fr));gap:.6rem}
    .storefront-category-page .category-browse-advanced > :last-child{grid-column:1/-1}
    .storefront-category-page .category-browse-results-head{gap:.45rem}
    .storefront-category-page #category-grid{scroll-margin-top:11rem}
}
.quick-view-modal-content{border-radius:1.5rem;overflow:hidden}.quick-view-media-wrap{background:linear-gradient(180deg,color-mix(in srgb,var(--lc-soft) 78%, white),color-mix(in srgb,var(--lc-surface) 96%, transparent));min-height:100%}.quick-view-image{object-fit:contain;min-height:360px;padding:1.25rem}.quick-view-stock{display:inline-flex;align-items:center;gap:.45rem;padding:.55rem .85rem;border-radius:999px;background:color-mix(in srgb,var(--lc-primary) 10%,var(--lc-surface));border:1px solid color-mix(in srgb,var(--lc-primary) 18%,var(--lc-border));font-weight:800;color:var(--lc-primary-dark)}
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
        const requiresOption = button.getAttribute('data-requires-option') === '1';
        elements.cartForm.querySelectorAll('button[type="submit"]').forEach((cartButton) => {
            cartButton.classList.toggle('d-none', requiresOption);
            cartButton.disabled = !inStock || requiresOption;
            cartButton.setAttribute('aria-disabled', cartButton.disabled ? 'true' : 'false');
        });
        elements.openProduct.href = button.getAttribute('data-product-url') || '#';

        const discount = button.getAttribute('data-discount') || '';
        elements.discount.textContent = discount;
        elements.discount.style.display = discount ? 'inline-flex' : 'none';
    });
});
</script>
@endpush
