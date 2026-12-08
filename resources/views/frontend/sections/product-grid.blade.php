@php
    $data = $section['data'] ?? [];
    $products = collect($data['products'] ?? $section['items'] ?? []);
    $title = $data['title'] ?? __('Products');
    $subtitle = $data['subtitle'] ?? __('Shop the collection');
    $empty = $data['empty'] ?? __('No products available yet.');
    $sectionKey = $data['key'] ?? ($section['type'] ?? 'products');
    $actionText = $data['action_text'] ?? __('See more');
    $actionLink = array_key_exists('action_link', $data) ? $data['action_link'] : '#categories';
    $actionLink = $actionLink ? \App\Support\StorefrontNavigation::homeDestination($actionLink, collect($homeSections ?? [])) : null;
    $sectionType = $section['type'] ?? '';

    $sectionMeta = match($sectionType) {
        'featured_products' => [__('Featured picks'), __('Selected products worth checking today.'), 'bi-stars', 'retail-products-v5--featured'],
        'manual_featured_products' => [__('Recommended now'), __('Store-team picks for faster shopping.'), 'bi-patch-check', 'retail-products-v5--featured'],
        'latest_products' => [__('New in store'), __('Fresh products just added to the store.'), 'bi-lightning-charge', 'retail-products-v5--fresh'],
        'best_sellers' => [__('Best sellers'), __('Popular choices customers keep ordering.'), 'bi-fire', 'retail-products-v5--hot'],
        'on_sale_products' => [__('Today deals'), __('Clear price drops and current offers.'), 'bi-tags', 'retail-products-v5--deals'],
        default => [__('Shop now'), __('Browse products with clear prices and fast actions.'), 'bi-grid', 'retail-products-v5--default'],
    };

    [$campaignLabel, $sectionNote, $sectionIcon, $sectionTone] = $sectionMeta;
    $previewProducts = $products->take(8);
@endphp

<section id="{{ $sectionKey }}" class="retail-products-v5 flowra-discovery-products {{ $sectionTone }}">
    <div class="container">
        <div class="retail-products-v5__panel">
            <div class="retail-products-v5__head">
                <div class="retail-products-v5__copy">
                    <span class="retail-products-v5__kicker">
                        <i class="bi {{ $sectionIcon }}"></i>
                        <span>{{ $campaignLabel }}</span>
                    </span>
                    <h2>{{ $title }}</h2>
                    <p>{{ $subtitle ?: $sectionNote }}</p>
                </div>

                @if(!empty($actionText) && !empty($actionLink))
                    <a class="retail-products-v5__action" href="{{ $actionLink }}">
                        <span>{{ $actionText }}</span>
                        <i class="bi bi-arrow-up-right" aria-hidden="true"></i>
                    </a>
                @endif
            </div>

            @if($products->isNotEmpty())
                @if(!empty($actionLink) && empty($actionText))
                <div class="retail-products-v5__campaign">
                    <div>
                        <span>{{ $campaignLabel }}</span>
                        <strong>{{ $sectionNote }}</strong>
                    </div>
                    @if(!empty($actionLink) && empty($actionText))
                        <a href="{{ $actionLink }}">{{ __('Explore') }} <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
                    @endif
                </div>
                @endif

                <div class="retail-products-v5__grid">
                    @foreach($previewProducts as $product)
                        @include('frontend.sections.partials.product-card', ['product' => $product])
                    @endforeach
                </div>
            @else
                <div class="lc-section-empty">
                    <div class="lc-section-empty__icon"><i class="bi {{ $sectionIcon }}"></i></div>
                    <h3 class="h5 fw-bold mb-2">{{ $empty }}</h3>
                    <p class="text-muted mb-0">{{ __('Add products from the admin panel to show them here.') }}</p>
                </div>
            @endif
        </div>
    </div>
</section>

@once
    @push('styles')
    <style>
