@php
    $data = $section['data'] ?? [];
    $heroTitle = $data['heroTitle'] ?? __('Everything you need from one trusted store.');
    $heroSubtitle = $data['heroSubtitle'] ?? __('Discover products, clear offers, secure checkout, and dependable delivery in one place.');
    $heroBadge = $data['heroBadge'] ?? __('Featured offers');
    $primaryButtonText = $data['primaryButtonText'] ?? __('Shop now');
    $primaryButtonLink = $data['primaryButtonLink'] ?? '#featured-products';
    $secondaryButtonText = $data['secondaryButtonText'] ?? __('Browse categories');
    $secondaryButtonLink = $data['secondaryButtonLink'] ?? '#categories';
    $visibleHomeSections = collect($homeSections ?? []);
    if ($secondaryButtonLink === '#categories' && ! $visibleHomeSections->contains('type', 'categories')) {
        $secondaryButtonText = __('Browse products');
    }
    $heroImage = $data['heroBannerUrl'] ?? $data['heroImage'] ?? ($storeSettings['customer_hero_image_url'] ?? null);
    $slides = collect($data['heroSlides'] ?? [])->values();

    if ($slides->isEmpty()) {
        $slides = collect([[
            'eyebrow' => $heroBadge,
            'title' => $heroTitle,
            'subtitle' => $heroSubtitle,
            'button_text' => $primaryButtonText,
            'button_link' => $primaryButtonLink,
            'image_url' => $heroImage,
            'theme' => 'primary',
        ]]);
    }

@endphp

<section id="hero" class="retail-hero-slider" data-retail-hero-slider>
    <div class="container">
        <div class="retail-hero-slider__viewport">
            <div class="retail-hero-slider__track" data-hero-track>
                @foreach($slides as $index => $slide)
                    @php
                        $slideTitle = trim((string) ($slide['title'] ?? $heroTitle));
                        $slideSubtitle = trim((string) ($slide['subtitle'] ?? $heroSubtitle));
                        $slideEyebrow = trim((string) ($slide['eyebrow'] ?? $heroBadge));
                        $slideButtonText = trim((string) ($slide['button_text'] ?? $primaryButtonText));
                        $slideButtonLink = trim((string) ($slide['button_link'] ?? $primaryButtonLink));
                        $slideImage = $slide['image_url'] ?? null;
                        $slideTheme = trim((string) ($slide['theme'] ?? 'primary'));
                    @endphp
                    <article class="retail-hero-slide retail-hero-slide--{{ $slideTheme }} {{ $slideImage ? '' : 'retail-hero-slide--text-only' }}" data-hero-slide aria-hidden="{{ $index === 0 ? 'false' : 'true' }}" @if($index !== 0) hidden @endif>
                        <div class="retail-hero-slide__content">
                            <div class="retail-hero-slide__eyebrow">
                                <i class="bi bi-lightning-charge-fill"></i>
                                <span>{{ $slideEyebrow }}</span>
                            </div>
                            @if($index === 0)<h1>{{ $slideTitle }}</h1>@else<h2>{{ $slideTitle }}</h2>@endif
                            @if($slideSubtitle !== '')
                                <p>{{ $slideSubtitle }}</p>
                            @endif
                            <div class="retail-hero-slide__actions">
                                <a href="{{ \App\Support\StorefrontNavigation::homeDestination($slideButtonLink, $visibleHomeSections) }}" class="retail-hero-slide__primary">
                                    <span>{{ $slideButtonText }}</span>
                                    <i class="bi bi-arrow-up-right"></i>
                                </a>
                                <a href="{{ \App\Support\StorefrontNavigation::homeDestination($secondaryButtonLink, $visibleHomeSections) }}" class="retail-hero-slide__secondary">
                                    <span>{{ $secondaryButtonText }}</span>
                                    <i class="bi bi-grid-3x3-gap"></i>
                                </a>
                            </div>
                        </div>

                        @if($slideImage)
                            <div class="retail-hero-slide__visual">
                                <img src="{{ $slideImage }}" alt="{{ $slideTitle }}" @if($index === 0) fetchpriority="high" @else loading="lazy" @endif>
                            </div>
                        @endif
                    </article>
                @endforeach
            </div>

            @if($slides->count() > 1)
                <div class="retail-hero-slider__controls" data-hero-controls hidden>
                <button type="button" class="retail-hero-slider__nav retail-hero-slider__nav--prev" data-hero-prev aria-label="{{ __('Previous slide') }}">
                    <i class="bi bi-chevron-left"></i>
                </button>
                <button type="button" class="retail-hero-slider__nav retail-hero-slider__nav--next" data-hero-next aria-label="{{ __('Next slide') }}">
                    <i class="bi bi-chevron-right"></i>
                </button>

                <div class="retail-hero-slider__dots" data-hero-dots aria-label="{{ __('Hero slide navigation') }}">
                    @foreach($slides as $index => $slide)
                        <button type="button" class="{{ $index === 0 ? 'is-active' : '' }}" data-hero-dot="{{ $index }}" aria-pressed="{{ $index === 0 ? 'true' : 'false' }}" aria-label="{{ __('Go to slide') }} {{ $index + 1 }}"></button>
                    @endforeach
                </div>
                </div>
            @endif
        </div>

    </div>
</section>

