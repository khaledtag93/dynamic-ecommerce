<?php

namespace Tests\Feature;

use App\Models\ImportJob;
use App\Models\ShippingMethod;
use App\Models\ShippingRate;
use App\Models\ShippingZone;
use App\Models\User;
use App\Models\WebsiteSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OperationalConfigurationDraftIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_rejected_shipping_drafts_are_isolated_and_corrected_rates_are_persisted(): void
    {
        $this->actingAs($this->createSuperAdmin())->withSession(['locale' => 'en']);
        $method = ShippingMethod::create(['code'=>'qa-method-a','name'=>'Saved Method A','type'=>'shipping','is_active'=>true,'sort_order'=>1]);
        $other = ShippingMethod::create(['code'=>'qa-method-b','name'=>'Saved Method B','type'=>'shipping','is_active'=>true,'sort_order'=>2]);
        $methods = route('admin.settings.shipping.methods');
        $this->from($methods)->put(route('admin.settings.shipping.methods.update', $method), [
            'name'=>'Attempted Method A','sort_order'=>0,'is_active'=>'0',
        ])->assertRedirect($methods)->assertSessionHasErrorsIn('shipping_method_'.$method->id, ['sort_order']);
        $page = $this->get($methods)->assertOk();
        $this->assertSame('Attempted Method A', $this->field($page->getContent(), 'shippingMethodName-'.$method->id)->getAttribute('value'));
        $this->assertSame('Saved Method B', $this->field($page->getContent(), 'shippingMethodName-'.$other->id)->getAttribute('value'));
        $this->assertFalse($this->field($page->getContent(), 'method-active-'.$method->id)->hasAttribute('checked'));
        $this->assertTrue($method->fresh()->is_active);
        $this->assertSame('Saved Method A', $method->fresh()->name);

        $zone = ShippingZone::create(['code'=>'QA-ZONE-A','name'=>'Saved Zone A','country_code'=>'EG','country_name'=>'Egypt','priority'=>100,'is_active'=>true]);
        $otherZone = ShippingZone::create(['code'=>'QA-ZONE-B','name'=>'Saved Zone B','country_code'=>'EG','country_name'=>'Egypt','priority'=>101,'is_active'=>true]);
        $zones = route('admin.settings.shipping.zones');
        $this->from($zones)->put(route('admin.settings.shipping.zones.update', $zone), [
            'code'=>'QA-ZONE-B','name'=>'Attempted Zone A','country_code'=>'EG','country_name'=>'Egypt','priority'=>100,'is_active'=>'0',
        ])->assertRedirect($zones)->assertSessionHasErrorsIn('shipping_zone_'.$zone->id, ['code']);
        $page = $this->get($zones)->assertOk();
        $this->assertSame('Attempted Zone A', $this->field($page->getContent(), 'shippingZoneName-'.$zone->id)->getAttribute('value'));
        $this->assertSame('Saved Zone B', $this->field($page->getContent(), 'shippingZoneName-'.$otherZone->id)->getAttribute('value'));
        $this->assertSame('', $this->field($page->getContent(), 'newShippingZoneName')->getAttribute('value'));
        $this->assertSame('Saved Zone A', $zone->fresh()->name);

        $rate = ShippingRate::create(['shipping_zone_id'=>$zone->id,'shipping_method_id'=>$method->id,'amount'=>50,'is_active'=>true]);
        $otherRate = ShippingRate::create(['shipping_zone_id'=>$zone->id,'shipping_method_id'=>$other->id,'amount'=>65,'is_active'=>true]);
        $rates = route('admin.settings.shipping.rates');
        $draft = ['shipping_zone_id'=>$zone->id,'shipping_method_id'=>$method->id,'amount'=>'75.00','free_shipping_threshold'=>'200.00','is_active'=>'0'];
        $this->from($rates)->post(route('admin.settings.shipping.rates.upsert'), $draft)
            ->assertRedirect($rates)->assertSessionHasErrorsIn('shipping_rate_'.$zone->id.'_'.$method->id, ['threshold_basis']);
        $page = $this->get($rates)->assertOk();
        $this->assertSame('75.00', $this->field($page->getContent(), 'shippingRateAmount-'.$zone->id.'-'.$method->id)->getAttribute('value'));
        $this->assertSame('65.00', $this->field($page->getContent(), 'shippingRateAmount-'.$zone->id.'-'.$other->id)->getAttribute('value'));
        $this->assertSame('50.00', $rate->fresh()->amount);
        $this->assertTrue($rate->fresh()->is_active);
        $this->post(route('admin.settings.shipping.rates.upsert'), $draft + ['threshold_basis'=>ShippingRate::BASIS_AFTER_DISCOUNTS])->assertSessionHasNoErrors();
        $this->assertSame('75.00', $rate->fresh()->amount);
        $this->assertFalse($rate->fresh()->is_active);
        $this->assertSame('65.00', $otherRate->fresh()->amount);

        $page = $this->get($rates.'?'.http_build_query(['quote_preview'=>'1','preview_method'=>$other->code,'preview_city'=>'Synthetic City','preview_country'=>'EG','preview_subtotal'=>'100','preview_discount'=>'200']))->assertOk();
        $this->assertSame('Synthetic City', $this->field($page->getContent(), 'preview-city')->getAttribute('value'));
        $this->assertSame('200', $this->field($page->getContent(), 'preview-discount')->getAttribute('value'));
        $page->assertDontSee('data-shipping-preview-result', false);
    }

    public function test_rejected_payment_settings_keep_draft_without_publishing_it(): void
    {
        $this->actingAs($this->createSuperAdmin())->withSession(['locale'=>'en']);
        WebsiteSetting::setValue('payment_cod_enabled', '1', 'payment');
        WebsiteSetting::setValue('payment_gateway_mode', 'sandbox', 'payment');
        $url = route('admin.settings.payments');
        $this->from($url)->put(route('admin.settings.payments.update'), [
            'payment_cod_enabled'=>'0','payment_online_enabled'=>'0','payment_bank_transfer_enabled'=>'0',
            'payment_gateway_mode'=>'live','payment_stock_reservation_minutes'=>0,
        ])->assertRedirect($url)->assertSessionHasErrors('payment_stock_reservation_minutes');
        $page = $this->get($url)->assertOk();
        $doc = new \DOMDocument();
        @$doc->loadHTML($page->getContent(), LIBXML_NONET);
        $xpath = new \DOMXPath($doc);
        $this->assertFalse($xpath->query('//input[@type="checkbox" and @name="payment_cod_enabled"]')->item(0)->hasAttribute('checked'));
        $this->assertSame('live', $xpath->query('//*[@id="paymentGatewayMode"]/option[@selected]')->item(0)->getAttribute('value'));
        $this->assertSame('1', (string) WebsiteSetting::getValue('payment_cod_enabled'));
        $this->assertSame('sandbox', WebsiteSetting::getValue('payment_gateway_mode'));
    }

    public function test_import_draft_is_metadata_only_and_requires_import_permission(): void
    {
        $owner = $this->createSuperAdmin();
        $this->actingAs($owner);
        $before = collect(['products','users','orders'])->mapWithKeys(fn ($table) => [$table=>DB::table($table)->count()])->all();
        $url = route('admin.imports.index');
        $count = ImportJob::count();
        $this->from($url)->post(route('admin.imports.store'), ['type'=>'products','column_mapping'=>'["invalid"]'])
            ->assertRedirect($url)->assertSessionHasErrors('column_mapping');
        $this->assertSame($count, ImportJob::count());
        $this->post(route('admin.imports.store'), ['type'=>'products','file_name'=>'synthetic.csv','column_mapping'=>'{"name":"Product Name"}'])->assertSessionHasNoErrors();
        $draft = ImportJob::latest('id')->firstOrFail();
        $this->assertSame('draft', $draft->status);
        $this->assertSame(['name'=>'Product Name'], $draft->column_mapping);
        $this->assertSame(0, (int) $draft->rows_processed);
        $this->assertSame($count+1, ImportJob::count());
        foreach ($before as $table=>$total) {
            $this->assertSame($total, DB::table($table)->count());
        }
        $unauthorized = User::factory()->create(['role_as'=>1]);
        $unauthorized->roles()->attach(\App\Models\Role::where('slug', 'cashier')->firstOrFail());
        $this->assertFalse($unauthorized->hasPermission('imports.manage'));
        $this->actingAs($unauthorized)->get($url)->assertForbidden();
        $this->post(route('admin.imports.store'), ['type'=>'products'])->assertForbidden();
        $this->assertSame($count+1, ImportJob::count());
    }

    private function field(string $html, string $id): \DOMElement
    {
        $doc = new \DOMDocument();
        @$doc->loadHTML($html, LIBXML_NONET);
        $field = (new \DOMXPath($doc))->query('//*[@id="'.$id.'"]')->item(0);
        $this->assertInstanceOf(\DOMElement::class, $field);
        return $field;
    }
}
