<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\User;
use App\Services\Commerce\CustomerAccountStatementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

class CustomerStatementWorkspaceClosureTest extends TestCase
{
    use RefreshDatabase;

    public function test_statement_uses_placed_at_with_created_at_fallback_and_keeps_customer_scope(): void
    {
        $customer = User::factory()->create();
        $other = User::factory()->create();

        $inside = $this->order($customer, 'STATEMENT-IN', 100, 'EGP', '2026-09-15 12:00:00');
        $inside->forceFill([
            'created_at' => '2026-09-01 08:00:00',
            'updated_at' => '2026-09-01 08:00:00',
        ])->saveQuietly();

        $outsideByPlacedAt = $this->order($customer, 'STATEMENT-OUT', 50, 'EGP', '2026-08-31 23:00:00');
        $outsideByPlacedAt->forceFill([
            'created_at' => '2026-09-15 08:00:00',
            'updated_at' => '2026-09-15 08:00:00',
        ])->saveQuietly();

        $fallback = $this->order($customer, 'STATEMENT-FALLBACK', 30, 'EGP', null);
        $fallback->forceFill([
            'created_at' => '2026-09-20 10:00:00',
            'updated_at' => '2026-09-20 10:00:00',
        ])->saveQuietly();

        $this->order($other, 'STATEMENT-OTHER', 999, 'EGP', '2026-09-18 12:00:00');

        $statement = app(CustomerAccountStatementService::class)->build($customer, [
            'type' => 'order',
            'date_from' => '2026-09-10',
            'date_to' => '2026-09-30',
        ]);

        $references = $statement['movements']->pluck('reference');

        $this->assertTrue($references->contains('STATEMENT-IN'));
        $this->assertTrue($references->contains('STATEMENT-FALLBACK'));
        $this->assertFalse($references->contains('STATEMENT-OUT'));
        $this->assertFalse($references->contains('STATEMENT-OTHER'));
        $this->assertSame(2, $statement['counts']['orders']);

        $egp = $statement['totals_by_currency']->firstWhere('currency', 'EGP');

        $this->assertNotNull($egp);
        $this->assertSame('130.00', $egp['order_value']);
    }

    public function test_statement_paginates_rows_but_keeps_full_database_summary(): void
    {
        $customer = User::factory()->create();

        foreach (range(1, 55) as $number) {
            $this->order(
                $customer,
                'STATEMENT-PAGE-' . str_pad((string) $number, 3, '0', STR_PAD_LEFT),
                10,
                'EGP',
                '2026-09-20 10:00:00',
            );
        }

        $service = app(CustomerAccountStatementService::class);
        $statement = $service->build($customer, [
            'type' => 'order',
            'date_from' => '2026-09-01',
            'date_to' => '2026-09-30',
        ], 25, 1);

        $this->assertInstanceOf(LengthAwarePaginator::class, $statement['movements']);
        $this->assertCount(25, $statement['movements']);
        $this->assertSame(55, $statement['movements']->total());
        $this->assertSame(55, $statement['counts']['orders']);
        $this->assertSame(55, $statement['matching_count']);

        $egp = $statement['totals_by_currency']->firstWhere('currency', 'EGP');
        $this->assertNotNull($egp);
        $this->assertSame('550.00', $egp['order_value']);

        $bounded = $service->buildBounded($customer, [
            'type' => 'order',
            'date_from' => '2026-09-01',
            'date_to' => '2026-09-30',
        ], 10);

        $this->assertCount(10, $bounded['movements']);
        $this->assertSame(55, $bounded['matching_count']);
        $this->assertSame(10, $bounded['displayed_count']);
        $this->assertTrue($bounded['truncated']);
    }

    public function test_statement_currency_totals_group_by_the_selected_alias_for_strict_mysql(): void
    {
        $service = file_get_contents(app_path('Services/Commerce/CustomerAccountStatementService.php'));

        $this->assertSame(3, substr_count($service, "->groupBy('statement_currency')"));
        $this->assertStringNotContainsString('->groupByRaw("COALESCE(NULLIF(orders.currency', $service);
        $this->assertStringNotContainsString('->groupByRaw("COALESCE(NULLIF(payments.currency', $service);
    }

    public function test_statement_print_and_export_use_explicit_row_bounds(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/Admin/CustomerController.php'));

        $this->assertStringContainsString('CustomerAccountStatementService::PRINT_LIMIT', $controller);
        $this->assertStringContainsString('CustomerAccountStatementService::EXPORT_LIMIT', $controller);
        $this->assertStringContainsString("'X-Statement-Truncated'", $controller);
    }

    public function test_statement_filters_have_explicit_labels(): void
    {
        $view = file_get_contents(resource_path('views/admin/customers/statement.blade.php'));

        foreach ([
            'statementMovementType',
            'statementDateFrom',
            'statementDateTo',
        ] as $controlId) {
            $this->assertStringContainsString('for="' . $controlId . '"', $view);
            $this->assertStringContainsString('id="' . $controlId . '"', $view);
        }
    }

