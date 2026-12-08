<div data-live-results aria-busy="false">
<div class="category-browse-results-head">
    <h2>{{ __('Products found: :count', ['count' => number_format($products->total())]) }}</h2>
    @if($filters['q'] || $filters['availability'] !== 'all' || $filters['offer'] !== 'all' || $filters['sort'] !== 'latest')
        <div class="category-results-active-filters">
            @if($filters['q'])<span>{{ __('Search') }}: {{ $filters['q'] }}</span>@endif
            @if($filters['availability'] === 'in_stock')<span>{{ __('In stock only') }}</span>@endif
            @if($filters['offer'] === 'on_sale')<span>{{ __('Discounted only') }}</span>@endif
            @if($filters['sort'] !== 'latest')
                <span>{{ match($filters['sort']) {
                    'price_low_high' => __('Price: low to high'),
                    'price_high_low' => __('Price: high to low'),
                    'name_az' => __('Name: A to Z'),
                    default => __('Newest first'),
                } }}</span>
            @endif
        </div>
    @endif
</div>

<div class="row g-4">
    @forelse($products as $product)
        <div class="col-sm-6 col-lg-4 col-xl-3 d-flex">
            @include('frontend.sections.partials.product-card', ['product' => $product, 'showQuickView' => true])
        </div>
    @empty
        <div class="col-12">
            <div class="lc-card p-5 text-center text-muted category-empty-state">
                <div class="lc-empty-icon mx-auto"><i class="bi bi-search"></i></div>
                <h3 class="h4 fw-bold mb-2">{{ __('No products matched these filters.') }}</h3>
                <p class="mb-3">{{ __('Try changing the search, removing some filters, or browsing the full category again.') }}</p>
                <a href="{{ route('category.products', $category->id) }}" class="btn lc-btn-soft" data-live-reset>{{ __('Show all products') }}</a>
            </div>
        </div>
    @endforelse
</div>

@if($products->hasPages())
    <div class="mt-4 category-pagination-wrap">{{ $products->onEachSide(1)->links() }}</div>
@endif
</div>
