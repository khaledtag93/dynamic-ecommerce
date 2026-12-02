<?php

namespace Tests\Feature;

use App\Models\CartItem;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\OrderStockReservation;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Services\Commerce\DeliveryService;
use App\Services\Commerce\OrderActionService;
use App\Services\Commerce\OrderRevenueAllocationService;
use App\Services\Frontend\CheckoutService;
use App\Services\Payments\PaymobGatewayService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Committed transactions in a disposable CI-only schema.
 * Never execute against a developer, staging or production database.
 */
class PaymobCommittedReconciliationTest extends TestCase
{
    public function test_committed_capture_refund_races_and_fulfillment_preserve_financial_and_stock_truth(): void
    {
        if (getenv('GITHUB_ACTIONS') !== 'true') {
            $this->markTestSkipped('Requires disposable GitHub Actions MySQL service.');
        }

        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('mysql', config('database.default'));
        $this->assertSame('127.0.0.1', config('database.connections.mysql.host'));
        $this->assertSame('dynamic_test', DB::connection()->getDatabaseName());
        $this->assertSame(0, DB::transactionLevel());
        $schema = 'dynamic_test_paymob_'.bin2hex(random_bytes(6));
        DB::statement('CREATE DATABASE '.$schema);
        try {
            config(['database.connections.mysql.database' => $schema]);
            DB::purge('mysql');
            $this->assertSame($schema, DB::selectOne('SELECT DATABASE() AS db')->db);
            $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
            config([
                'services.paymob.api_key' => '',
                'services.paymob.secret_key' => 'synthetic-test-secret',
                'services.paymob.public_key' => 'synthetic-test-public',
                'services.paymob.hmac_secret' => 'synthetic-hmac',
                'services.paymob.integration_id' => '4345907',
                'services.paymob.iframe_id' => '',
                'services.paymob.base_url' => 'https://accept.paymob.com/api',
                'services.paymob.unified_base_url' => 'https://accept.paymob.com',
                'services.paymob.currency' => 'EGP',
                'mail.default' => 'array',
                'queue.default' => 'sync',
            ]);
            Http::preventStrayRequests();
            Http::fake([
                'https://accept.paymob.com/v1/intention/' => Http::sequence()
                    ->push(['id' => 'pi_a', 'intention_order_id' => 265715431, 'client_secret' => 'fake-a'], 201)
                    ->push(['id' => 'pi_b', 'intention_order_id' => 265715432, 'client_secret' => 'fake-b'], 201),
            ]);
            $actor = $this->createSuperAdmin();
            [$a, $pa, $product, $ea] = $this->fixture('A', 265715431);
            [$b, $pb, $other, $eb] = $this->fixture('B', 265715432);
            $this->assertSame(0, DB::transactionLevel());
            $stock = $this->stockSnapshot($a, $product);
            $revenue = app(OrderRevenueAllocationService::class);
            $allocation = $revenue->allocateCents($a->fresh());
            $this->assertSame(10000, array_sum($allocation));
            $this->assertSame(4, $stock['quantity']);
            $this->assertSame([OrderStockReservation::STATUS_COMMITTED], $stock['reservations']);
            $this->assertNotEmpty($stock['movements']);

            // Two independent committed requests for identical verified capture.
            $results = $this->race($schema, $actor, [
                ['capture', $pa->id, $ea], ['capture', $pa->id, $ea],
            ]);
            $this->assertSame(['ok', 'ok'], array_column($results, 'status'));
            $this->assertSame($results[0]['id'], $results[1]['id']);
            $this->assertSame(2, $a->payments()->count());
            $this->assertSame('TX-A-ORIGINAL', $pa->fresh()->transaction_reference);

            // Different order cannot consume another order's capture identity.
            $wrong = array_replace($eb, ['transaction_id' => $ea['transaction_id']]);
            $results = $this->race($schema, $actor, [
                ['capture', $pb->id, $wrong], ['capture', $pb->id, $eb],
            ]);
            $this->assertSame(['rejected', 'ok'], array_column($results, 'status'));
            $this->assertSame(2, $b->payments()->count());

            // Same provider refund identity submitted concurrently on two
            // otherwise valid orders: one commit, one rejection.
            $ra = $this->refundEvidence($ea, 'RF-CROSS-ORDER', '4000');
            $rb = $this->refundEvidence($eb, 'RF-CROSS-ORDER', '4000');
            $results = $this->race($schema, $actor, [
                ['refund', $pa->id, $ra], ['refund', $pb->id, $rb],
            ]);
            $statuses = array_column($results, 'status');
            sort($statuses);
            $this->assertSame(['ok', 'rejected'], $statuses);
            $this->assertSame(1, $a->refunds()->count() + $b->refunds()->count());
            // Normalize A to 40 refunded, without reusing B's transaction.
            if ($a->refunds()->count() === 0) {
                $ra = $this->refundEvidence($ea, 'RF-A-FIRST', '4000');
            }
            $results = $this->race($schema, $actor, [
                ['refund', $pa->id, $ra], ['refund', $pa->id, $ra],
            ]);
            $this->assertSame(['ok', 'ok'], array_column($results, 'status'));
            $this->assertSame($results[0]['id'], $results[1]['id']);
            $this->assertSame(1, $a->refunds()->count());

            // Competing different refund IDs cannot collectively exceed
            // the remaining 60.00 on the same supplemental capture.
            $results = $this->race($schema, $actor, [
                ['refund', $pa->id, $this->refundEvidence($ea, 'RF-A-CAP-1', '6000')],
                ['refund', $pa->id, $this->refundEvidence($ea, 'RF-A-CAP-2', '6000')],
            ]);
            $statuses = array_column($results, 'status');
            sort($statuses);
            $this->assertSame(['ok', 'rejected'], $statuses);
            $this->assertSame(2, $a->refunds()->count());
            $this->assertSame(100.0, (float) $a->refunds()->sum('amount'));
            $this->assertSame(0.0, (float) $a->fresh()->commercial_refund_total);
            $this->assertSame(100.0, $a->fresh()->refundable_balance);
            $this->assertSame(Payment::STATUS_PAID, $pa->fresh()->status);
            $this->assertSame(Payment::STATUS_REFUNDED, $a->payments()->where('id', '!=', $pa->id)->sole()->status);
            $this->assertFalse(data_get($pa->fresh()->meta, 'paymob_attempts.needs_attention'));
            $this->assertSame($allocation, $revenue->allocateCents($a->fresh()));
            $this->assertSame($stock, $this->stockSnapshot($a, $product));

            // Real non-cancelled pickup fulfillment through existing services.
            app(OrderActionService::class)->updateStatus($a->fresh(), Order::STATUS_PROCESSING);
            app(DeliveryService::class)->update($a->fresh(), ['delivery_status' => Order::DELIVERY_STATUS_DELIVERED]);
            $this->assertSame(Order::STATUS_COMPLETED, $a->fresh()->status);
            $this->assertSame(Order::PAYMENT_STATUS_PARTIALLY_REFUNDED, $a->fresh()->payment_status);
            $this->assertSame($allocation, $revenue->allocateCents($a->fresh()));
            $this->assertSame($stock, $this->stockSnapshot($a, $product));
            $this->assertSame(4, (int) $other->fresh()->quantity);
            Http::assertSentCount(2);
        } finally {
            DB::purge('mysql');
            config(['database.connections.mysql.database' => 'dynamic_test']);
            $this->assertSame('dynamic_test', DB::selectOne('SELECT DATABASE() AS db')->db);
            DB::statement('DROP DATABASE IF EXISTS '.$schema);
        }
    }

