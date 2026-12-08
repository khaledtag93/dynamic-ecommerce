@php
    $data = $section['data'] ?? [];
    $categories = collect($data['categories'] ?? $section['items'] ?? []);
    $title = $data['title'] ?? __('Shop by category');
    $subtitle = $data['subtitle'] ?? __('Find the right department faster');
    $empty = $data['empty'] ?? __('No categories are visible yet.');
@endphp

<section id="{{ $data['key'] ?? 'categories' }}" class="lc-home-section lc-home-section--muted flowra-discovery-categories">
    <div class="container">
        <div class="lc-section-head">
            <div class="lc-section-head__copy">
                <h2 class="lc-section-title">{{ $title }}</h2>
                <p class="lc-section-description mb-0">{{ $subtitle }}</p>
            </div>
        </div>

        @if($categories->isNotEmpty())
            <div class="retail-category-showcase">
                @foreach($categories as $category)
                    @php
                        $cover = $category->image_url ?: ($category->image ? asset('uploads/category/' . $category->image) : null);
                        $productCount = $category->visible_products_count ?? null;
                    @endphp
                    <a href="{{ route('category.products', $category->id) }}" class="retail-category-tile {{ $loop->first ? 'retail-category-tile--featured' : '' }}">
                        <div class="retail-category-tile__media">
                            @if($cover)
                                <img src="{{ $cover }}" alt="{{ $category->name }}" loading="lazy">
                            @else
                                <div class="retail-category-tile__placeholder"><i class="bi bi-grid-3x3-gap" aria-hidden="true"></i></div>
                            @endif
                        </div>
                        <div class="retail-category-tile__content">
                            <h3>{{ $category->name }}</h3>
                            <p>{{ \Illuminate\Support\Str::limit($category->description ?: __('Browse products, offers, and available items in this department.'), 78) }}</p>
                            <div class="retail-category-tile__meta">
                                <strong>{{ $productCount !== null ? trans_choice(':count product|:count products', $productCount, ['count' => $productCount]) : __('Browse category') }}</strong>
                                <i class="bi bi-arrow-up-right" aria-hidden="true"></i>
                            </div>
                        </div>
                    </a>
                @endforeach
            </div>
        @else
            <div class="lc-section-empty">
                <div class="lc-section-empty__icon"><i class="bi bi-grid-3x3-gap"></i></div>
                <h3 class="h5 fw-bold mb-2">{{ $empty }}</h3>
                <p class="text-muted mb-0">{{ __('Add visible categories from the admin panel to help customers browse the store.') }}</p>
            </div>
        @endif
    </div>
</section>

@once
@push('styles')
<style>
.flowra-discovery-categories{padding-block:clamp(1.75rem,3.5vw,3.5rem)}
.flowra-discovery-categories .lc-section-head{margin-block-end:1.15rem}
.flowra-discovery-categories .retail-category-showcase{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:1rem}
.flowra-discovery-categories .retail-category-tile{
    min-width:0;display:flex;flex-direction:column;overflow:hidden;
    background:var(--lc-surface);border:1px solid var(--lc-border);border-radius:18px;
    color:var(--lc-text);text-decoration:none;box-shadow:0 5px 18px color-mix(in srgb,var(--lc-secondary) 7%,transparent);
    transition:box-shadow .2s ease,border-color .2s ease;
}
.flowra-discovery-categories .retail-category-tile:hover{color:var(--lc-text);border-color:var(--lc-primary);box-shadow:0 10px 25px color-mix(in srgb,var(--lc-secondary) 12%,transparent)}
.flowra-discovery-categories .retail-category-tile:focus-visible{outline:2px solid var(--lc-primary);outline-offset:3px}
.flowra-discovery-categories .retail-category-tile__media{aspect-ratio:16/10;overflow:hidden;background:var(--lc-soft)}
.flowra-discovery-categories .retail-category-tile__media img{width:100%;height:100%;object-fit:cover;display:block}
.flowra-discovery-categories .retail-category-tile__placeholder{height:100%;display:grid;place-items:center;color:var(--lc-primary-dark);font-size:2.2rem;background:color-mix(in srgb,var(--lc-primary) 7%,var(--lc-surface))}
.flowra-discovery-categories .retail-category-tile__content{display:flex;flex-direction:column;flex:1;gap:.5rem;padding:1rem;min-width:0}
.flowra-discovery-categories .retail-category-tile__content h3{font-size:clamp(1rem,1.45vw,1.35rem);font-weight:800;line-height:1.4;margin:0;color:var(--lc-text);overflow-wrap:anywhere}
.flowra-discovery-categories .retail-category-tile__content p{font-size:.86rem;line-height:1.5;color:var(--lc-muted);margin:0;overflow-wrap:anywhere}
.flowra-discovery-categories .retail-category-tile__meta{display:flex;align-items:center;justify-content:space-between;gap:.5rem;margin-block-start:auto;padding-block-start:.45rem}
.flowra-discovery-categories .retail-category-tile__meta strong{font-size:.82rem;color:var(--lc-text);overflow-wrap:anywhere}
.flowra-discovery-categories .retail-category-tile__meta i{display:grid;place-items:center;width:30px;height:30px;flex:0 0 30px;border-radius:50%;background:var(--lc-soft);color:var(--lc-primary-dark)}
[dir="rtl"] .flowra-discovery-categories .retail-category-tile__meta i{transform:scaleX(-1)}
@media(max-width:1199.98px){.flowra-discovery-categories .retail-category-showcase{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:767.98px){.flowra-discovery-categories .retail-category-showcase{grid-template-columns:repeat(2,minmax(0,1fr));gap:.75rem}.flowra-discovery-categories .retail-category-tile__content{padding:.75rem}.flowra-discovery-categories .retail-category-tile__meta strong{font-size:.75rem}.flowra-discovery-categories .retail-category-tile__meta i{width:26px;height:26px;flex-basis:26px}}
@media(max-width:339.98px){.flowra-discovery-categories .retail-category-showcase{grid-template-columns:1fr}}
@media(prefers-reduced-motion:reduce){.flowra-discovery-categories .retail-category-tile{transition:none}}
</style>
@endpush
@endonce
