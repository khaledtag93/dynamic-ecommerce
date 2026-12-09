<?php

namespace Tests\Feature;

use App\Models\CartItem;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PromotionRule;
use App\Models\ShippingMethod;
use App\Models\ShippingRate;
use App\Models\ShippingZone;
use App\Models\ShippingZoneCity;
use App\Models\User;
use App\Services\Commerce\CouponService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

class CheckoutQuoteProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Notification::fake();
    }

    public function test_changed_price_requires_new_quote_and_confirmed_price_is_persisted(): void
    {
        [$user, $product, $cart] = $this->fixture();
        $data = $this->payload($user);
        $old = $this->quote($data);
        $this->assertSame(10000, $old['breakdown']['total_cents']);
        $product->update(['base_price' => 60]);
        $this->reject($data, $old['quote_reference'], $product, $cart);
        $new = $this->quote($data);
        $this->assertSame(12000, $new['breakdown']['total_cents']);
        $this->assertSame(6000, $new['breakdown']['lines'][0]['unit_cents']);
        $this->post(route('checkout.store'), $data + ['quote_reference' => $new['quote_reference']])->assertSessionHasNoErrors();
        $order = $user->orders()->sole();
        $this->assertSame('120.00', $order->grand_total);
        $this->assertSame('60.00', $order->items()->sole()->unit_price);
        $this->assertSame('120.00', $order->payments()->sole()->amount);
        $product->update(['base_price' => 30]);
        $this->assertSame('120.00', $order->fresh()->grand_total);
        $this->assertSame('60.00', $order->items()->sole()->unit_price);
    }

    public function test_missing_tampered_wrong_destination_and_expired_quotes_are_denied(): void
    {
        [$user, $product, $cart] = $this->fixture();
        $data = $this->payload($user);
        $quote = $this->quote($data)['quote_reference'];
        $this->reject($data, null, $product, $cart);
        $this->reject($data, 'invalid-'.$quote, $product, $cart);
        $this->reject(array_replace($data, ['shipping_city' => 'Alexandria']), $quote, $product, $cart);
        $this->travel(11)->minutes();
        try {
            $this->reject($data, $quote, $product, $cart);
        } finally {
            $this->travelBack();
        }
    }

    public function test_other_session_and_changed_cart_cannot_submit_an_old_quote(): void
    {
        [$user, $product, $cart] = $this->fixture();
        $data = $this->payload($user);
        $old = $this->quote($data)['quote_reference'];
        session()->regenerate(true);
        $this->withCookie(config('session.cookie'), session()->getId());
        $this->reject($data, $old, $product, $cart);
        $new = $this->quote($data)['quote_reference'];
        $cart->update(['quantity' => 3]);
        $this->reject($data, $new, $product, $cart);
    }

    public function test_changed_coupon_promotion_and_shipping_require_reconfirmation(): void
    {
        [$user, $product, $cart] = $this->fixture();
        $method = ShippingMethod::query()->where('code', Order::DELIVERY_METHOD_STANDARD)->firstOrFail();
        $method->update(['is_active' => true]);
        $zone = ShippingZone::create(['code' => 'QUOTE-CAIRO', 'name' => 'Quote Cairo', 'country_code' => 'EG',
            'country_name' => 'Egypt', 'priority' => 1, 'is_active' => true]);
        ShippingZoneCity::create(['shipping_zone_id' => $zone->id, 'country_code' => 'EG', 'name' => 'Cairo', 'normalized_name' => 'cairo']);
        $rate = ShippingRate::create(['shipping_zone_id' => $zone->id, 'shipping_method_id' => $method->id, 'amount' => 10, 'is_active' => true]);
        $coupon = Coupon::create(['name' => 'Quote coupon', 'code' => 'QUOTE10', 'type' => Coupon::TYPE_FIXED,
            'value' => 10, 'used_count' => 0, 'is_active' => true]);
        $promotion = PromotionRule::create(['name' => 'Quote promotion', 'type' => PromotionRule::TYPE_ORDER_FIXED,
            'discount_value' => 5, 'priority' => 1, 'is_active' => true]);
        $this->withSession([CouponService::SESSION_KEY => $coupon->code]);
        $this->withCookie(config('session.cookie'), session()->getId());
        $data = array_replace($this->payload($user), ['delivery_method' => $method->code]);
        $old = $this->quote($data);
        $this->assertSame(9500, $old['breakdown']['total_cents']);
        $coupon->update(['value' => 7]);
        $this->reject($data, $old['quote_reference'], $product, $cart);
        $old = $this->quote($data);
        $promotion->update(['discount_value' => 3]);
        $this->reject($data, $old['quote_reference'], $product, $cart);
        $old = $this->quote($data);
        $rate->update(['amount' => 20]);
        $this->reject($data, $old['quote_reference'], $product, $cart);
        $this->assertSame(0, (int) $coupon->fresh()->used_count);
        $fresh = $this->quote($data);
        $this->assertSame(11000, $fresh['breakdown']['total_cents']);
        $this->post(route('checkout.store'), $data + ['quote_reference' => $fresh['quote_reference']])->assertSessionHasNoErrors();
        $this->assertSame('110.00', $user->orders()->sole()->grand_total);
        $this->assertSame(1, (int) $coupon->fresh()->used_count);
    }

    public function test_checkout_rejects_stale_catalog_option_and_allows_explicit_valid_selection(): void
    {
        [$user, $product, $cart] = $this->fixture();
        $data = $this->payload($user);
        $original = $this->quote($data);
        $variant = ProductVariant::create([
            'product_id'=>$product->id,'sku'=>'QA-OPTION-'.Str::random(8),
            'price'=>60,'cost_price'=>20,'stock'=>3,'status'=>true,'is_default'=>true,
        ]);
        $this->postJson(route('cart.store',$product),['variant_id'=>$variant->id,'quantity'=>1])
            ->assertUnprocessable()->assertJsonValidationErrors('cart');
        $product->update(['has_variants'=>true]);
        $this->patchJson(route('cart.update',$cart),['quantity'=>3])->assertUnprocessable()->assertJsonValidationErrors('cart');
        $this->postJson(route('checkout.shipping-quote'),array_intersect_key($data,array_flip(['delivery_method','shipping_city','shipping_country'])))
            ->assertUnprocessable()->assertJsonValidationErrors('cart');
        $this->post(route('checkout.store'),$data+['quote_reference'=>$original['quote_reference']])
            ->assertRedirect(route('cart.index'))->assertSessionHasErrors('cart');
        $this->assertSame(2,(int)$cart->fresh()->quantity);
        $this->assertDatabaseCount('orders',0);
        $this->assertDatabaseCount('payments',0);
        $this->assertDatabaseCount('inventory_movements',0);
        $this->assertSame(5,(int)$product->fresh()->quantity);
        $this->delete(route('cart.destroy',$cart))->assertRedirect();
        $this->postJson(route('cart.store',$product),['variant_id'=>$variant->id,'quantity'=>1])
            ->assertOk()->assertJsonPath('item.variant_id',$variant->id);
        $valid = $this->quote($data);
        $this->assertSame(6000,$valid['breakdown']['total_cents']);
        $product->update(['has_variants'=>false]);
        $this->postJson(route('checkout.shipping-quote'),array_intersect_key($data,array_flip(['delivery_method','shipping_city','shipping_country'])))
            ->assertUnprocessable()->assertJsonValidationErrors('cart');
        $this->assertDatabaseCount('cart_items',1);
        $this->assertSame(3,(int)$variant->fresh()->stock);
        Http::assertNothingSent();
    }

    public function test_checkout_quote_rejects_insufficient_stock_without_consuming_cart_or_payment(): void
    {
        [$user, $product, $cart] = $this->fixture();
        $data = $this->payload($user);
        $old = $this->quote($data);
        $product->update(['quantity'=>1]);
        $this->get(route('checkout.index'))->assertRedirect(route('cart.index'))->assertSessionHasErrors('cart');
        $this->postJson(route('checkout.shipping-quote'),array_intersect_key($data,array_flip(['delivery_method','shipping_city','shipping_country'])))
            ->assertUnprocessable()->assertJsonValidationErrors('cart');
        $this->post(route('checkout.store'),$data+['quote_reference'=>$old['quote_reference']])
            ->assertRedirect(route('cart.index'))->assertSessionHasErrors('cart');
        $this->assertDatabaseCount('orders',0);
        $this->assertDatabaseCount('payments',0);
        $this->assertDatabaseCount('inventory_movements',0);
        $this->assertSame(1,(int)$product->fresh()->quantity);
        $this->assertSame(2,(int)$cart->fresh()->quantity);
        $product->update(['quantity'=>5]);
        $fresh = $this->quote($data);
        $this->assertSame(10000,$fresh['breakdown']['total_cents']);
        Http::assertNothingSent();
    }

    public function test_checkout_requires_reconfirmation_when_delivery_estimate_changes_without_price_change(): void
    {
        [$user, $product, $cart] = $this->fixture();
        $data = $this->payload($user);
        $method = ShippingMethod::where('code',Order::DELIVERY_METHOD_PICKUP)->firstOrFail();
        $method->update(['eta_min_days'=>1,'eta_max_days'=>2]);
        $old = $this->quote($data);
        $method->update(['eta_min_days'=>3,'eta_max_days'=>4]);
        $this->reject($data,$old['quote_reference'],$product,$cart);
        $fresh = $this->quote($data);
        $this->assertSame($old['breakdown']['total_cents'],$fresh['breakdown']['total_cents']);
        $this->post(route('checkout.store'),$data+['quote_reference'=>$fresh['quote_reference']])->assertSessionHasNoErrors();
        $order = $user->orders()->sole();
        $this->assertSame('100.00',$order->grand_total);
        $this->assertSame(4,(int)data_get($order->shipping_snapshot,'eta_max_days'));
        $this->assertSame(3,(int)$product->fresh()->quantity);
        $this->assertSame('100.00',$order->payments()->sole()->amount);
        Http::assertNothingSent();
    }

    public function test_storefront_option_price_and_cart_revisit_match_confirmed_order(): void
    {
        [$user, $product, $cart] = $this->fixture();
        $cart->delete();
        $product->update(['has_variants' => true, 'base_price' => 50, 'sale_price' => 40]);
        $variants = [];
        foreach ([
            ['OPTION-DEFAULT', 60, null, 0, true],
            ['OPTION-SALE', 100, 80, 4, false],
            ['OPTION-REGULAR', 120, null, 3, false],
        ] as $index => [$sku, $price, $sale, $stock, $default]) {
            $variants[] = ProductVariant::create([
                'product_id' => $product->id, 'sku' => $sku, 'price' => $price,
                'sale_price' => $sale, 'cost_price' => 20, 'stock' => $stock,
                'status' => true, 'is_default' => $default, 'sort_order' => $index,
            ]);
        }
        [$soldOut, $sale, $regular] = $variants;
        $url = route('frontend.products.show', $product->slug);
        $revisit = route('frontend.products.show', ['product' => $product->slug, 'variant_id' => $regular->id]);
        $this->withSession(['locale' => 'en']);
        $this->get(route('frontend.search', ['q' => $product->name]))->assertOk()
            ->assertSee('data-choose-product-option', false)->assertSee('EGP 80.00')->assertSee('OPTION-SALE');
        $page = $this->get($url)->assertOk();
        $dom = new \DOMDocument();
        @$dom->loadHTML($page->getContent(), LIBXML_NONET);
        $xpath = new \DOMXPath($dom);
        $selected = $xpath->query('//*[@id="productVariantSelect"]/option[@selected]')->item(0);
        $this->assertSame((string) $sale->id, $selected->getAttribute('value'));
        $this->assertSame('20', $selected->getAttribute('data-discount-percent'));
        $this->assertStringContainsString('EGP 80.00', $xpath->query('//*[@id="productMainPrice"]')->item(0)->textContent);
        $this->assertStringContainsString('EGP 100.00', $xpath->query('//*[@id="productOriginalPrice"]')->item(0)->textContent);
        $this->get($revisit)->assertOk()->assertSee('EGP 120.00')->assertSee('id="productDiscountDetails" class="d-none"', false);
        $this->postJson(route('cart.store', $product), ['variant_id' => $regular->id, 'quantity' => 1])
            ->assertOk()->assertJsonPath('item.variant_id', $regular->id)->assertJsonPath('item.line_total', 120);
        $this->get(route('cart.index'))->assertOk()->assertSee($revisit)->assertSee('OPTION-REGULAR')->assertSee('120.00');
        $data = $this->payload($user);
        $quote = $this->quote($data);
        $this->assertSame(12000, $quote['breakdown']['total_cents']);
        $this->post(route('checkout.store'), $data + ['quote_reference' => $quote['quote_reference']])->assertSessionHasNoErrors();
        $order = $user->orders()->sole();
        $this->assertSame('120.00', $order->grand_total);
        $this->assertSame('120.00', $order->payments()->sole()->amount);
        $this->assertSame((int) $regular->id, (int) $order->items()->sole()->product_variant_id);
        $this->assertSame('120.00', $order->items()->sole()->unit_price);
        $this->get(route('orders.show', $order))->assertOk()->assertSee('OPTION-REGULAR')->assertSee('120.00');
        $this->get(route('orders.success', $order))->assertOk()->assertSee('120.00');
        $this->assertDatabaseCount('orders', 1);
        $this->assertDatabaseCount('cart_items', 0);
        $this->assertSame(0, (int) $soldOut->fresh()->stock);
        $this->assertSame(4, (int) $sale->fresh()->stock);
        Http::assertNothingSent();
    }

    private function fixture(): array
    {
        $user = User::factory()->create();
        $suffix = Str::lower(Str::random(10));
        $category = Category::create(['name' => 'Quote test', 'slug' => 'quote-'.$suffix, 'description' => 'Synthetic',
            'meta_title' => 'Quote', 'meta_keyword' => 'Quote', 'meta_description' => 'Quote', 'status' => true]);
        $product = Product::create(['name' => 'Quote product', 'slug' => 'quote-product-'.$suffix, 'category_id' => $category->id,
            'base_price' => 50, 'cost_price' => 20, 'quantity' => 5, 'status' => true, 'has_variants' => false]);
        $cart = CartItem::create(['user_id' => $user->id, 'product_id' => $product->id, 'product_name' => $product->name,
            'unit_price' => 50, 'quantity' => 2, 'meta' => ['product_slug' => $product->slug]]);
        $this->actingAs($user);
        return [$user, $product, $cart];
    }

    private function payload(User $user): array
    {
        return ['customer_name' => 'Quote synthetic', 'customer_email' => $user->email, 'customer_phone' => '01000000000',
            'shipping_address_line_1' => 'Synthetic street', 'shipping_city' => 'Cairo', 'shipping_country' => 'Egypt',
            'billing_same_as_shipping' => '1', 'payment_method' => Order::PAYMENT_METHOD_COD,
            'delivery_method' => Order::DELIVERY_METHOD_PICKUP];
    }

    private function quote(array $data): array
    {
        $response = $this->postJson(route('checkout.shipping-quote'), array_intersect_key($data, array_flip(['delivery_method', 'shipping_city', 'shipping_country'])))
            ->assertOk()->assertJsonStructure(['quote_reference', 'breakdown' => ['lines', 'total_cents']]);
        $this->withCookie(config('session.cookie'), session()->getId());

        return $response->json();
    }

    private function reject(array $data, ?string $quote, Product $product, CartItem $cart): void
    {
        $this->post(route('checkout.store'), $data + ['quote_reference' => $quote])
            ->assertRedirect(route('checkout.index'))->assertSessionHasErrors('quote_reference');
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('order_items', 0);
        $this->assertDatabaseCount('payments', 0);
        $this->assertDatabaseCount('inventory_movements', 0);
        $this->assertSame(5, (int) $product->fresh()->quantity);
        $this->assertDatabaseHas('cart_items', ['id' => $cart->id, 'quantity' => $cart->quantity, 'unit_price' => '50.00']);
        Http::assertNothingSent();
    }
}
