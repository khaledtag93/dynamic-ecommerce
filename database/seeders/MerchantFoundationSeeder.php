<?php

namespace Database\Seeders;

use App\Models\WebsiteSetting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Explicit, offline clean-install qualification only. Never run as part of
 * migrations, the default demo seeder, an upgrade or a deployed environment.
 */
final class MerchantFoundationSeeder extends Seeder
{
    public function run(): void
    {
        $connection = DB::connection();
        $database = $connection->getDatabaseName();
        $host = $connection->getConfig('host');
        $loopback = in_array($host, ['127.0.0.1', 'localhost'], true);
        // The existing isolated CI uses a disposable Docker MySQL bridge.
        // Only the exact testing DB may use that private bridge address.
        $dockerBridge = is_string($host) && preg_match('/^172\.(1[6-9]|2[0-9]|3[01])\.\d{1,3}\.\d{1,3}$/D', $host)
            && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4);
        $allowed = (app()->environment('testing') && $database === 'dynamic_test' && ($loopback || $dockerBridge))
            || (app()->environment('local') && $loopback && preg_match('/^flowra_install_[a-z0-9_]+$/D', $database));
        if (! $allowed || $connection->getDriverName() !== 'mysql'
            || $connection->selectOne('SELECT DATABASE() AS db')->db !== $database) {
            throw new RuntimeException('Merchant foundation requires an isolated local MySQL clean-install database.');
        }

        // Exclusive offline provisioning is required. No delete/truncate,
        // seed replay, account creation, role assignment or data import.
        $connection->transaction(function () use ($connection): void {
            foreach ([
                'website_settings', 'users', 'categories', 'brands', 'products',
                'orders', 'cart_items', 'payments', 'purchases', 'inventory_movements',
                'shipping_zones', 'shipping_rates', 'import_jobs',
            ] as $table) {
                if ($connection->table($table)->exists()) {
                    throw new RuntimeException('Merchant foundation refused: existing data in '.$table.'.');
                }
            }

            // Shipping methods are inserted by the existing schema migration.
            // Refuse a non-pristine method set rather than rewriting custom data.
            $methods = $connection->table('shipping_methods')->orderBy('code')->get();
            if ($methods->pluck('code')->all() !== ['express_shipping', 'standard_shipping', 'store_pickup']
                || $methods->contains(fn ($method) => ! (bool) $method->is_active
                    || $method->notes !== null
                    || $method->eta_min_days !== null
                    || $method->eta_max_days !== null)) {
                throw new RuntimeException('Merchant foundation refused: shipping configuration is not pristine.');
            }

            $settings = [
                'project_name'=>'Flowra',
                'store_name'=>'New Store',
                'store_name_en'=>'New Store',
                'store_name_ar'=>'متجر جديد',
                'logo_path'=>'branding/flowra-neutral.svg',
                'admin_logo_path'=>'branding/flowra-neutral.svg',
                'favicon_path'=>'branding/flowra-neutral.svg',
                'default_locale'=>'ar',
                'show_home_hero'=>'0',
                'show_home_promo_banners'=>'0',
                'show_home_promo_banner'=>'0',
                'promo_banner_1_active'=>'0',
                'promo_banner_2_active'=>'0',
                'promo_banner_3_active'=>'0',
                'show_home_trust_blocks'=>'0',
                'footer_show_trust'=>'0',
                'footer_show_experience_note'=>'0',
                'contact_show_map'=>'0',
                'payment_cod_enabled'=>'0',
                'payment_bank_transfer_enabled'=>'0',
                'payment_online_enabled'=>'0',
                'whatsapp_enabled'=>'0',
                'whatsapp_queue_enabled'=>'0',
                'notification_channel_email_enabled'=>'0',
                'notification_channel_whatsapp_enabled'=>'0',
                'notification_channel_sms_enabled'=>'0',
                'notification_channel_database_enabled'=>'1',
            ];

            foreach ($settings as $key => $value) {
                // Unique key also prevents accidental overwrite on repeat.
                WebsiteSetting::query()->create(['key'=>$key, 'value'=>$value, 'group'=>'branding', 'type'=>'string']);
            }
            $connection->table('shipping_methods')->whereIn('code', $methods->pluck('code'))
                ->update(['is_active'=>false, 'updated_at'=>now()]);
        });
    }
}
