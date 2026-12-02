<?php

namespace Tests\Feature;

use App\Http\Livewire\Admin\Product\ProductForm;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Commerce\ProductRecommendationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class CoreCorrectnessPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_bundle_late_stock_failure_rolls_back_existing_cart_and_tracking(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $main = $this->product(5);
        $first = $this->product(5);
        $unavailable = $this->product(0);
        $this->link($main, $first);
        $this->link($main, $unavailable, 'addon');
        $this->actingAs($user)->postJson(route('cart.store', $main), ['quantity' => 1])->assertOk();
        CartItem::create([
            'user_id' => $other->id, 'product_id' => $main->id, 'product_name' => $main->name,
            'unit_price' => 50, 'quantity' => 2, 'meta' => ['product_slug' => $main->slug],
        ]);
        $before = $this->cartAndTrackingSnapshot();

        $this->from(route('frontend.products.show', $main->slug))
            ->post(route('cart.bundle.store', $main), [
                'quantity' => 2, 'bundle_product_ids' => [$first->id, $unavailable->id],
            ])->assertSessionHasErrors('cart')->assertSessionMissing('success');

        $this->assertSame($before, $this->cartAndTrackingSnapshot());
    }

    public function test_bundle_rejects_selected_inactive_product_without_any_cart_writes(): void
    {
        $main = $this->product(5);
        $inactive = $this->product(5, false);
        $this->link($main, $inactive);
        $this->actingAs(User::factory()->create());
        $before = $this->cartAndTrackingSnapshot();

        $this->post(route('cart.bundle.store', $main), [
            'quantity' => 1, 'bundle_product_ids' => [$inactive->id],
        ])->assertSessionHasErrors('cart')->assertSessionMissing('success');
        $this->assertSame($before, $this->cartAndTrackingSnapshot());
    }

    public function test_bundle_rejects_unlinked_and_disabled_relation_ids_without_cart_writes(): void
    {
        $main = $this->product(5);
        $unlinked = $this->product(5);
        $disabled = $this->product(5);
        $this->link($main, $disabled, 'bundle', false);
        $this->actingAs(User::factory()->create());
        $before = $this->cartAndTrackingSnapshot();

        foreach ([$unlinked->id, $disabled->id, $main->id, max($main->id, $unlinked->id, $disabled->id) + 100000] as $id) {
            $this->post(route('cart.bundle.store', $main), [
                'quantity' => 1, 'bundle_product_ids' => [$id],
            ])->assertSessionHasErrors('cart')->assertSessionMissing('success');
            $this->assertSame($before, $this->cartAndTrackingSnapshot());
        }
    }

    public function test_automatic_recommendations_remain_independent_not_selectable_bundle_items(): void
    {
        $main = $this->product(5);
        $automatic = $this->product(5, true, false, $main->category_id);
        $recommendations = app(ProductRecommendationService::class)->forProduct($main);
        $this->assertTrue($recommendations['bundleProducts']->isEmpty());
        $this->assertTrue($recommendations['addonProducts']->isEmpty());
        $this->assertTrue($recommendations['relatedProducts']->contains('id', $automatic->id));

        $this->get(route('frontend.products.show', $main->slug))
            ->assertOk()->assertSee($automatic->name)->assertDontSee('name="bundle_product_ids[]"', false);
    }

    public function test_configured_variant_recommendation_matches_the_sellable_variant_added_to_cart(): void
    {
        $main = $this->product(5);
        $extra = $this->product(0, true, true);
        $this->variant($extra, 0, 90, true);
        $sellable = $this->variant($extra, 4, 75, false);
        $this->link($main, $extra);
        $recommendations = app(ProductRecommendationService::class)->forProduct($main);
        $shown = $recommendations['bundleProducts']->firstWhere('id', $extra->id);
        $this->assertNotNull($shown);
        $this->actingAs(User::factory()->create())->post(route('cart.bundle.store', $main), [
            'quantity' => 2, 'bundle_product_ids' => [$extra->id],
        ])->assertSessionHasNoErrors();
        $anchor = CartItem::where('product_id', $main->id)->sole();
        $added = CartItem::where('product_id', $extra->id)->sole();
        $this->assertSame(2, (int) $anchor->quantity);
        $this->assertSame(1, (int) $added->quantity);
        $this->assertSame($sellable->id, (int) $added->product_variant_id);
        $this->assertSame((float) $added->unit_price, (float) $shown->current_price);
        $this->assertSame(175.0, (float) $anchor->line_total + (float) $added->line_total);
    }

    public function test_simple_cart_update_rejects_excess_without_changing_confirmed_quantity_or_price(): void
    {
        $main = $this->product(5);
        $this->actingAs(User::factory()->create())
            ->postJson(route('cart.store', $main), ['quantity' => 2])->assertOk();
        $item = CartItem::where('product_id', $main->id)->sole();
        $before = $this->cartAndTrackingSnapshot();
        $this->patchJson(route('cart.update', $item), ['quantity' => 6])
            ->assertUnprocessable()->assertJsonValidationErrors('cart');
        $this->assertSame($before, $this->cartAndTrackingSnapshot());

        $this->patchJson(route('cart.update', $item), ['quantity' => 5])
            ->assertOk()->assertJsonPath('item.quantity', 5)->assertJsonPath('cart.total', 250);
    }

    public function test_variant_add_rejects_new_line_and_existing_line_excess(): void
    {
        $main = $this->product(0, true, true);
        $variant = $this->variant($main, 4, 75, true);
        $this->actingAs(User::factory()->create());
        $before = $this->cartAndTrackingSnapshot();
        $this->postJson(route('cart.store', $main), ['quantity' => 5, 'variant_id' => $variant->id])
            ->assertUnprocessable()->assertJsonValidationErrors('cart');
        $this->assertSame($before, $this->cartAndTrackingSnapshot());
        $this->postJson(route('cart.store', $main), ['quantity' => 2, 'variant_id' => $variant->id])
            ->assertOk()->assertJsonPath('item.quantity', 2);
        $before = $this->cartAndTrackingSnapshot();
        $this->postJson(route('cart.store', $main), ['quantity' => 3, 'variant_id' => $variant->id])
            ->assertUnprocessable()->assertJsonValidationErrors('cart');
        $this->assertSame($before, $this->cartAndTrackingSnapshot());
        $this->postJson(route('cart.store', $main), ['quantity' => 2, 'variant_id' => $variant->id])
            ->assertOk()->assertJsonPath('item.quantity', 4);
    }

    public function test_variant_update_rejects_excess_in_arabic_and_preserves_cart(): void
    {
        $main = $this->product(0, true, true);
        $variant = $this->variant($main, 4, 75, true);
        $this->actingAs(User::factory()->create())->withSession(['locale' => 'ar'])
            ->postJson(route('cart.store', $main), ['quantity' => 2, 'variant_id' => $variant->id])->assertOk();
        $item = CartItem::where('product_id', $main->id)->sole();
        $before = $this->cartAndTrackingSnapshot();
        $response = $this->patchJson(route('cart.update', $item), ['quantity' => 5])
            ->assertUnprocessable()->assertJsonValidationErrors('cart');
        $message = $response->json('errors.cart.0');
        $this->assertMatchesRegularExpression('/[\x{0600}-\x{06FF}]/u', $message);
        $this->assertStringContainsString('4', $message);
        $this->assertSame($before, $this->cartAndTrackingSnapshot());
    }

    public function test_inactive_variant_form_state_matches_select_values_and_preserves_persistence(): void
    {
        $this->actingAs($this->createSuperAdmin());
        $product = $this->product(0, true, true);
        $active = $this->variant($product, 0, 50, true);
        $inactive = $this->variant($product, 0, 50, false, false);
        $form = Livewire::test(ProductForm::class, ['productId' => $product->id]);
        $this->assertSame('0', $form->get('variants')[1]['status']);
        $this->assertSame('1', $form->get('variants')[0]['status']);
        // The editor initially renders the first variant only; expand the
        // inactive variant through the same action used by its Expand button.
        $form->call('toggleVariant', 1)->assertSet('variantExpanded.1', true);
        $this->assertSame('0', $form->get('variants')[1]['status']);
        $this->assertMatchesRegularExpression('/wire:model="variants\.1\.status"[^>]*>\s*<option\s+value="1"\s*>[^<]*<\/option>\s*<option\s+value="0"\s+selected(?:="selected")?\s*>/s', $form->html());
        $form->call('save')->assertHasNoErrors();
        $this->assertTrue((bool) $active->fresh()->status);
        $this->assertFalse((bool) $inactive->fresh()->status);
    }

    public function test_variant_new_duplicate_and_bulk_paths_use_string_select_values(): void
    {
        $this->actingAs($this->createSuperAdmin());
        $form = Livewire::test(ProductForm::class)
            ->set('hasVariants', true)->set('base_price', '50.00');
        $form->call('addVariant');
        $rows = $form->get('variants');
        $index = count($rows) - 1;
        $this->assertSame('1', $rows[$index]['status']);
        $form->set('variants.'.$index.'.status', '0')->call('duplicateVariant', $index);
        $rows = $form->get('variants');
        $this->assertSame('0', $rows[count($rows) - 1]['status']);
        $form->set('variantBulk.status', '0')->call('applyBulkToVariants')->assertHasNoErrors();
        foreach ($form->get('variants') as $row) {
            $this->assertSame('0', $row['status']);
        }
        $form->set('variantBulk.status', '1')->call('applyBulkToVariants')->assertHasNoErrors();
        foreach ($form->get('variants') as $row) {
            $this->assertSame('1', $row['status']);
        }
    }

    public function test_bundle_anchor_only_and_selected_extras_keep_quantity_contract_and_other_cart(): void
    {
        $main = $this->product(5);
        $chosen = $this->product(5);
        $optional = $this->product(5);
        $this->link($main, $chosen);
        $this->link($main, $chosen, 'addon');
        $this->link($main, $optional, 'addon');
        $user = User::factory()->create();
        $other = User::factory()->create();
        $otherLine = CartItem::create([
            'user_id' => $other->id, 'product_id' => $main->id, 'product_name' => $main->name,
            'unit_price' => 50, 'quantity' => 2, 'meta' => ['product_slug' => $main->slug],
        ]);
        $recommendations = app(ProductRecommendationService::class)->forProduct($main);
        $this->assertSame([$chosen->id], $recommendations['bundleProducts']->pluck('id')->all());
        $this->assertSame([$optional->id], $recommendations['addonProducts']->pluck('id')->all());
        $this->actingAs($user)->post(route('cart.bundle.store', $main), ['quantity' => 1])
            ->assertSessionHasNoErrors()->assertSessionHas('success', __('Main product added to cart successfully.'));
        $this->post(route('cart.bundle.store', $main), ['quantity' => 2, 'bundle_product_ids' => [$chosen->id]])
            ->assertSessionHasNoErrors()->assertSessionHas('success', __('Bundle added to cart successfully.'));
        $this->assertDatabaseHas('cart_items', ['user_id' => $user->id, 'product_id' => $main->id, 'quantity' => 3]);
        $this->assertDatabaseHas('cart_items', ['user_id' => $user->id, 'product_id' => $chosen->id, 'quantity' => 1]);
        $this->assertDatabaseMissing('cart_items', ['user_id' => $user->id, 'product_id' => $optional->id]);
        $this->assertSame(2, (int) $otherLine->fresh()->quantity);
    }

    public function test_bundle_rejects_extra_at_cart_limit_and_duplicate_selection(): void
    {
        $main = $this->product(5);
        $extra = $this->product(2);
        $this->link($main, $extra);
        $this->actingAs(User::factory()->create())->postJson(route('cart.store', $extra), ['quantity' => 2])->assertOk();
        $before = $this->cartAndTrackingSnapshot();
        $this->post(route('cart.bundle.store', $main), ['quantity' => 1, 'bundle_product_ids' => [$extra->id]])
            ->assertSessionHasErrors('cart')->assertSessionMissing('success');
        $this->assertSame($before, $this->cartAndTrackingSnapshot());
        $this->post(route('cart.bundle.store', $main), ['quantity' => 1, 'bundle_product_ids' => [$extra->id, $extra->id]])
            ->assertSessionHasErrors('bundle_product_ids.0')->assertSessionMissing('success');
        $this->assertSame($before, $this->cartAndTrackingSnapshot());
    }

    public function test_bundle_rejects_variant_parent_without_sellable_variant(): void
    {
        $main = $this->product(5);
        $extra = $this->product(5, true, true);
        $this->variant($extra, 5, 75, true, false);
        $this->link($main, $extra);
        $this->actingAs(User::factory()->create());
        $this->assertTrue(app(ProductRecommendationService::class)->forProduct($main)['bundleProducts']->isEmpty());
        $before = $this->cartAndTrackingSnapshot();
        $this->post(route('cart.bundle.store', $main), ['quantity' => 1, 'bundle_product_ids' => [$extra->id]])
            ->assertSessionHasErrors('cart')->assertSessionMissing('success');
        $this->assertSame($before, $this->cartAndTrackingSnapshot());
    }

    public function test_guest_bundle_add_keeps_owned_cart_and_rejects_excess_form_add(): void
    {
        $main = $this->product(5);
        $extra = $this->product(5);
        $this->link($main, $extra);
        $other = User::factory()->create();
        $otherLine = CartItem::create([
            'user_id' => $other->id, 'product_id' => $main->id, 'product_name' => $main->name,
            'unit_price' => 50, 'quantity' => 2, 'meta' => ['product_slug' => $main->slug],
        ]);
        $this->withSession(['locale' => 'en']);
        $this->post(route('cart.bundle.store', $main), ['quantity' => 2, 'bundle_product_ids' => [$extra->id]])
            ->assertSessionHasNoErrors();
        $guestSession = session()->getId();
        $this->withCookie(config('session.cookie'), $guestSession);
        $this->assertDatabaseHas('cart_items', ['session_id' => $guestSession, 'user_id' => null, 'product_id' => $main->id, 'quantity' => 2]);
        $this->assertDatabaseHas('cart_items', ['session_id' => $guestSession, 'user_id' => null, 'product_id' => $extra->id, 'quantity' => 1]);
        $this->assertSame(2, (int) $otherLine->fresh()->quantity);
        $before = $this->cartAndTrackingSnapshot();
        $this->from(route('frontend.products.show', $main->slug))
            ->post(route('cart.store', $main), ['quantity' => 4])
            ->assertSessionHasErrors(['cart' => 'Requested quantity exceeds available stock (5).']);
        $this->assertSame($before, $this->cartAndTrackingSnapshot());
    }

    public function test_generated_variants_use_string_status_and_explicit_status_changes_persist(): void
    {
        $this->actingAs($this->createSuperAdmin());
        $attribute = \App\Models\ProductAttribute::create(['name' => 'Core size', 'type' => 'select']);
        $form = Livewire::test(ProductForm::class)
            ->set('hasVariants', true)->set('base_price', '50.00')
            ->set('variantGenerator', [['attribute_id' => $attribute->id, 'values' => 'Small, Large']])
            ->call('generateVariants')->assertHasNoErrors();
        $generated = collect($form->get('variants'))->filter(fn ($row) => !empty($row['attributes'][0]['value']));
        $this->assertCount(2, $generated);
        foreach ($generated as $row) {
            $this->assertSame('1', $row['status']);
        }

        $product = $this->product(0, true, true);
        $active = $this->variant($product, 0, 50, true);
        $inactive = $this->variant($product, 0, 50, false, false);
        Livewire::test(ProductForm::class, ['productId' => $product->id])
            ->set('variants.1.status', '1')->call('save')->assertHasNoErrors();
        $this->assertTrue((bool) $inactive->fresh()->status);
        $this->assertTrue((bool) $active->fresh()->status);
        Livewire::test(ProductForm::class, ['productId' => $product->id])
            ->set('variants.1.status', '0')->call('save')->assertHasNoErrors();
        $this->assertFalse((bool) $inactive->fresh()->status);
    }

    private function cartAndTrackingSnapshot(): array
    {
        $snapshot = [];
        foreach (['cart_items', 'user_behaviors', 'analytics_events', 'orders', 'payments', 'inventory_movements', 'inventory_lots'] as $table) {
            $snapshot[$table] = DB::table($table)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        }
        return $snapshot;
    }

    private function product(int $quantity, bool $active = true, bool $variants = false, ?int $categoryId = null): Product
    {
        $suffix = Str::lower(Str::random(10));
        $categoryId ??= Category::create([
            'name' => 'Core '.$suffix, 'slug' => 'core-'.$suffix, 'status' => false,
            'description' => 'Synthetic', 'meta_title' => 'Core', 'meta_keyword' => 'core', 'meta_description' => 'Synthetic',
        ])->id;
        return Product::create([
            'name' => 'Core product '.$suffix, 'slug' => 'core-product-'.$suffix, 'category_id' => $categoryId,
            'base_price' => 50, 'quantity' => $quantity, 'status' => $active, 'has_variants' => $variants,
            'stock_status' => 'in_stock',
        ]);
    }

    private function variant(Product $product, int $stock, int $price, bool $default, bool $active = true): ProductVariant
    {
        return ProductVariant::create([
            'product_id' => $product->id, 'sku' => 'CORE-'.Str::upper(Str::random(10)),
            'price' => $price, 'stock' => $stock, 'status' => $active, 'is_default' => $default,
        ]);
    }

    private function link(Product $main, Product $extra, string $type = 'bundle', bool $active = true): void
    {
        DB::table('product_related')->insert([
            'product_id' => $main->id, 'related_product_id' => $extra->id,
            'relation_type' => $type, 'sort_order' => 0, 'is_active' => $active,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
