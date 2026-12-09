<?php

namespace Tests\Feature;

use App\Models\WebsiteSetting;
use App\Services\Commerce\PaymentService;
use App\Services\Commerce\ShippingService;
use App\Services\Commerce\StoreSettingsService;
use App\Services\Channels\WhatsApp\Support\WhatsAppConfig;
use Database\Seeders\MerchantFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

final class MerchantFoundationInstallationTest extends TestCase
{
    use RefreshDatabase;

    public function test_clean_merchant_foundation_has_no_demo_data_or_active_payment_shipping_configuration_and_refuses_replay(): void
    {
        $this->seed(MerchantFoundationSeeder::class);
        $settings = app(StoreSettingsService::class)->all(false);
        $this->assertSame('Flowra', $settings['project_name']);
        $this->assertSame('New Store', $settings['customer_store_names']['en']);
        $this->assertSame('متجر جديد', $settings['customer_store_names']['ar']);
        $this->assertFileExists(public_path('branding/flowra-neutral.svg'));
        $this->assertSame([], app(PaymentService::class)->paymentOptionsForCheckout());
        $this->assertSame([], app(ShippingService::class)->methodOptions());
        $this->assertFalse(app(WhatsAppConfig::class)->enabled());
        foreach (['notification_channel_email_enabled','notification_channel_whatsapp_enabled','notification_channel_sms_enabled','show_home_promo_banners','show_home_promo_banner','show_home_hero'] as $key) {
            $this->assertSame('0', $settings[$key]);
        }
        $this->assertSame('1', $settings['notification_channel_database_enabled']);
        foreach (['users','products','categories','brands','orders','payments','purchases','import_jobs'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        $this->withSession(['locale'=>'en'])->get(route('frontend.home'))->assertOk()
            ->assertSee('New Store')->assertDontSee('Tag Market Place')->assertDontSee('id="promo-banners"',false);
        $this->withSession(['locale'=>'ar'])->get(route('frontend.home'))->assertOk()->assertSee('متجر جديد');
        $this->assertDatabaseCount('orders',0);

        WebsiteSetting::setValue('store_name','Existing Merchant','branding');
        $before = DB::table('website_settings')->orderBy('id')->get()->toArray();
        try {
            $this->seed(MerchantFoundationSeeder::class);
            $this->fail('Replay must refuse existing configuration.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('existing data in website_settings', $e->getMessage());
        }
        $this->assertEquals($before, DB::table('website_settings')->orderBy('id')->get()->toArray());
        $this->assertSame('Existing Merchant', WebsiteSetting::getValue('store_name'));
    }
}
