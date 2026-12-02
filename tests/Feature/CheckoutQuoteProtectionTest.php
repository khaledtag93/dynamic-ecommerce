<?php

namespace Tests\Feature;

use App\Models\CartItem;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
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
