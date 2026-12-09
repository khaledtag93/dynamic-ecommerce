<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Models\WebsiteSetting;
use App\Services\Auth\AuthorizationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MerchantControlCenterTest extends TestCase
{
    use RefreshDatabase;

    private function viewer(array $grants, string $slug): User
    {
        app(AuthorizationService::class)->syncDefaults();
        $role = Role::query()->create(['name'=>$slug,'slug'=>$slug,'is_system'=>false]);
        $role->permissions()->sync(Permission::query()->whereIn('slug',$grants)->pluck('id'));
        $user = User::factory()->create(['role_as'=>1]);
        $user->roles()->attach($role->id);
        return $user;
    }

    public function test_merchant_sample_sale_uses_catalog_stock_shipping_and_checkout_options_without_writes(): void
    {
        $category = \App\Models\Category::create(['name'=>'Sample sale','slug'=>'sample-sale-category','status'=>false,'description'=>'Synthetic','meta_title'=>'Synthetic','meta_keyword'=>'Synthetic','meta_description'=>'Synthetic']);
        $product = \App\Models\Product::create(['name'=>'Sample sale item','slug'=>'sample-sale-item','category_id'=>$category->id,'base_price'=>100,'quantity'=>5,'has_variants'=>false,'status'=>true]);
        \App\Models\ShippingMethod::query()->update(['is_active'=>false]);
        $method = \App\Models\ShippingMethod::create(['code'=>'qa-sale-pickup','name'=>'Sample pickup','type'=>'pickup','is_active'=>true,'sort_order'=>1]);
        WebsiteSetting::setValue('payment_cod_enabled','1','payment');
        WebsiteSetting::setValue('payment_online_enabled','0','payment');
        WebsiteSetting::setValue('legal_privacy_body','<p>Synthetic review only</p>','content');
        WebsiteSetting::setValue('paymob_api_key','SECRET_SAMPLE_SALE_NEVER_RENDER','payment');
        $before = WebsiteSetting::query()->orderBy('id')->get()->toArray();
        $url = route('admin.settings.control');
        $input = ['review_product'=>$product->id,'review_delivery'=>$method->code,'review_payment'=>\App\Models\Order::PAYMENT_METHOD_COD,'review_run'=>'1'];
        $this->actingAs($this->createSuperAdmin())->withSession(['locale'=>'en']);
        $response = $this->get(route('admin.settings.control',$input))->assertOk()
            ->assertSee('data-sale-review-result',false)->assertSee('Sample sale item')->assertSee('100.00')->assertSee('0.00')
            ->assertDontSee('SECRET_SAMPLE_SALE_NEVER_RENDER');
        $result = $response->viewData('saleReview')['result'];
        $this->assertSame(5,$result['stock']);
        $this->assertSame('100.00',$result['price']);
        $this->assertSame('0.00',$result['shipping']);
        $this->assertTrue($response->viewData('saleReview')['policies']['privacy']['ar']);
        $this->get(route('admin.settings.control',array_replace($input,['review_payment'=>\App\Models\Order::PAYMENT_METHOD_ONLINE])))
            ->assertOk()->assertSee('data-sale-review-errors',false)->assertDontSee('data-sale-review-result',false);
        $shipping = \App\Models\ShippingMethod::create(['code'=>'qa-sale-ship','name'=>'Sample delivery','type'=>'shipping','is_active'=>true,'sort_order'=>2]);
        $zone = \App\Models\ShippingZone::create(['code'=>'QA-SALE-ZONE','name'=>'Sample zone','country_code'=>'EG','country_name'=>'Egypt','is_active'=>true,'priority'=>1]);
        $zone->cities()->create(['country_code'=>'EG','name'=>'QA City','normalized_name'=>'qa city']);
        \App\Models\ShippingRate::create(['shipping_method_id'=>$shipping->id,'shipping_zone_id'=>$zone->id,'amount'=>'25.00','is_active'=>true,'threshold_basis'=>'subtotal_before_discounts']);
        $shipInput = array_replace($input,['review_delivery'=>$shipping->code,'review_city'=>'QA City','review_country'=>'EG']);
        $this->get(route('admin.settings.control',$shipInput))->assertOk()
            ->assertViewHas('saleReview',fn ($review) => $review['result']['shipping']==='25.00');
        $this->get(route('admin.settings.control',array_replace($shipInput,['review_city'=>'Unknown QA City'])))->assertOk()
            ->assertSee('data-sale-review-errors',false)->assertDontSee('data-sale-review-result',false);
        $variantProduct = \App\Models\Product::create(['name'=>'Sample variants','slug'=>'sample-sale-variants','category_id'=>$category->id,'base_price'=>50,'quantity'=>20,'has_variants'=>true,'status'=>true]);
        $variant = $variantProduct->variants()->create(['sku'=>'QA-SALE-VARIANT','price'=>80,'stock'=>4,'status'=>true]);
        $variantInput = array_replace($input,['review_product'=>$variantProduct->id,'review_variant'=>$variant->id]);
        $this->get(route('admin.settings.control',$variantInput))->assertOk()
            ->assertViewHas('saleReview',fn ($review) => $review['result']['price']==='80.00' && $review['result']['stock']===4);
        $this->get(route('admin.settings.control',array_replace($input,['review_variant'=>$variant->id])))->assertOk()
            ->assertSee('data-sale-review-errors',false)->assertDontSee('data-sale-review-result',false);
        $this->withSession(['locale'=>'ar'])->get(route('admin.settings.control',$variantInput))->assertOk()
            ->assertSee('جهّز أول عملية بيع')->assertSee('data-sale-review-result',false);
        $this->withSession(['locale'=>'en']);
        $product->update(['quantity'=>0]);
        $this->get(route('admin.settings.control',$input))->assertOk()->assertSee('data-sale-review-errors',false)->assertDontSee('data-sale-review-result',false);
        $this->assertSame($before,WebsiteSetting::query()->orderBy('id')->get()->toArray());
        $this->assertDatabaseCount('cart_items',0);
        $this->assertDatabaseCount('orders',0);
        $this->assertDatabaseCount('payments',0);
        $this->actingAs($this->viewer(['settings.manage'],'sample-sale-settings-only'))->get($url)->assertOk()
            ->assertDontSee('data-merchant-sale-review',false)->assertDontSee('data-onboarding-operation',false);
        $this->get(route('admin.settings.control',$input))->assertForbidden();
    }

    public function test_control_center_respects_existing_permission_boundaries(): void
    {
        $url = route('admin.settings.control');
        $this->get($url)->assertRedirect();
        $this->actingAs(User::factory()->create(['role_as'=>0]))->get($url)->assertRedirect('/');
        $this->actingAs($this->viewer(['dashboard.view'], 'mcc-denied'))->get($url)->assertForbidden();
        $payments = $this->viewer(['payments.settings'], 'mcc-payments');
        $this->actingAs($payments)->get($url)->assertOk()
            ->assertSee('data-control-card="payments"', false)
            ->assertDontSee('data-control-card="branding"', false)
            ->assertDontSee('data-control-card="deploy"', false)
            ->assertDontSee('data-control-card="whatsapp"', false);
        $this->get(route('admin.settings.branding'))->assertForbidden();
        $settings = $this->viewer(['settings.manage'], 'mcc-settings');
        $this->actingAs($settings)->get($url)->assertOk()
            ->assertSee('data-control-card="branding"', false)
            ->assertSee('data-control-card="shipping"', false)
            ->assertDontSee('data-control-card="payments"', false)
            ->assertDontSee('data-control-card="deploy"', false);
        $this->get(route('admin.settings.payments'))->assertForbidden();
        $this->actingAs($this->viewer(['permissions.manage'], 'mcc-permissions'))->get($url)->assertOk()
            ->assertSee('data-control-card="permissions"', false)
            ->assertDontSee('data-control-card="payments"', false);
    }

    public function test_status_projection_is_read_only_and_uses_existing_values(): void
    {
        WebsiteSetting::setValue('show_home_hero','0','branding');
        WebsiteSetting::setValue('payment_gateway_mode','sandbox','payment');
        WebsiteSetting::setValue('paymob_api_key','SECRET_MCC_NEVER_RENDER','payment');
        $before=WebsiteSetting::query()->orderBy('id')->get()->toArray();
        $this->actingAs($this->createSuperAdmin())->withSession(['locale'=>'en'])->get(route('admin.settings.control'))
            ->assertOk()->assertSee('Merchant Control Center')->assertSee('Gateway mode: Sandbox')
            ->assertSee('Provider readiness not verified.')->assertDontSee('SECRET_MCC_NEVER_RENDER')
            ->assertSee(route('admin.settings.branding',['section'=>'homepage']),false);
        $response=$this->get(route('admin.settings.control'));
        $this->assertFalse($response->viewData('cards')['branding']['flags'][0]['enabled']);
        $this->assertSame($before,WebsiteSetting::query()->orderBy('id')->get()->toArray());
        $this->withSession(['locale'=>'ar'])->get(route('admin.settings.control'))->assertOk()
            ->assertSee('مركز تحكم التاجر')->assertSee('الاستحقاق التجاري');
    }

    public function test_shipping_summary_distinguishes_pickup_and_configured_active_rates(): void
    {
        \App\Models\ShippingMethod::query()->update(['is_active'=>false]);
        $method = \App\Models\ShippingMethod::create(['code'=>'qa-ship','name'=>'QA Shipping','type'=>'shipping','is_active'=>true,'sort_order'=>1]);
        \App\Models\ShippingMethod::create(['code'=>'qa-pickup','name'=>'QA Pickup','type'=>'pickup','is_active'=>true,'sort_order'=>2]);
        $zone = \App\Models\ShippingZone::create(['code'=>'QA-ZONE','name'=>'QA Zone','country_code'=>'EG','country_name'=>'Egypt','is_active'=>true,'priority'=>1]);
        \App\Models\ShippingRate::create(['shipping_method_id'=>$method->id,'shipping_zone_id'=>$zone->id,'amount'=>'25.00','is_active'=>true,'threshold_basis'=>'subtotal_before_discounts']);
        $this->actingAs($this->createSuperAdmin())->withSession(['locale'=>'en']);
        $this->get(route('admin.settings.control'))->assertOk()->assertSee('Active pickup methods: 1.')->assertSee('cities: 0.');
        $zone->cities()->create(['country_code'=>'EG','name'=>'QA City','normalized_name'=>'qa city']);
        $this->get(route('admin.settings.control'))->assertOk()->assertSee('cities: 1.');
        $method->update(['is_active'=>false]);
        $this->get(route('admin.settings.control'))->assertOk()->assertSee('cities: 0.');
    }

    public function test_existing_editors_have_shared_navigation_and_deep_link_contract(): void
    {
        $this->actingAs($this->createSuperAdmin());
        foreach ([['admin.settings.branding','homepage'],['admin.settings.content','footer'],['admin.settings.payments','methods']] as [$route,$section]) {
            $this->get(route($route,['section'=>$section]))->assertOk()
                ->assertSee('data-merchant-workspace-nav',false)
                ->assertSee('data-admin-section-history="true"',false)
                ->assertSee('data-admin-section-panel="'.$section.'"',false);
        }
        $this->get(route('admin.settings.shipping.methods'))->assertOk()->assertSee('data-merchant-workspace-nav',false);
    }
}
