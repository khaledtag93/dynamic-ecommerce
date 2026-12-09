<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Support\DevelopmentAppKey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

final class CommercialDeliveryReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_commercial_delivery_keeps_hidden_categories_out_of_shared_navigation(): void
    {
        $hidden = Category::query()->create([
            'name' => 'Private preparation category', 'slug' => 'private-preparation-category', 'status' => 1,
            'description' => 'Synthetic', 'meta_title' => 'Synthetic', 'meta_keyword' => 'Synthetic', 'meta_description' => 'Synthetic',
        ]);
        foreach (['en', 'ar'] as $locale) {
            $this->withSession(['locale' => $locale])->get(route('frontend.home'))->assertOk()
                ->assertDontSee('Private preparation category')
                ->assertDontSee(route('category.products', $hidden->id));
        }
        $this->get(route('category.products', $hidden->id))->assertNotFound();

        $visible = Category::query()->create([
            'name' => 'Public launch category', 'slug' => 'public-launch-category', 'status' => 0,
            'description' => 'Synthetic', 'meta_title' => 'Synthetic', 'meta_keyword' => 'Synthetic', 'meta_description' => 'Synthetic',
        ]);
        $this->withSession(['locale' => 'en'])->get(route('frontend.home'))->assertOk()
            ->assertSee('Public launch category')
            ->assertSee(route('category.products', $visible->id))
            ->assertDontSee('Private preparation category');
        $this->assertDatabaseHas('categories', ['id' => $hidden->id, 'status' => 1]);
    }

    public function test_commercial_delivery_preserves_existing_keys_and_refuses_unsafe_generation(): void
    {
        $raw = str_repeat('a', 32);
        $encoded = 'base64:'.base64_encode(str_repeat('b', 32));
        $this->assertFalse(DevelopmentAppKey::needsGeneration("APP_ENV=local\nAPP_KEY=$raw\n"));
        $this->assertFalse(DevelopmentAppKey::needsGeneration("APP_ENV=local\nAPP_KEY=\"$encoded\"\n", $encoded));
        $this->assertTrue(DevelopmentAppKey::needsGeneration("APP_ENV=local\r\nAPP_KEY=\r\n"));
        foreach ([
            ["APP_ENV=production\nAPP_KEY=\n", null, null],
            ["APP_ENV=local\nAPP_KEY=\n", null, 'staging'],
            ["APP_ENV=local\n", null, null],
            ["APP_ENV=local\nAPP_KEY=broken\n", null, null],
            ["APP_ENV=local\nAPP_KEY=\nAPP_KEY=$raw\n", null, null],
            ["APP_ENV=local\nAPP_KEY=\n", $raw, null],
            ["APP_ENV=local\nAPP_KEY=$raw\n", $encoded, null],
        ] as [$contents, $key, $environment]) {
            try {
                DevelopmentAppKey::needsGeneration($contents, $key, $environment);
                $this->fail('Unsafe configuration must refuse setup.');
            } catch (RuntimeException $exception) {
                $this->assertNotSame('', $exception->getMessage());
            }
        }
    }
}