@once
    @push('styles')
    <style>
    .retail-hero-slider{padding:clamp(.75rem,2vw,1.5rem) 0;background:var(--lc-bg)}
    .retail-hero-slider__viewport{overflow:hidden;border-radius:var(--lc-card-radius);background:var(--lc-surface);border:1px solid var(--lc-border)}
    .retail-hero-slider__track{min-width:0}
    .retail-hero-slide{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,.9fr);align-items:center;gap:clamp(1rem,3vw,2rem);padding:clamp(1rem,2.2vw,1.8rem);background:var(--lc-soft);color:var(--lc-text)}
    .retail-hero-slide[hidden],.retail-hero-slider__controls[hidden]{display:none!important}
    .retail-hero-slide--text-only{grid-template-columns:1fr;text-align:center;justify-items:center;padding:clamp(1rem,2vw,1.75rem)}
    .retail-hero-slide--text-only .retail-hero-slide__content{max-width:68ch}
    .retail-hero-slide--text-only p{margin-inline:auto}
    .retail-hero-slide--text-only .retail-hero-slide__actions{justify-content:center}
    .retail-hero-slide--text-only :is(h1,h2){font-size:clamp(1.4rem,2.4vw,2.15rem)}
    .retail-hero-slide--campaign-1{background:color-mix(in srgb,var(--lc-primary) 9%,var(--lc-surface))}
    .retail-hero-slide--campaign-2{background:color-mix(in srgb,var(--lc-primary-dark) 10%,var(--lc-surface))}
    .retail-hero-slide--campaign-3{background:color-mix(in srgb,var(--lc-secondary) 8%,var(--lc-surface))}
    .retail-hero-slide__content{min-width:0;max-width:72ch}
    .retail-hero-slide__eyebrow{display:inline-flex;align-items:center;gap:.45rem;color:var(--lc-primary-dark);font-size:.85rem;font-weight:700;margin-bottom:.65rem;overflow-wrap:anywhere}
    .retail-hero-slide :is(h1,h2){margin:0;font-size:clamp(1.5rem,2.8vw,2.6rem);line-height:1.2;font-weight:800;color:var(--lc-text);overflow-wrap:anywhere}
    .retail-hero-slide p{margin:.7rem 0 0;max-width:55ch;color:var(--lc-muted);line-height:1.65;font-size:clamp(.9rem,1.2vw,1.1rem);overflow-wrap:anywhere}
    .retail-hero-slide__actions{display:flex;flex-wrap:wrap;gap:.55rem;margin-top:1.05rem}
    .retail-hero-slide__primary,.retail-hero-slide__secondary{min-height:44px;display:inline-flex;align-items:center;justify-content:center;gap:.45rem;text-decoration:none;border-radius:var(--lc-control-radius);padding:.6rem .85rem;font-weight:700;overflow-wrap:anywhere}
    .retail-hero-slide__primary{background:var(--lc-primary-dark);color:var(--lc-btn-text)!important}
    .retail-hero-slide__secondary{border:1px solid var(--lc-border);background:var(--lc-surface);color:var(--lc-text)!important}
    .retail-hero-slide__visual{min-width:0;background:var(--lc-surface);border-radius:var(--lc-card-radius);overflow:hidden}
    .retail-hero-slide__visual img{display:block;width:100%;aspect-ratio:16/10;max-height:300px;object-fit:contain}
    .retail-hero-slider__controls{display:flex;align-items:center;justify-content:center;gap:.6rem;padding:.35rem .6rem;background:var(--lc-surface);border-top:1px solid var(--lc-border)}
    .retail-hero-slider__nav,.retail-hero-slider__dots button{border:1px solid var(--lc-border);background:var(--lc-surface);color:var(--lc-text);border-radius:var(--lc-control-radius);min-width:44px;min-height:44px;display:grid;place-items:center}
    .retail-hero-slider__dots{display:flex;flex-wrap:wrap;justify-content:center;gap:.25rem;min-width:0}
    .retail-hero-slider__dots button{min-width:32px;min-height:44px}
    .retail-hero-slider__dots button::after{content:"";width:9px;height:9px;border-radius:50%;background:var(--lc-muted)}
    .retail-hero-slider__dots button.is-active::after{background:var(--lc-primary-dark);width:16px;border-radius:999px}
    .retail-hero-slider :is(a,button):focus-visible{outline:2px solid var(--lc-primary);outline-offset:2px}
    [dir="rtl"] .retail-hero-slider__nav i{transform:scaleX(-1)}
    @media(max-width:767.98px){
      .retail-hero-slide{grid-template-columns:1fr;padding:1rem;gap:.8rem}
      .retail-hero-slide__visual img{aspect-ratio:16/8;max-height:170px}
    }
    </style>
    @endpush

    @push('scripts')
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-retail-hero-slider]').forEach(function (slider) {
            const slides = Array.from(slider.querySelectorAll('[data-hero-slide]'));
            const dots = Array.from(slider.querySelectorAll('[data-hero-dot]'));
            const controls = slider.querySelector('[data-hero-controls]');
            const prev = slider.querySelector('[data-hero-prev]');
            const next = slider.querySelector('[data-hero-next]');
            if (slides.length <= 1 || !controls) return;
            let active = 0;
            function goTo(index) {
                active = (index + slides.length) % slides.length;
                slides.forEach(function (slide, i) {
                    slide.hidden = i !== active;
                    slide.setAttribute('aria-hidden', i === active ? 'false' : 'true');
                });
                dots.forEach(function (dot, i) {
                    dot.classList.toggle('is-active', i === active);
                    dot.setAttribute('aria-pressed', i === active ? 'true' : 'false');
                });
            }
            dots.forEach(function (dot) {
                dot.addEventListener('click', function () { goTo(Number(dot.dataset.heroDot)); });
            });
            if (prev) prev.addEventListener('click', function () { goTo(active - 1); });
            if (next) next.addEventListener('click', function () { goTo(active + 1); });
            goTo(0);
            controls.hidden = false;
        });
    });
    </script>
    @endpush
@endonce
