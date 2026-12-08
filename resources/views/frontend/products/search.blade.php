@extends('layouts.app')

@section('title', ($filters['q'] ? __('Search results for :query', ['query' => $filters['q']]) : __('Browse products')) . ' | ' . ($storeSettings['store_name'] ?? 'Storefront'))

@section('content')
<section class="storefront-search-page" data-live-list>
    <div class="container">
        <header class="storefront-search-heading">
            <div class="storefront-search-heading__copy">
                <h1>{{ __('Browse products') }}</h1>
            </div>
            <a href="{{ route('frontend.home') }}" class="storefront-search-home">
                <i class="bi bi-arrow-left" aria-hidden="true"></i>
                <span>{{ __('Back to home') }}</span>
            </a>
        </header>

        <div class="storefront-search-filters">
            <form method="GET" action="{{ route('frontend.search') }}" class="storefront-search-form" data-live-filter>
                <div class="storefront-search-field storefront-search-field--query">
                    <label class="form-label" for="catalogSearch">{{ __('Search products') }}</label>
                    <div class="position-relative">
                        <i class="bi bi-search storefront-search-icon"></i>
                        <input
                            id="catalogSearch"
                            type="search"
                            name="q"
                            maxlength="100"
                            data-live-search data-storefront-search
                            autocomplete="off"
                            value="{{ $filters['q'] }}"
                            class="form-control lc-form-control storefront-search-input"
                            placeholder="{{ __('Product name, description, or keyword') }}"
                        >
                    </div>
                </div>

                <details class="storefront-search-options" @if($filters['availability'] !== 'all' || $filters['offer'] !== 'all' || $filters['sort'] !== 'latest') open @endif>
                    <summary>{{ __('Filters') }} / {{ __('Sort by') }}</summary>
                    <div class="storefront-search-options__grid">
                <div class="storefront-search-field">
                    <label class="form-label" for="catalogAvailability">{{ __('Availability') }}</label>
                    <select id="catalogAvailability" name="availability" class="form-select lc-form-select" data-live-filter-control>
                        <option value="all" @selected($filters['availability'] === 'all')>{{ __('All products') }}</option>
                        <option value="in_stock" @selected($filters['availability'] === 'in_stock')>{{ __('In stock only') }}</option>
                    </select>
                </div>

                <div class="storefront-search-field">
                    <label class="form-label" for="catalogOffer">{{ __('Offers') }}</label>
                    <select id="catalogOffer" name="offer" class="form-select lc-form-select" data-live-filter-control>
                        <option value="all" @selected($filters['offer'] === 'all')>{{ __('All offers') }}</option>
                        <option value="on_sale" @selected($filters['offer'] === 'on_sale')>{{ __('Discounted only') }}</option>
                    </select>
                </div>

                <div class="storefront-search-field storefront-search-field--sort">
                    <label class="form-label" for="catalogSort">{{ __('Sort by') }}</label>
                    <select id="catalogSort" name="sort" class="form-select lc-form-select" data-live-filter-control>
                        <option value="latest" @selected($filters['sort'] === 'latest')>{{ __('Newest first') }}</option>
                        <option value="price_low_high" @selected($filters['sort'] === 'price_low_high')>{{ __('Price: low to high') }}</option>
                        <option value="price_high_low" @selected($filters['sort'] === 'price_high_low')>{{ __('Price: high to low') }}</option>
                        <option value="name_az" @selected($filters['sort'] === 'name_az')>{{ __('Name: A to Z') }}</option>
                    </select>
                </div>

                    </div>
                </details>
                <div class="storefront-search-submit">
                    <button type="submit" class="btn lc-btn-primary" aria-label="{{ __('Apply search filters') }}"><i class="bi bi-search" aria-hidden="true"></i><span>{{ __('Search products') }}</span></button>
                </div>
            </form>
            <div class="storefront-search-status small" role="status" aria-live="polite" data-live-status
                 data-loading="{{ __('Updating results...') }}"
                 data-updated="{{ __('Results updated.') }}"
                 data-error="{{ __('Could not update results. Open the full page to retry.') }}"></div>
            <a href="{{ route('frontend.search') }}" class="storefront-search-fallback small" data-live-fallback hidden>{{ __('Open full page') }}</a>
        </div>

        @include('frontend.products._search_results')
    </div>
