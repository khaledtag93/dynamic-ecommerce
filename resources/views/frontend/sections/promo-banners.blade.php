@php
    $data = $section['data'] ?? [];
    $banners = collect($data['banners'] ?? []);
    $title = $data['title'] ?? __('Featured offers');
    $subtitle = $data['subtitle'] ?? __('Deals and departments worth checking today');
    $visibleHomeSections = collect($homeSections ?? []);
@endphp

@if($banners->isNotEmpty())
<section id="promo-banners" class="retail-campaigns-v2">
    <div class="container">
        <div class="retail-campaigns-v2__head">
            <h2>{{ $title }}</h2>
            @if(filled($subtitle))<p>{{ $subtitle }}</p>@endif
        </div>

        <div class="retail-campaigns-v2__grid">
            @foreach($banners as $banner)
                <article class="retail-campaigns-v2__card">
                    <a href="{{ \App\Support\StorefrontNavigation::homeDestination($banner['button_link'] ?? '#featured-products', $visibleHomeSections) }}" class="retail-campaigns-v2__link" aria-label="{{ $banner['title'] ?? __('Offer') }}">
                        @if(!empty($banner['image_url']))
                            <img src="{{ $banner['image_url'] }}" alt="{{ $banner['title'] ?? __('Offer') }}">
                        @endif

                        <span class="retail-campaigns-v2__content">
                            <strong>{{ $banner['title'] ?? __('Featured offer') }}</strong>
                            @if(!empty($banner['subtitle']))
                                <em>{{ $banner['subtitle'] }}</em>
                            @endif
                            @if(!empty($banner['button_text']))
                                <span class="retail-campaigns-v2__button">
                                    {{ $banner['button_text'] }}
                                    <i class="bi bi-arrow-up-right"></i>
                                </span>
                            @endif
                        </span>
                    </a>
                </article>
            @endforeach
        </div>
    </div>
</section>

@once
    @push('styles')
    <style>
    .retail-campaigns-v2{padding-block:clamp(1.2rem,2.5vw,2.25rem);background:var(--lc-surface)}
    .retail-campaigns-v2__head{margin-block-end:.8rem}
    .retail-campaigns-v2__head h2{margin:0;font-size:clamp(1.4rem,2.2vw,2rem);font-weight:800;color:var(--lc-text)}
    .retail-campaigns-v2__head p{margin:.35rem 0 0;color:var(--lc-muted);line-height:1.5}
    .retail-campaigns-v2__grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,250px),1fr));gap:.75rem}
    .retail-campaigns-v2__card{min-width:0;border:1px solid var(--lc-border);border-radius:var(--lc-card-radius);background:var(--lc-soft);overflow:hidden}
    .retail-campaigns-v2__link{display:flex;flex-direction:column;height:100%;color:var(--lc-text);text-decoration:none}
    .retail-campaigns-v2__link>img{display:block;width:100%;aspect-ratio:16/8;object-fit:contain;background:var(--lc-surface)}
    .retail-campaigns-v2__content{display:flex;flex-direction:column;gap:.45rem;align-items:flex-start;padding:1rem;flex:1;overflow-wrap:anywhere}
    .retail-campaigns-v2__content strong{font-size:1.1rem;font-weight:750;line-height:1.35}
    .retail-campaigns-v2__content em{font-style:normal;color:var(--lc-muted);line-height:1.5;font-size:.88rem}
    .retail-campaigns-v2__button{display:inline-flex;align-items:center;gap:.4rem;margin-top:auto;padding-top:.45rem;color:var(--lc-primary-dark);font-weight:700}
    .retail-campaigns-v2__link:focus-visible{outline:2px solid var(--lc-primary);outline-offset:-3px}
    [dir="rtl"] .retail-campaigns-v2__button i{transform:scaleX(-1)}
    </style>
    @endpush
@endonce
@endif
