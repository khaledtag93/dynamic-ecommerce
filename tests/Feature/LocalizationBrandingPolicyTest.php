<?php

namespace Tests\Feature;

use App\Mail\OrderUpdateMail;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\WebsiteSetting;
use App\Services\Commerce\OrderNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class LocalizationBrandingPolicyTest extends TestCase
{
    use RefreshDatabase;

    private const INVALID_AR = "\u{628}\u{64a}\u{627}\u{646}\u{627}\u{62a} \u{62a}\u{633}\u{62c}\u{64a}\u{644} \u{627}\u{644}\u{62f}\u{62e}\u{648}\u{644} \u{63a}\u{64a}\u{631} \u{635}\u{62d}\u{64a}\u{62d}\u{629}.";
    private const OPTION_AR = "\u{62e}\u{64a}\u{627}\u{631} \u{627}\u{644}\u{645}\u{646}\u{62a}\u{62c} \u{627}\u{644}\u{645}\u{62d}\u{62f}\u{62f} \u{644}\u{645} \u{64a}\u{639}\u{62f} \u{645}\u{62a}\u{627}\u{62d}\u{64b}\u{627}.";
    private const PRODUCT_AR = "\u{647}\u{630}\u{627} \u{627}\u{644}\u{645}\u{646}\u{62a}\u{62c} \u{63a}\u{64a}\u{631} \u{645}\u{62a}\u{627}\u{62d} \u{644}\u{644}\u{634}\u{631}\u{627}\u{621} \u{62d}\u{627}\u{644}\u{64a}\u{64b}\u{627}.";
    private const CUSTOMER_AR = "\u{62a}\u{645} \u{62a}\u{633}\u{62c}\u{64a}\u{644} \u{627}\u{644}\u{62f}\u{62e}\u{648}\u{644} \u{628}\u{646}\u{62c}\u{627}\u{62d}.";
    private const ADMIN_AR = "\u{645}\u{631}\u{62d}\u{628}\u{64b}\u{627} \u{628}\u{639}\u{648}\u{62f}\u{62a}\u{643} \u{625}\u{644}\u{649} \u{644}\u{648}\u{62d}\u{629} \u{627}\u{644}\u{625}\u{62f}\u{627}\u{631}\u{629}.";
    private const STORE_EN = 'Synthetic Retail Identity';
    private const STORE_AR = "\u{645}\u{62a}\u{62c}\u{631} \u{62a}\u{62c}\u{631}\u{64a}\u{628}\u{64a} \u{644}\u{644}\u{647}\u{648}\u{64a}\u{629}";
    private const PROJECT = 'Synthetic Project Identity';
    private const APP = 'Synthetic Internal App';

    public function test_arabic_login_rejection_is_localized_and_neutral_for_known_and_unknown_accounts(): void
    {
        $this->assertNeutralLoginFailure('ar', self::INVALID_AR);
    }

    public function test_english_login_rejection_remains_neutral_for_known_and_unknown_accounts(): void
    {
        $this->assertNeutralLoginFailure('en', 'These credentials do not match our records.');
    }

    public function test_arabic_login_throttle_is_localized_and_still_blocks_correct_password(): void
    {
        $this->assertThrottle('ar', "\u{645}\u{62d}\u{627}\u{648}\u{644}\u{627}\u{62a} \u{62a}\u{633}\u{62c}\u{64a}\u{644} \u{62f}\u{62e}\u{648}\u{644} \u{643}\u{62b}\u{64a}\u{631}\u{629}");
    }

    public function test_english_login_throttle_remains_enforced(): void
    {
        $this->assertThrottle('en', 'Too many login attempts.');
    }

    public function test_arabic_customer_login_success_is_localized(): void
    {
        $this->assertLoginSuccess('ar', false, self::CUSTOMER_AR);
    }

    public function test_arabic_admin_login_success_is_localized(): void
    {
        $this->assertLoginSuccess('ar', true, self::ADMIN_AR);
    }

    public function test_english_customer_login_success_is_preserved(): void
    {
        $this->assertLoginSuccess('en', false, 'Logged in successfully.');
    }

    public function test_english_admin_login_success_is_preserved(): void
    {
        $this->assertLoginSuccess('en', true, 'Welcome back to the admin dashboard.');
    }

    public function test_arabic_inactive_variant_add_update_and_bundle_reject_without_cart_mutation(): void
    {
        $this->assertInactiveVariantFeedback('ar', self::OPTION_AR);
    }

    public function test_english_inactive_variant_rejection_preserves_existing_behavior(): void
    {
        $this->assertInactiveVariantFeedback('en', 'The selected product option is no longer available.');
    }

    public function test_arabic_disabled_product_add_is_localized_and_rejected(): void
    {
        $product = $this->product(false);
        $this->actingAs(User::factory()->create())->withSession(['locale' => 'ar']);
        $before = $this->snapshot();
        $this->postJson(route('cart.store', $product), ['quantity' => 1])
            ->assertUnprocessable()->assertJsonPath('errors.cart.0', self::PRODUCT_AR);
        $this->assertSame($before, $this->snapshot());
        $this->withSession(['locale' => 'en'])
            ->postJson(route('cart.store', $product), ['quantity' => 1])
            ->assertUnprocessable()->assertJsonPath('errors.cart.0', 'This product is not currently available for purchase.');
        $this->assertSame($before, $this->snapshot());
    }

    public function test_storefront_shell_uses_localized_store_identity_not_project_identity(): void
    {
        $this->configureDistinctIdentities();

        foreach (['en', 'ar', 'en'] as $locale) {
            $store = $locale === 'ar' ? self::STORE_AR : self::STORE_EN;
            $response = $this->withSession(['locale' => $locale])->get(route('login'))->assertOk();
            $response->assertSee('aria-label="'.e($store).'"', false);
            $response->assertSee('<strong>'.e($store).'</strong>', false);
            $response->assertSee(' | '.e($store).'</title>', false);
            $response->assertSee('<h5 class="fw-bold mb-2">'.e($store).'</h5>', false);
            $response->assertSee('dir="'.($locale === 'ar' ? 'rtl' : 'ltr').'"', false);
            $response->assertDontSee('aria-label="'.self::PROJECT.'"', false);
        }
        $this->assertSame(self::APP, config('app.name'));
    }

    public function test_legacy_seeded_names_do_not_override_custom_merchant_store_name(): void
    {
        config(['app.name' => self::APP]);
        WebsiteSetting::setValue('project_name', self::PROJECT, 'branding');
        WebsiteSetting::setValue('store_name', self::STORE_EN, 'branding');
        WebsiteSetting::setValue('store_name_en', 'Tag Market Place', 'branding');
        WebsiteSetting::setValue('store_name_ar', "\u{62a}\u{627}\u{62c} \u{645}\u{627}\u{631}\u{643}\u{62a} \u{628}\u{644}\u{64a}\u{633}", 'branding');

        foreach (['en', 'ar'] as $locale) {
            $response = $this->withSession(['locale' => $locale])->get(route('login'))->assertOk();
            $response->assertSee('aria-label="'.self::STORE_EN.'"', false);
            $response->assertSee(' | '.self::STORE_EN.'</title>', false);
        }

        $settings = app(\App\Services\Commerce\StoreSettingsService::class)->all();
        $this->assertSame(self::STORE_EN, $settings['store_name']);
        $this->assertSame(self::STORE_EN, $settings['customer_store_names']['en']);
        $this->assertSame(self::STORE_EN, $settings['customer_store_names']['ar']);
        $this->assertSame(self::STORE_EN, WebsiteSetting::getValue('store_name'));
        $this->assertSame('Tag Market Place', WebsiteSetting::getValue('store_name_en'));
    }

    public function test_admin_default_layout_title_uses_project_identity(): void
    {
        $this->configureDistinctIdentities();
        $this->actingAs($this->createSuperAdmin())->withSession(['locale' => 'en'])
            ->get(route('admin.dashboard'))->assertOk();

        $html = view('layouts.admin')->render();
        $this->assertStringContainsString('<title>'.self::PROJECT.' Admin</title>', $html);
        $this->assertStringNotContainsString('<title>'.self::APP.' Admin</title>', $html);
        $this->assertSame(self::APP, config('app.name'));
    }

    public function test_order_update_email_uses_localized_store_identity_without_changing_order_link(): void
    {
        $this->configureDistinctIdentities();
        $order = new Order([
            'order_number' => 'UX-MAIL-001',
            'customer_name' => 'Test Customer', 'customer_email' => 'test@example.test',
            'status' => Order::STATUS_PROCESSING, 'delivery_status' => Order::DELIVERY_STATUS_PREPARING,
            'payment_status' => Order::PAYMENT_STATUS_UNPAID, 'grand_total' => '150.50', 'currency' => 'EGP',
        ]);
        $order->id = 501;

        foreach (['en' => self::STORE_EN, 'ar' => self::STORE_AR] as $locale => $store) {
            app()->setLocale($locale);
            $html = (new OrderUpdateMail($order, OrderNotificationService::EVENT_STATUS_UPDATED,
                'Order updated', 'Shipment <ready> & confirmed'))->render();
            $this->assertStringContainsString(e($store), $html);
            $this->assertStringNotContainsString(self::APP, $html);
            $this->assertStringNotContainsString(self::PROJECT, $html);
            $this->assertStringContainsString('href="'.e(route('orders.show', $order)).'"', $html);
            $this->assertStringContainsString('Shipment &lt;ready&gt; &amp; confirmed', $html);
            $this->assertStringContainsString('150.50 EGP', $html);
        }
        $this->assertSame(self::APP, config('app.name'));
    }

    private function assertNeutralLoginFailure(string $locale, string $expected): void
    {
        $user = User::factory()->create();
        $this->withSession(['locale' => $locale])->get(route('login'))->assertOk();
        $guestId = session()->getId();

        foreach ([$user->email, 'missing-'.Str::random(10).'@example.test'] as $email) {
            $this->withCookie(config('session.cookie'), $guestId)
                ->post(route('login'), ['email' => $email, 'password' => 'incorrect-password'])
                ->assertRedirect()->assertSessionHasErrors(['email' => $expected]);
            $this->assertGuest();
            $this->assertSame($guestId, session()->getId());
        }
    }

    private function assertThrottle(string $locale, string $expectedPrefix): void
    {
        $user = User::factory()->create();
        $this->withSession(['locale' => $locale])->get(route('login'))->assertOk();
        $guestId = session()->getId();
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->withCookie(config('session.cookie'), $guestId)
                ->post(route('login'), ['email' => $user->email, 'password' => 'incorrect-password'])
                ->assertRedirect()->assertSessionHasErrors('email');
            $this->assertGuest();
        }
        $this->withCookie(config('session.cookie'), $guestId)
            ->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect()->assertSessionHasErrors('email');
        $this->assertGuest();
        $message = session('errors')->first('email');
        $this->assertStringContainsString($expectedPrefix, $message);
        $this->assertMatchesRegularExpression('/[0-9]+/', $message);
        $this->assertStringNotContainsString(':seconds', $message);
    }

    private function assertLoginSuccess(string $locale, bool $admin, string $expected): void
    {
        $user = $admin ? $this->createSuperAdmin() : User::factory()->create(['role_as' => 0]);
        $this->withSession(['locale' => $locale])->get(route('login'))->assertOk();
        $guestId = session()->getId();
        $this->withCookie(config('session.cookie'), $guestId)
            ->post(route('login'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route($admin ? 'admin.dashboard' : 'frontend.home'))
            ->assertSessionHasNoErrors()->assertSessionHas('success', $expected);
        $this->assertAuthenticatedAs($user);
        $this->assertNotSame($guestId, session()->getId());
    }

    private function assertInactiveVariantFeedback(string $locale, string $expected): void
    {
        $product = $this->product(true, true);
        $variant = ProductVariant::create([
            'product_id' => $product->id, 'sku' => 'UX-'.Str::upper(Str::random(10)),
            'price' => 75, 'stock' => 4, 'status' => true, 'is_default' => true,
        ]);
        $this->actingAs(User::factory()->create())->withSession(['locale' => $locale])
            ->postJson(route('cart.store', $product), ['quantity' => 2, 'variant_id' => $variant->id])->assertOk();
        $item = CartItem::where('product_id', $product->id)->sole();
        $variant->update(['status' => false]);
        $before = $this->snapshot();
        $this->postJson(route('cart.store', $product), ['quantity' => 1, 'variant_id' => $variant->id])
            ->assertUnprocessable()->assertJsonPath('errors.cart.0', $expected);
        $this->assertSame($before, $this->snapshot());
        $this->patchJson(route('cart.update', $item), ['quantity' => 3])
            ->assertUnprocessable()->assertJsonPath('errors.cart.0', $expected);
        $this->assertSame($before, $this->snapshot());
        $this->post(route('cart.bundle.store', $product), ['quantity' => 1, 'variant_id' => $variant->id])
            ->assertSessionHasErrors(['cart' => $expected])->assertSessionMissing('success');
        $this->assertSame($before, $this->snapshot());
    }

    private function product(bool $active, bool $variants = false): Product
    {
        $suffix = Str::lower(Str::random(10));
        $category = Category::create([
            'name' => 'UX '.$suffix, 'slug' => 'ux-'.$suffix, 'status' => false,
            'description' => 'Synthetic', 'meta_title' => 'UX', 'meta_keyword' => 'ux', 'meta_description' => 'Synthetic',
        ]);
        return Product::create([
            'name' => 'UX product '.$suffix, 'slug' => 'ux-product-'.$suffix, 'category_id' => $category->id,
            'base_price' => 50, 'quantity' => $variants ? 0 : 5, 'status' => $active,
            'has_variants' => $variants, 'stock_status' => 'in_stock',
        ]);
    }

    private function snapshot(): array
    {
        $snapshot = [];
        foreach (['cart_items', 'user_behaviors', 'analytics_events', 'orders', 'payments', 'inventory_movements', 'inventory_lots'] as $table) {
            $snapshot[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }
        return $snapshot;
    }

    private function configureDistinctIdentities(): void
    {
        config(['app.name' => self::APP]);
        foreach (['project_name' => self::PROJECT, 'store_name' => self::STORE_EN,
            'store_name_en' => self::STORE_EN, 'store_name_ar' => self::STORE_AR] as $key => $value) {
            WebsiteSetting::setValue($key, $value, 'branding');
        }
    }
}