.flowra-discovery-products{padding-block:clamp(1.75rem,3vw,3rem);background:var(--lc-surface)}
.flowra-discovery-products:nth-of-type(even){background:color-mix(in srgb,var(--lc-soft) 28%,var(--lc-surface))}
.flowra-discovery-products .retail-products-v5__panel{min-width:0}
.flowra-discovery-products .retail-products-v5__head{display:flex;align-items:flex-end;justify-content:space-between;gap:1rem;margin-block-end:.9rem}
.flowra-discovery-products .retail-products-v5__copy{min-width:0;max-width:70ch}
.flowra-discovery-products .retail-products-v5__kicker{display:inline-flex;align-items:center;gap:.5rem;margin-block-end:.4rem;color:var(--lc-text);font-size:.82rem;font-weight:700}
.flowra-discovery-products .retail-products-v5__kicker i{display:grid;place-items:center;width:30px;height:30px;border-radius:9px;background:var(--lc-soft);color:var(--lc-primary-dark)}
.flowra-discovery-products h2{margin:0;color:var(--lc-text);font-size:clamp(1.5rem,2.6vw,2.2rem);line-height:1.25;font-weight:800;overflow-wrap:anywhere}
.flowra-discovery-products .retail-products-v5__copy p{margin:.4rem 0 0;color:var(--lc-muted);line-height:1.65;overflow-wrap:anywhere}
.flowra-discovery-products .retail-products-v5__action,.flowra-discovery-products .retail-products-v5__campaign a{display:inline-flex;align-items:center;justify-content:center;gap:.5rem;min-height:44px;font-weight:700;text-decoration:none;flex:0 0 auto}
.flowra-discovery-products .retail-products-v5__action{padding:.55rem .9rem;border:1px solid var(--lc-border);border-radius:var(--lc-control-radius);background:var(--lc-surface);color:var(--lc-text)}
.flowra-discovery-products .retail-products-v5__action:hover{border-color:var(--lc-primary)}
.flowra-discovery-products .retail-products-v5__campaign{display:flex;justify-content:space-between;align-items:center;gap:.75rem;margin-block-end:1rem;padding:.7rem .9rem;border-inline-start:3px solid var(--lc-primary);background:color-mix(in srgb,var(--lc-soft) 60%,var(--lc-surface));border-radius:8px}
.flowra-discovery-products .retail-products-v5__campaign div{min-width:0}
.flowra-discovery-products .retail-products-v5__campaign span{display:none}
.flowra-discovery-products .retail-products-v5__campaign strong{font-size:.9rem;line-height:1.5;color:var(--lc-text);font-weight:600;overflow-wrap:anywhere}
.flowra-discovery-products .retail-products-v5__campaign a{color:var(--lc-text)}
.flowra-discovery-products .retail-products-v5__grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:1rem}
.flowra-discovery-products .commerce-product-card-v4{min-width:0;width:100%;box-shadow:0 5px 18px color-mix(in srgb,var(--lc-secondary) 7%,transparent)}
.flowra-discovery-products :is(a,button):focus-visible{outline:2px solid var(--lc-primary);outline-offset:3px}
[dir="rtl"] .flowra-discovery-products .retail-products-v5__action i,[dir="rtl"] .flowra-discovery-products .retail-products-v5__campaign a i{transform:scaleX(-1)}
@media(max-width:1199.98px){.flowra-discovery-products .retail-products-v5__grid{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:991.98px){.flowra-discovery-products .retail-products-v5__grid{grid-template-columns:repeat(2,minmax(0,1fr))}.flowra-discovery-products .retail-products-v5__head{align-items:flex-start;flex-direction:column;gap:.65rem}}
@media(max-width:575.98px){.flowra-discovery-products .retail-products-v5__grid{grid-template-columns:repeat(2,minmax(0,1fr));gap:.6rem}.flowra-discovery-products .retail-products-v5__campaign{align-items:flex-start;flex-wrap:wrap}}
@media(max-width:359.98px){.flowra-discovery-products .retail-products-v5__grid{grid-template-columns:1fr}}
</style>
    @endpush
@endonce
