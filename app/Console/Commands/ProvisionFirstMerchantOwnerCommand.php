<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Services\Auth\AccountIdentityLifecycle;
use App\Services\Auth\AuthorizationService;
use App\Services\Commerce\AdminActivityLogService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Throwable;

final class ProvisionFirstMerchantOwnerCommand extends Command
{
    protected $signature = 'merchant:provision-first-owner';
    protected $description = 'Provision the first owner in an exclusive offline clean merchant qualification database only.';

    public function handle(AuthorizationService $authorization, AdminActivityLogService $audit): int
    {
        try {
            $connection = DB::connection();
            $database = $connection->getDatabaseName();
            $host = $connection->getConfig('host');
            $loopback = in_array($host, ['127.0.0.1', 'localhost'], true);
            $bridge = is_string($host) && preg_match('/^172\.(1[6-9]|2[0-9]|3[01])\.\d{1,3}\.\d{1,3}$/D', $host)
                && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4);
            $allowed = (app()->environment('testing') && config('app.env') === 'testing' && $database === 'dynamic_test' && ($loopback || $bridge))
                || (app()->environment('local') && config('app.env') === 'local' && $loopback && preg_match('/^flowra_install_[a-z0-9_]+$/D', $database));
            if (! $allowed || $connection->getDriverName() !== 'mysql'
                || config('outbound.live_email') !== false || config('outbound.live_whatsapp') !== false
                || config('outbound.qas_mailtrap.enabled')
                || $connection->selectOne('SELECT DATABASE() AS db')->db !== $database) {
                throw new RuntimeException('Unsafe provisioning target.');
            }
            // No credential arguments, environment variable secrets or default password.
            if (! $this->input->isInteractive() || ! $this->confirm('Confirm exclusive offline clean database; no web server or workers running.')) {
                return self::FAILURE;
            }
            $name = trim((string) $this->ask('Owner name'));
            $email = trim((string) $this->ask('Owner email'));
            $password = $this->secret('Owner password (at least 16 characters)', false);
            $confirmation = $this->secret('Repeat owner password', false);
            if (! is_string($password) || $password !== $confirmation
                || strlen($password) < 16 || strlen($password) > 72
                || validator(['name'=>$name,'email'=>$email], ['name'=>'required|string|max:255','email'=>'required|email|max:255'])->fails()) {
                throw new RuntimeException('Invalid owner details.');
            }
            $connection->transaction(function () use ($connection, $name, $email, $password, $authorization, $audit): void {
                // Serialize concurrent invocations on the existing foundation row.
                $foundation = $connection->table('website_settings')->where('key','project_name')->lockForUpdate()->first();
                if (! $foundation || $foundation->value !== 'Flowra') {
                    throw new RuntimeException('Missing clean foundation.');
                }
                $required = [
                    'store_name'=>'New Store', 'logo_path'=>'branding/flowra-neutral.svg',
                    'payment_cod_enabled'=>'0','payment_bank_transfer_enabled'=>'0','payment_online_enabled'=>'0',
                    'whatsapp_enabled'=>'0','whatsapp_queue_enabled'=>'0',
                    'notification_channel_email_enabled'=>'0','notification_channel_whatsapp_enabled'=>'0','notification_channel_sms_enabled'=>'0',
                ];
                $settings = $connection->table('website_settings')->whereIn('key',array_keys($required))->pluck('value','key');
                foreach ($required as $key=>$value) {
                    if ($settings->get($key) !== $value) {
                        throw new RuntimeException('Foundation is not neutral.');
                    }
                }
                foreach (['users','categories','brands','products','orders','cart_items','payments','purchases','inventory_movements','shipping_zones','shipping_rates','import_jobs'] as $table) {
                    if ($connection->table($table)->exists()) {
                        throw new RuntimeException('Existing business or account data.');
                    }
                }
                if ($connection->table('shipping_methods')->where('is_active',true)->exists()) {
                    throw new RuntimeException('Shipping already enabled.');
                }
                $authorization->syncDefaults();
                $role = Role::query()->where('slug','super_admin')->where('is_system',true)->firstOrFail();
                $owner = AccountIdentityLifecycle::create(['name'=>$name,'email'=>$email,'password'=>Hash::make($password),'role_as'=>1]);
                $owner->roles()->attach($role->id);
                if (! $owner->isSuperAdmin() || ! $audit->log('account_access','first_merchant_owner_provisioned','First isolated merchant owner provisioned.',null,$owner)) {
                    throw new RuntimeException('Owner provisioning was incomplete.');
                }
            });
        } catch (Throwable $exception) {
            // Never output exception payloads, credentials or query bindings.
            $this->error('Owner provisioning refused or rolled back. Check the isolated clean foundation and inputs.');
            return self::FAILURE;
        }
        $this->info('First isolated owner created. No email sent; ownership and commercial activation are not verified.');
        return self::SUCCESS;
    }
}
