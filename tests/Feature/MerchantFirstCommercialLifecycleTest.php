<?php

namespace Tests\Feature;

use App\Http\Livewire\Admin\Product\ProductForm;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Purchase;
use App\Models\ShippingMethod;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Commerce\StoreSettingsService;
use Database\Seeders\MerchantFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

final class MerchantFirstCommercialLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_merchant_can_configure_bilingual_identity_receive_stock_and_complete_first_pickup_sale(): void
    {
        Http::preventStrayRequests();
        Notification::fake();
        $this->seed(MerchantFoundationSeeder::class);
        $this->artisan('merchant:provision-first-owner')
            ->expectsConfirmation('Confirm exclusive offline clean database; no web server or workers running.', 'yes')
            ->expectsQuestion('Owner name','Synthetic owner')
            ->expectsQuestion('Owner email','owner@example.invalid')
            ->expectsQuestion('Owner password (at least 16 characters)','Synthetic-Password-123')
            ->expectsQuestion('Repeat owner password','Synthetic-Password-123')->assertSuccessful();
        $owner = User::query()->sole();
        $this->actingAs($owner)->withSession(['locale'=>'en']);
        $this->get(route('admin.settings.branding'))->assertOk()->assertSee('name="store_name_ar"',false)->assertSee('name="store_name_en"',false);
        $base = ['project_name'=>'Flowra','store_name'=>'QA Cedar Shop','default_locale'=>'en',
            'logo_path'=>'branding/flowra-neutral.svg','show_home_latest_products'=>1];
        $this->put(route('admin.settings.branding.update'),$base)->assertSessionHas('success');
        $this->assertSame(['en'=>'QA Cedar Shop','ar'=>'QA Cedar Shop'],app(StoreSettingsService::class)->all(false)['customer_store_names']);
        $this->put(route('admin.settings.branding.update'),$base+['store_name_en'=>'QA Cedar Store','store_name_ar'=>'متجر الأرز التجريبي'])->assertSessionHas('success');
        $this->get(route('frontend.home'))->assertOk()->assertSee('QA Cedar Store')->assertDontSee('New Store');
        $this->withSession(['locale'=>'ar'])->get(route('frontend.home'))->assertOk()->assertSee('متجر الأرز التجريبي')->assertDontSee('متجر جديد');
        $this->withSession(['locale'=>'en']);
        $this->post(route('admin.categories.store'),[
            'name'=>'QA Cedar category','slug'=>'qa-cedar-category','description'=>'Synthetic','meta_title'=>'QA','meta_description'=>'QA','meta_keyword'=>'QA',
        ])->assertSessionHasNoErrors();
        $category=Category::query()->sole();
        Livewire::test(ProductForm::class)->set('name','QA Cedar item')->set('category_id',$category->id)
            ->set('base_price','100.00')->set('quantity',0)->set('stock_status','out_of_stock')
            ->set('status',1)->set('is_featured',0)->call('save')->assertHasNoErrors()->assertSet('saveErrorMessage','');
        $product=Product::query()->sole();
        $this->post(route('admin.suppliers.store'),['name'=>'QA Cedar supplier','is_active'=>1])->assertSessionHas('success');
        $supplier=Supplier::query()->sole();
        $this->post(route('admin.purchases.store'),['supplier_id'=>$supplier->id,'items'=>[[
            'product_id'=>$product->id,'quantity'=>5,'unit_cost'=>'40.00',
        ]]])->assertSessionHas('success');
        $purchase=Purchase::query()->sole();
        $this->post(route('admin.purchases.receive',$purchase))->assertSessionHas('success');
        $this->assertSame(5,(int)$product->fresh()->quantity);
        $this->put(route('admin.settings.payments.update'),['payment_cod_enabled'=>1,'payment_stock_reservation_minutes'=>30])->assertSessionHas('success');
        $pickup=ShippingMethod::where('code',Order::DELIVERY_METHOD_PICKUP)->firstOrFail();
        $this->put(route('admin.settings.shipping.methods.update',$pickup),['name'=>'Store pickup','name_ar'=>'استلام من المتجر','is_active'=>1,'sort_order'=>1,'eta_min_days'=>0,'eta_max_days'=>1])->assertSessionHas('success');
        $customer=User::factory()->create(['role_as'=>0]);
        $this->actingAs($customer)->get(route('frontend.products.show',$product->slug))->assertOk()->assertSee('QA Cedar item');
        $this->postJson(route('cart.store',$product),['quantity'=>2])->assertOk()->assertJsonPath('item.quantity',2);
        $data=['customer_name'=>$customer->name,'customer_email'=>$customer->email,'customer_phone'=>'01000000000',
            'shipping_address_line_1'=>'Synthetic street','shipping_city'=>'Cairo','shipping_country'=>'Egypt','billing_same_as_shipping'=>'1',
            'payment_method'=>Order::PAYMENT_METHOD_COD,'delivery_method'=>Order::DELIVERY_METHOD_PICKUP];
        $quote=$this->postJson(route('checkout.shipping-quote'),array_intersect_key($data,array_flip(['delivery_method','shipping_city','shipping_country'])))
            ->assertOk()->assertJsonPath('breakdown.total_cents',20000)->json('quote_reference');
        $this->withCookie(config('session.cookie'),session()->getId());
        $this->post(route('checkout.store'),$data+['quote_reference'=>$quote])->assertSessionHasNoErrors();
        $order=$customer->orders()->sole();
        $this->assertSame('200.00',$order->grand_total);
        $this->assertSame(3,(int)$product->fresh()->quantity);
        $this->actingAs($owner)->patch(route('admin.orders.update-status',$order),['status'=>Order::STATUS_PROCESSING])->assertSessionHas('success');
        $this->patch(route('admin.deliveries.update',$order),['delivery_status'=>Order::DELIVERY_STATUS_PREPARING])->assertSessionHas('success');
        $this->patch(route('admin.deliveries.update',$order),['delivery_status'=>Order::DELIVERY_STATUS_DELIVERED])->assertSessionHas('success');
        $this->assertSame(Order::STATUS_COMPLETED,$order->fresh()->status);
        $this->assertSame(Order::PAYMENT_STATUS_PAID,$order->fresh()->payment_status);
        $this->assertSame('200.00',$order->payments()->sole()->amount);
        $this->actingAs($customer)->get(route('orders.receipt',$order))->assertOk()->assertSee($order->order_number);
        $this->assertDatabaseCount('orders',1);
        $this->assertDatabaseCount('cart_items',0);
        $this->assertSame(3,(int)$product->fresh()->quantity);
        Http::assertNothingSent();
    }
}