    public function test_financial_views_and_statement_agree_on_legacy_currency_without_mutating_ledger(): void
    {
        $owner = $this->createSuperAdmin();
        $customer = User::factory()->create(['role_as' => 0]);
        $other = User::factory()->create(['role_as' => 0]);
        $one = $this->order($customer, 'FIN-USD-A', 0.10, 'usd', '2026-09-20 10:00:00');
        $two = $this->order($customer, 'FIN-USD-B', 0.20, 'USD', '2026-09-20 11:00:00');
        $three = $this->order($customer, 'FIN-EGP', 1.00, '', '2026-09-20 12:00:00');
        $this->order($other, 'FIN-OTHER', 999, 'USD', '2026-09-20 13:00:00');
        $payments = [];
        foreach ([[$one, '', '0.10'], [$two, 'usd', '0.20'], [$three, '', '1.00']] as [$order, $currency, $amount]) {
            $payments[] = \App\Models\Payment::create([
                'order_id' => $order->id, 'method' => Order::PAYMENT_METHOD_BANK_TRANSFER,
                'provider' => 'synthetic', 'status' => \App\Models\Payment::STATUS_PAID,
                'transaction_reference' => 'TX-'.$order->order_number, 'currency' => $currency,
                'amount' => $amount, 'paid_at' => '2026-09-20 14:00:00',
            ]);
        }
        $return = \App\Models\ReturnRequest::create([
            'reference' => 'FIN-RETURN', 'order_id' => $two->id, 'user_id' => $customer->id,
            'status' => \App\Models\ReturnRequest::STATUS_COMPLETED, 'requested_at' => '2026-09-21 10:00:00',
        ]);
        \App\Models\OrderRefund::create([
            'order_id' => $two->id, 'return_request_id' => $return->id,
            'amount' => '0.10', 'reason' => 'Synthetic refund', 'processed_at' => '2026-09-21 12:00:00',
        ]);
        $filters = ['type' => '', 'date_from' => '2026-09-01', 'date_to' => '2026-09-30'];
        $statement = app(CustomerAccountStatementService::class)->build($customer, $filters);
        $totals = $statement['totals_by_currency']->keyBy('currency');
        $this->assertSame(['EGP', 'USD'], $totals->keys()->all());
        $this->assertSame('0.30', $totals['USD']['order_value']);
        $this->assertSame('0.30', $totals['USD']['payments_captured']);
        $this->assertSame('0.10', $totals['USD']['refunds_processed']);
        $this->assertSame('1.00', $totals['EGP']['payments_captured']);
        $this->assertSame(8, $statement['matching_count']);
        $this->assertSame(['EGP', 'USD'], $statement['movements']->pluck('currency')->unique()->sort()->values()->all());
        $this->assertNull($statement['movements']->firstWhere('type', 'return')['amount']);
        $args = ['user' => $customer] + $filters;
        $this->actingAs($owner)->withSession(['locale' => 'en'])
            ->get(route('admin.customers.statement', $args))->assertOk()
            ->assertSee('data-statement-context', false)->assertSee('USD 0.10')->assertSee('FIN-RETURN')->assertDontSee('FIN-OTHER');
        $this->get(route('admin.customers.statement.print', $args))->assertOk()->assertSee('USD 0.10')->assertDontSee('FIN-OTHER');
        $csv = $this->get(route('admin.customers.statement.export', $args))->assertOk()->streamedContent();
        $this->assertStringContainsString('0.10,USD', $csv);
        $this->assertStringNotContainsString('FIN-OTHER', $csv);
        $this->get(route('admin.payments.index', ['search' => 'TX-FIN-USD-A']))->assertOk()->assertSee('USD 0.10');
        $this->get(route('admin.payments.show', $payments[0]))->assertOk()->assertSee('USD 0.10');
        $this->get(route('admin.orders.show', $one))->assertOk()->assertSee('USD 0.10');
        $this->get(route('admin.returns.show', $return))->assertOk()->assertSee('USD 0.10');
        $cashier = User::factory()->create(['role_as' => 1]);
        $cashier->roles()->attach(\App\Models\Role::where('slug', 'cashier')->firstOrFail());
        $this->actingAs($cashier)->get(route('admin.customers.statement', $args))->assertForbidden();
        $this->assertSame('', $payments[0]->fresh()->currency);
        $this->assertSame('usd', $one->fresh()->currency);
        $this->assertDatabaseCount('orders', 4);
        $this->assertDatabaseCount('payments', 3);
        $this->assertDatabaseCount('order_refunds', 1);
        $this->assertDatabaseCount('return_requests', 1);
    }

    private function order(
        User $customer,
        string $number,
        float $amount,
        string $currency,
        ?string $placedAt,
    ): Order {
        return Order::query()->create([
            'user_id' => $customer->id,
            'sales_channel' => Order::SALES_CHANNEL_STOREFRONT,
            'order_number' => $number,
            'status' => Order::STATUS_COMPLETED,
            'payment_status' => Order::PAYMENT_STATUS_PAID,
            'payment_method' => Order::PAYMENT_METHOD_COD,
            'delivery_status' => Order::DELIVERY_STATUS_DELIVERED,
            'delivery_method' => Order::DELIVERY_METHOD_STANDARD,
            'currency' => $currency,
            'subtotal' => $amount,
            'discount_total' => 0,
            'shipping_total' => 0,
            'tax_total' => 0,
            'grand_total' => $amount,
            'customer_name' => 'Statement Customer',
            'customer_email' => 'statement@example.test',
            'customer_phone' => '01000000000',
            'shipping_address_line_1' => '1 Statement Street',
            'shipping_city' => 'Cairo',
            'shipping_country' => 'Egypt',
            'billing_same_as_shipping' => true,
            'placed_at' => $placedAt,
        ]);
    }
}