    private function race(string $schema, User $actor, array $operations): array
    {
        $this->assertSame(0, DB::transactionLevel());
        $lock = 'flowra-paymob-'.substr(hash('sha256', $schema), 0, 48);
        $this->assertSame(1, (int) DB::selectOne('SELECT GET_LOCK(?, 0) AS acquired', [$lock])->acquired);
        $processes = [];
        $inputs = [];
        $released = false;
        try {
            foreach ($operations as [$method, $paymentId, $evidence]) {
                $process = new Process([PHP_BINARY, '-r', self::worker(), $schema, $method,
                    (string) $paymentId, (string) $actor->id, json_encode($evidence, JSON_THROW_ON_ERROR)], base_path());
                $process->setTimeout(40);
                $input = new InputStream();
                $process->setInput($input);
                $process->start();
                $processes[] = $process;
                $inputs[] = $input;
            }
            // Read accumulated output rather than waiting for a future
            // callback chunk that may already have been consumed by start().
            // Neither worker attempts GET_LOCK until both are ready.
            $connections = [];
            $readyDeadline = microtime(true) + 20;
            do {
                foreach ($processes as $i => $process) {
                    if (isset($connections[$i])) {
                        continue;
                    }
                    if (preg_match('/^READY ([0-9]+)$/m', $process->getOutput(), $match) === 1) {
                        $connections[$i] = (int) $match[1];
                    } else {
                        $this->assertTrue($process->isRunning(), 'Worker exited before barrier, index='.$i.', exit='.$process->getExitCode());
                    }
                }
                if (count($connections) === 2) {
                    break;
                }
                usleep(20000);
            } while (microtime(true) < $readyDeadline);
            $this->assertCount(2, $connections, 'Both workers must reach readiness barrier');
            $this->assertNotSame($connections[0], $connections[1]);
            foreach ($inputs as $input) {
                $input->write("GO\n");
                $input->close();
            }
            // Prove both independent sessions are actually blocked on the
            // same advisory lock before permitting either to write.
            $deadline = microtime(true) + 2;
            do {
                foreach ($processes as $i => $process) {
                    $this->assertTrue($process->isRunning(), 'Worker exited before lock contention, index='.$i.', exit='.$process->getExitCode());
                }
                $waiting = DB::selectOne(
                    'SELECT COUNT(*) AS n FROM information_schema.PROCESSLIST WHERE ID IN (?, ?) AND INFO LIKE ? AND STATE = ?',
                    [$connections[0], $connections[1], '%GET_LOCK(%', 'User lock']
                );
                if ((int) $waiting->n === 2) {
                    break;
                }
                usleep(20000);
            } while (microtime(true) < $deadline);
            $this->assertSame(2, (int) $waiting->n, 'Both independent writers must contend for the lock');
            $this->assertSame(1, (int) DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [$lock])->released);
            $released = true;
            $results = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertSame(0, $process->getExitCode(), 'Committed worker failed: '.$process->getErrorOutput());
                $lines = array_values(array_filter(explode("\n", $process->getOutput()), fn ($line) => str_starts_with($line, 'RESULT ')));
                $this->assertCount(1, $lines);
                $results[] = json_decode(substr($lines[0], 7), true, 512, JSON_THROW_ON_ERROR);
            }
            $this->assertNotSame($results[0]['connection'], $results[1]['connection']);
            return $results;
        } finally {
            if (! $released) {
                DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [$lock]);
            }
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(0);
                }
            }
        }
    }

    private static function worker(): string
    {
        return <<<'PHP'
if (getenv('GITHUB_ACTIONS') !== 'true' || !preg_match('/^dynamic_test_paymob_[a-f0-9]{12}$/D', $argv[1])) { exit(91); }
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (!app()->environment('testing') || config('database.default') !== 'mysql' || config('database.connections.mysql.host') !== '127.0.0.1' || config('database.connections.mysql.database') !== 'dynamic_test') { exit(92); }
config(['database.connections.mysql.database' => $argv[1], 'mail.default' => 'array', 'queue.default' => 'sync']);
\Illuminate\Support\Facades\DB::purge('mysql');
$db = \Illuminate\Support\Facades\DB::connection();
if ($db->selectOne('SELECT DATABASE() AS db')->db !== $argv[1] || $db->transactionLevel() !== 0) { exit(93); }
\Illuminate\Support\Facades\Http::preventStrayRequests();
\Illuminate\Support\Facades\Http::fake();
$payment = \App\Models\Payment::query()->findOrFail((int)$argv[3]);
$actor = \App\Models\User::query()->findOrFail((int)$argv[4]);
$evidence = json_decode($argv[5], true, 512, JSON_THROW_ON_ERROR);
$connection = (int)$db->selectOne('SELECT CONNECTION_ID() AS id')->id;
if (!in_array($argv[2], ['capture','refund'], true)) { exit(94); }
echo "READY ".$connection."\n"; flush();
if (trim((string)fgets(STDIN)) !== 'GO') { exit(96); }
try {
    $result = app(\App\Services\Payments\PaymobCaptureReconciliation::class)->{$argv[2]}($payment, $actor, $evidence);
    $out = ['status'=>'ok','id'=>$result->id];
} catch (\Illuminate\Validation\ValidationException $exception) {
    $out = ['status'=>'rejected'];
}
if ($db->transactionLevel() !== 0) { exit(95); }
\Illuminate\Support\Facades\Http::assertNothingSent();
echo 'RESULT '.json_encode($out + ['connection'=>$connection], JSON_THROW_ON_ERROR)."\n";
PHP;
    }

    private function fixture(string $suffix, int $providerOrder): array
    {
        $user = User::factory()->create();
        $category = DB::table('categories')->insertGetId([
            'name' => 'Synthetic '.$suffix, 'slug' => 'paymob-ci-'.$suffix,
            'description' => 'CI only', 'meta_title' => 'CI', 'meta_keyword' => 'CI',
            'meta_description' => 'CI', 'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $product = Product::query()->create([
            'name' => 'Synthetic '.$suffix, 'slug' => 'paymob-ci-product-'.$suffix, 'sku' => 'CI-'.$suffix,
            'category_id' => $category, 'base_price' => 100, 'cost_price' => 20,
            'quantity' => 5, 'status' => true, 'has_variants' => false,
        ]);
        $this->actingAs($user);
        CartItem::query()->create([
            'user_id' => $user->id, 'product_id' => $product->id, 'product_name' => $product->name,
            'sku' => $product->sku, 'unit_price' => $product->base_price, 'quantity' => 1,
            'meta' => ['product_slug' => $product->slug],
        ]);
        $order = app(CheckoutService::class)->place([
            'customer_name' => 'Synthetic CI', 'customer_email' => 'synthetic@example.test',
            'customer_phone' => '01000000000', 'shipping_address_line_1' => 'Synthetic street',
            'shipping_city' => 'Cairo', 'shipping_country' => 'Egypt', 'billing_same_as_shipping' => true,
            'payment_method' => Order::PAYMENT_METHOD_ONLINE, 'delivery_method' => Order::DELIVERY_METHOD_PICKUP,
        ], $user);
        $this->assertSame('100.00', $order->grand_total);
        $payment = $order->payments()->sole();
        app(PaymobGatewayService::class)->checkoutUrl($order, $payment);
        foreach (['ORIGINAL','EXCESS'] as $kind) {
            $payload = [
                'amount_cents'=>10000,'created_at'=>'2026-09-29T16:00:00.000000+00:00','currency'=>'EGP',
                'error_occured'=>false,'has_parent_transaction'=>false,'id'=>'TX-'.$suffix.'-'.$kind,
                'integration_id'=>4345907,'is_3d_secure'=>true,'is_auth'=>false,'is_capture'=>false,
                'is_refunded'=>false,'is_standalone_payment'=>true,'is_voided'=>false,'order'=>$providerOrder,
                'owner'=>123,'pending'=>false,'source_data.pan'=>'1234','source_data.sub_type'=>'MasterCard',
                'source_data.type'=>'card','success'=>true,
            ];
            $payload['hmac'] = hash_hmac('sha512', implode('', array_map(
                static fn ($v) => is_bool($v) ? ($v ? 'true' : 'false') : (string)$v, $payload
            )), 'synthetic-hmac');
            $this->postJson(route('payments.paymob.callback'), $payload)->assertOk();
        }
        $this->assertSame(Payment::STATUS_PAID, $payment->fresh()->status);
        $this->assertTrue(data_get($payment->fresh()->meta, 'paymob_attempts.needs_attention'));
        return [$order->fresh(), $payment->fresh(), $product, [
            'transaction_id'=>'TX-'.$suffix.'-EXCESS','provider_order_id'=>(string)$providerOrder,
            'integration_id'=>'4345907','amount_cents'=>'10000','currency'=>'EGP','provider_owner_id'=>'123',
            'merchant_account_reference'=>'synthetic-merchant','evidence_reference'=>'synthetic-capture-'.$suffix,
            'provider_completed_at'=>'2026-09-29T16:05:00Z','verified'=>true,
        ]];
    }

    private function refundEvidence(array $capture, string $id, string $amount): array
    {
        return array_replace($capture, [
            'refund_transaction_id'=>$id,'amount_cents'=>$amount,
            'evidence_reference'=>'synthetic-refund-'.$id,'provider_completed_at'=>'2026-09-29T17:00:00Z',
        ]);
    }

    private function stockSnapshot(Order $order, Product $product): array
    {
        return [
            'quantity' => (int)$product->fresh()->quantity,
            'reservations' => OrderStockReservation::query()->where('order_id', $order->id)->orderBy('id')->pluck('status')->all(),
            'movements' => InventoryMovement::query()->where('order_id', $order->id)->orderBy('id')->get(['id','type','quantity_change'])->toArray(),
        ];
    }
}
