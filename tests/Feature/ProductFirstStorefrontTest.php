<?php

namespace Tests\Feature;

use App\Models\WebsiteSetting;
use App\Services\Commerce\StoreSettingsService;
use App\Support\HomepageSectionBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductFirstStorefrontTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_order_prioritizes_products_and_persisted_order_is_unchanged(): void
    {
        WebsiteSetting::query()->where('key', 'homepage_sections_order')->delete();
        $settings = app(StoreSettingsService::class)->all();
        $this->assertSame(implode(',', HomepageSectionBuilder::DEFAULT_ORDER), $settings['homepage_sections_order']);
        $this->get(route('frontend.home'))->assertOk()->assertSeeInOrder(['id="hero"', 'id="featured-products"', 'id="latest-products"', 'id="promo-banners"'], false);

        $saved = 'trust_blocks,latest_products,hero,promo_banners,featured_products';
        WebsiteSetting::setValue('homepage_sections_order', $saved, 'branding');
        $this->get(route('frontend.home'))->assertOk()->assertSeeInOrder(['id="trust-blocks"', 'id="latest-products"', 'id="hero"', 'id="promo-banners"', 'id="featured-products"'], false);
        $this->assertSame($saved, WebsiteSetting::getValue('homepage_sections_order'));
    }

    public function test_campaign_content_has_one_placement_and_manual_hero_remains_available_without_campaign_section(): void
    {
        WebsiteSetting::setValue('promo_banner_1_title_en', 'Unique campaign qualification', 'branding');
        WebsiteSetting::setValue('promo_banner_1_active', '1', 'branding');
        WebsiteSetting::setValue('show_home_promo_banners', '1', 'branding');
        $html = $this->withSession(['locale' => 'en'])->get(route('frontend.home'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'data-hero-slide aria-hidden='));
        $this->assertStringContainsString('id="promo-banners"', $html);
        $this->assertStringContainsString('Unique campaign qualification', $html);
        WebsiteSetting::setValue('show_home_promo_banners', '0', 'branding');
        $html = $this->get(route('frontend.home'))->assertOk()->getContent();
        $this->assertGreaterThan(1, substr_count($html, 'data-hero-slide aria-hidden='));
        $this->assertStringNotContainsString('id="promo-banners"', $html);
        $this->assertStringContainsString('Unique campaign qualification', $html);
    }

    public function test_legacy_promo_does_not_create_duplicate_modern_fallback(): void
    {
        foreach (range(1,3) as $i) WebsiteSetting::setValue("promo_banner_{$i}_active", '0', 'branding');
        WebsiteSetting::setValue('show_home_promo_banner', '1', 'branding');
        WebsiteSetting::setValue('show_home_promo_banners', '1', 'branding');
        $this->get(route('frontend.home'))->assertOk()->assertSee('id="promo-banner"', false)->assertDontSee('id="promo-banners"', false);
    }

    public function test_search_has_one_query_control_and_preserves_filter_values(): void
    {
        foreach (['en','ar'] as $locale) {
            $this->withSession(['locale' => $locale])->get(route('frontend.search', ['q'=>'lamp','availability'=>'in_stock','offer'=>'on_sale','sort'=>'price_low_high']))
                ->assertOk()->assertSee('id="catalogSearch"', false)->assertSee('data-live-search data-storefront-search', false)
                ->assertSee('class="storefront-search-options"', false)->assertSee('value="in_stock" selected', false)
                ->assertDontSee('class="retail-search retail-search--mobile d-xl-none"', false);
        }
    }
}