</section>
@endsection

@push('styles')
<style>
/* Page-specific styling; shared product markup and live-list contracts stay unchanged. */
.storefront-search-page {
    padding-block:clamp(.7rem,1.5vw,1.5rem);
    background:linear-gradient(180deg,color-mix(in srgb,var(--lc-soft) 38%,var(--lc-surface)),var(--lc-surface) 27rem);
}
.storefront-search-page .storefront-search-heading {
    display:flex;align-items:flex-end;justify-content:space-between;gap:1.5rem;margin-block-end:1.5rem;
}
.storefront-search-page .storefront-search-heading__copy {min-width:0;max-width:65ch}
.storefront-search-page .storefront-search-heading h1 {
    font-size:clamp(1.4rem,2.4vw,2rem);line-height:1.12;font-weight:800;color:var(--lc-text);
    margin:.45rem 0 .65rem;overflow-wrap:anywhere;
}
.storefront-search-page .storefront-search-heading p {margin:0;color:var(--lc-muted);line-height:1.65}
.storefront-search-page .storefront-search-home {
    display:inline-flex;align-items:center;justify-content:center;gap:.5rem;color:var(--lc-primary-dark);
    font-weight:700;min-height:44px;flex:0 0 auto;text-decoration:none;
}
[dir="rtl"] .storefront-search-page .storefront-search-home i {transform:scaleX(-1)}
.storefront-search-page .storefront-search-home:hover {text-decoration:underline}
.storefront-search-page .storefront-search-filters {
    background:var(--lc-surface);border:1px solid var(--lc-border);border-radius:20px;
    padding:clamp(.7rem,1.5vw,1rem);margin-block-end:1rem;
    box-shadow:0 8px 28px color-mix(in srgb,var(--lc-secondary) 6%,transparent);
}
.storefront-search-page .storefront-search-form {
    display:grid;grid-template-columns:minmax(0,1fr) auto;gap:.6rem;align-items:end;
}
.storefront-search-page .storefront-search-field {min-width:0}
.storefront-search-page .storefront-search-field--query {grid-column:1;grid-row:1}
.storefront-search-page .storefront-search-submit {grid-column:2;grid-row:1}
.storefront-search-page .storefront-search-options{grid-column:1/-1;min-width:0;border-top:1px solid var(--lc-border)}
.storefront-search-page .storefront-search-options summary{min-height:44px;align-content:center;font-weight:700;cursor:pointer;color:var(--lc-text);overflow-wrap:anywhere}
.storefront-search-page .storefront-search-options__grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:.65rem;padding-block:.25rem .65rem}
.storefront-search-page .storefront-search-form .form-label {
    display:block;color:var(--lc-text);font-size:.86rem;font-weight:700;margin-block-end:.45rem;
}
.storefront-search-page .storefront-search-form .form-control,
.storefront-search-page .storefront-search-form .form-select {min-height:48px;width:100%;font-size:.95rem;box-shadow:none}
.storefront-search-page .storefront-search-form .storefront-search-input {
    min-height:54px;padding-inline-start:3rem;padding-inline-end:1rem;font-size:1rem;
}
.storefront-search-page .storefront-search-icon {
    position:absolute;inset-inline-start:1.05rem;top:50%;transform:translateY(-50%);color:var(--lc-muted);pointer-events:none;
}
.storefront-search-page .storefront-search-submit .btn {
    width:100%;min-height:48px;display:flex;align-items:center;justify-content:center;gap:.55rem;line-height:1.35;padding:.6rem .9rem;
}
.storefront-search-page :is(a,button,input,select):focus-visible {outline:2px solid var(--lc-primary);outline-offset:3px}
.storefront-search-page .storefront-search-status {color:var(--lc-muted);line-height:1.5}
.storefront-search-page .storefront-search-status:not(:empty) {margin-block-start:.75rem}
.storefront-search-page .storefront-search-fallback:not([hidden]) {display:inline-block;margin-block-start:.4rem}
.storefront-search-page .storefront-search-summary {
    display:flex;align-items:center;justify-content:space-between;gap:1rem;flex-wrap:wrap;
    padding-block-end:1rem;border-block-end:1px solid var(--lc-border);
}
.storefront-search-page .storefront-search-summary h2 {font-size:clamp(1.2rem,2vw,1.6rem);overflow-wrap:anywhere}
.storefront-search-page .storefront-search-summary > div {min-width:0;overflow-wrap:anywhere}
.storefront-search-page .storefront-search-summary .btn {min-height:44px;display:inline-flex;align-items:center;justify-content:center}
.storefront-search-page [data-live-results] > .row {--bs-gutter-x:1.1rem;--bs-gutter-y:1.1rem}
.storefront-search-page .commerce-product-card-v4 {width:100%;box-shadow:0 5px 18px color-mix(in srgb,var(--lc-secondary) 6%,transparent)}
.storefront-search-page .commerce-product-card-v4:hover {box-shadow:0 10px 25px color-mix(in srgb,var(--lc-secondary) 12%,transparent)}
.storefront-search-page .storefront-search-empty {border-style:dashed}
.storefront-search-page .storefront-search-pagination nav {display:flex;justify-content:center}
.storefront-search-page .storefront-search-pagination .pagination {gap:.35rem;flex-wrap:wrap}
.storefront-search-page .storefront-search-pagination .page-link {
    border:1px solid var(--lc-border);border-radius:var(--lc-control-radius);
    min-width:44px;min-height:44px;padding:.6rem .8rem;text-align:center;
    color:var(--lc-primary-dark);background:var(--lc-surface);font-weight:700;
}
.storefront-search-page .storefront-search-pagination .page-item.active .page-link {
    background:var(--lc-primary-dark);color:var(--lc-btn-text);border-color:var(--lc-primary-dark);
}
@media(max-width:767.98px) {
    .storefront-search-page .storefront-search-heading {align-items:center;gap:.5rem;margin-block-end:.65rem}
    .storefront-search-page .storefront-search-home {font-size:.8rem}
    .storefront-search-page .storefront-search-form {grid-template-columns:minmax(0,1fr) auto;gap:.5rem}
    .storefront-search-page .storefront-search-options__grid {grid-template-columns:repeat(2,minmax(0,1fr))}
    .storefront-search-page .storefront-search-field--sort {grid-column:1/-1}
    .storefront-search-page .storefront-search-filters {padding:.65rem;margin-block-end:.65rem}
    .storefront-search-page .storefront-search-summary {gap:.4rem;padding-block-end:.6rem}
    .storefront-search-page .storefront-search-submit .btn{padding:.5rem;font-size:.75rem}
    .storefront-search-page .storefront-search-form .storefront-search-input{min-height:48px;padding-inline-start:1.8rem}
    .storefront-search-page .storefront-search-icon{inset-inline-start:.55rem}
    .storefront-search-page [data-live-results] > .row{--bs-gutter-x:.6rem;--bs-gutter-y:.75rem}
    .storefront-search-page .storefront-search-heading h1{margin:.25rem 0}
}
@media(min-width:360px) and (max-width:575.98px){
    .storefront-search-page .flowra-search-product{width:50%}
}
@media(prefers-reduced-motion:reduce) {
    .storefront-search-page .commerce-product-card-v4,
    .storefront-search-page .commerce-product-card-v4__media img {transition:none}
    .storefront-search-page .commerce-product-card-v4:hover,
    .storefront-search-page .commerce-product-card-v4:hover .commerce-product-card-v4__media img {transform:none}
}
</style>
@endpush

@push('scripts')
    <script defer src="{{ asset('admin/js/live-list.js') }}"></script>
@endpush
