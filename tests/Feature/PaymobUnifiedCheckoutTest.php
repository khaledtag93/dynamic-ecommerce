<?php

namespace Tests\Feature;

use App\Exceptions\PaymobCheckoutException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\Commerce\PaymentService;
use App\Services\Payments\PaymobGatewayService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class PaymobUnifiedCheckoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => 'https://staging.example.test',
            'services.paymob.api_key' => '',
            'services.paymob.secret_key' => 'egy_sk_test_server_secret',
            'services.paymob.public_key' => 'egy_pk_test_public_key',
            'services.paymob.hmac_secret' => 'test-hmac-secret',
            'services.paymob.integration_id' => '4345907',
            'services.paymob.iframe_id' => '',
            'services.paymob.base_url' => 'https://accept.paymob.com/api',
            'services.paymob.unified_base_url' => 'https://accept.paymob.com',
            'services.paymob.currency' => 'EGP',
            'services.paymob.verify_ssl' => true,
        ]);
    }

    public function test_checkout_fails_before_provider_request_when_gateway_currency_differs_from_order(): void
    {
        config(['services.paymob.currency' => 'USD']);

        $order = $this->makeOnlineOrder(100);
        $payment = $this->makePayment($order);
        Http::fake();

        try {
            app(PaymobGatewayService::class)->checkoutUrl($order, $payment);
            $this->fail('Paymob checkout must not start when gateway currency differs from the order.');
        } catch (PaymobCheckoutException $exception) {
            $this->assertSame('EGP', $exception->diagnostics()['order_currency'] ?? null);
            $this->assertSame('EGP', $exception->diagnostics()['payment_currency'] ?? null);
            $this->assertSame('USD', $exception->diagnostics()['gateway_currency'] ?? null);
        }

        Http::assertNothingSent();
    }

    public function test_checkout_fails_before_provider_request_when_payment_currency_differs_from_order(): void
    {
        $order = $this->makeOnlineOrder(100);
        $payment = $this->makePayment($order);
        $payment->update(['currency' => 'USD']);
        Http::fake();

        try {
            app(PaymobGatewayService::class)->checkoutUrl($order, $payment->fresh());
            $this->fail('Paymob checkout must not start when payment currency differs from the order.');
        } catch (PaymobCheckoutException $exception) {
            $this->assertSame('EGP', $exception->diagnostics()['order_currency'] ?? null);
            $this->assertSame('USD', $exception->diagnostics()['payment_currency'] ?? null);
            $this->assertSame('EGP', $exception->diagnostics()['gateway_currency'] ?? null);
        }

        Http::assertNothingSent();
    }

    public function test_checkout_fails_before_provider_request_when_payment_amount_differs_from_order(): void
    {
        $order = $this->makeOnlineOrder(100);
        $payment = $this->makePayment($order);
        $payment->update(['amount' => 99]);
        Http::fake();

        try {
            app(PaymobGatewayService::class)->checkoutUrl($order, $payment->fresh());
            $this->fail('Paymob checkout must not start when payment amount differs from the order.');
        } catch (PaymobCheckoutException $exception) {
            $this->assertSame(10000, $exception->diagnostics()['order_amount_cents'] ?? null);
            $this->assertSame(9900, $exception->diagnostics()['payment_amount_cents'] ?? null);
        }

        Http::assertNothingSent();
    }

    public function test_unified_checkout_creates_intention_and_encrypts_client_secret_at_rest(): void
    {
        $order = $this->makeOnlineOrder(100);
        $payment = $this->makePayment($order);

        Http::fake([
            'https://accept.paymob.com/v1/intention/' => Http::response([
                'id' => 'pi_test_123',
                'intention_order_id' => 265715202,
                'client_secret' => 'egy_csk_test_checkout_secret',
            ], 201),
        ]);

        $gateway = app(PaymobGatewayService::class);

        $this->assertSame('unified', $gateway->checkoutMode());

        $url = $gateway->checkoutUrl($order, $payment);

        $this->assertSame(
            'https://accept.paymob.com/unifiedcheckout/?publicKey=egy_pk_test_public_key&clientSecret=egy_csk_test_checkout_secret',
            $url
        );

        Http::assertSent(function (Request $request) use ($order) {
            $payload = $request->data();

            return $request->url() === 'https://accept.paymob.com/v1/intention/'
                && $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Token egy_sk_test_server_secret')
                && ($payload['amount'] ?? null) === 10000
                && ($payload['currency'] ?? null) === 'EGP'
                && ($payload['payment_methods'] ?? null) === [4345907]
                && ($payload['special_reference'] ?? null) === (string) $order->id
                && ($payload['notification_url'] ?? null) === route('payments.paymob.callback')
                && ($payload['redirection_url'] ?? null) === route('payments.paymob.result', $order);
        });

        $fresh = $payment->fresh();
        $meta = $fresh->meta ?? [];

        $this->assertSame('paymob', $fresh->provider);
        $this->assertSame('initiated', $fresh->provider_status);
        $this->assertSame('265715202', $fresh->transaction_reference);
        $this->assertSame('unified', $meta['paymob_flow'] ?? null);
        $this->assertSame('pi_test_123', $meta['paymob_intention_id'] ?? null);
        $this->assertSame('265715202', (string) ($meta['paymob_order_id'] ?? ''));
        $this->assertArrayHasKey('encrypted_client_secret', $meta);
        $this->assertNotSame('egy_csk_test_checkout_secret', $meta['encrypted_client_secret']);
        $this->assertSame(
            'egy_csk_test_checkout_secret',
            Crypt::decryptString($meta['encrypted_client_secret'])
        );
        $this->assertArrayNotHasKey('payment_token', $meta);
    }

    public function test_paymob_callback_does_not_trust_unsigned_cumulative_refund_amount(): void
    {
        $payment = $this->makeCallbackPayment();
        $payload = $this->signedCallback(['is_refunded' => true]);
        foreach ([4000, 9000] as $unsignedAmount) {
            $result = app(PaymobGatewayService::class)->handleCallback($payload + ['refunded_amount_cents' => $unsignedAmount]);
            $this->assertTrue($result['valid']);
            $this->assertTrue($result['provider_refunded']);
            $this->assertNull($result['provider_refunded_amount_cents']);
            $this->assertSame($payment->id, $result['payment']->id);
        }
    }

    public function test_paymob_callback_does_not_trust_unsigned_paid_status(): void
    {
        $payment = $this->makeCallbackPayment();
        $payload = $this->signedCallback(['success' => false]);
        $result = app(PaymobGatewayService::class)->handleCallback($payload + ['is_paid' => true]);
        $this->assertTrue($result['valid']);
        $this->assertFalse($result['success']);
        $this->assertSame($payment->id, $result['payment']->id);
        $this->assertSame(Payment::STATUS_PENDING, $payment->fresh()->status);
    }

    public function test_paymob_signed_flat_and_nested_callbacks_use_the_same_authoritative_fields(): void
    {
        $payment = $this->makeCallbackPayment();
        $flat = $this->signedCallback();
        $nested = $flat;
        $nested['order'] = ['id' => $flat['order']];
        $nested['source_data'] = [
            'pan' => $flat['source_data.pan'],
            'sub_type' => $flat['source_data.sub_type'],
            'type' => $flat['source_data.type'],
        ];
        unset($nested['hmac'], $nested['source_data.pan'], $nested['source_data.sub_type'], $nested['source_data.type']);
        foreach ([$flat, ['obj' => $nested, 'hmac' => $flat['hmac']]] as $payload) {
            $result = app(PaymobGatewayService::class)->handleCallback($payload);
            $this->assertTrue($result['valid']);
            $this->assertTrue($result['success']);
            $this->assertSame($payment->id, $result['payment']->id);
        }
    }

    public function test_paymob_callback_resolves_matching_payment_not_newest_payment(): void
    {
        $payment = $this->makeCallbackPayment();
        $this->makePayment($payment->order)->update(['meta' => ['paymob_order_id' => '265715300']]);
        $result = app(PaymobGatewayService::class)->handleCallback($this->signedCallback());
        $this->assertTrue($result['valid']);
        $this->assertSame($payment->id, $result['payment']->id);
    }

    public function test_paymob_callback_rejects_ambiguous_provider_order_and_unsigned_merchant_fallback(): void
    {
        $payment = $this->makeCallbackPayment();
        $duplicate = $this->makePayment($this->makeOnlineOrder(100));
        $duplicate->update(['meta' => ['paymob_order_id' => '265715299']]);
        $gateway = app(PaymobGatewayService::class);
        $result = $gateway->handleCallback($this->signedCallback());
        $this->assertFalse($result['valid']);
        $this->assertNull($result['payment']);
        $result = $gateway->handleCallback($this->signedCallback(['order' => 265715399]) + [
            'merchant_order_id' => (string) $payment->order_id,
        ]);
        $this->assertFalse($result['valid']);
        $this->assertNull($result['payment']);
    }

    public function test_paymob_callback_rejects_missing_or_conflicting_signed_fields(): void
    {
        $this->makeCallbackPayment();
        $gateway = app(PaymobGatewayService::class);
        $payload = $this->signedCallback();
        unset($payload['success']);
        $this->assertFalse($gateway->handleCallback($payload)['valid']);
        $payload = $this->signedCallback() + ['order_id' => 265715300];
        $result = $gateway->handleCallback($payload);
        $this->assertFalse($result['valid']);
        $this->assertNull($result['payment']);
    }

    public function test_paymob_callback_identity_is_rechecked_before_locked_financial_mutation(): void
    {
        $payment = $this->makeCallbackPayment();
        $result = app(PaymobGatewayService::class)->handleCallback($this->signedCallback(['is_refunded' => true]));
        $this->assertTrue($result['valid']);

        // Simulate a newer provider order identity appearing between parsing
        // and transition, without sending a request to the provider.
        $payment->update(['meta' => ['paymob_order_id' => '265715300']]);
        $beforePayment = $payment->fresh()->getAttributes();
        $beforeOrder = $payment->order->fresh()->getAttributes();
        try {
            app(PaymentService::class)->markAsFailed($payment, [
                'paymob_callback_identity' => $result['callback_identity'],
                'transaction_id' => $result['transaction_id'],
                'provider_refunded' => true,
                'provider_status' => 'refunded',
            ]);
            $this->fail('Stale callback identity must not mutate payment or reversal evidence.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('payment', $exception->errors());
        }

        $this->assertSame($beforePayment, $payment->fresh()->getAttributes());
        $this->assertSame($beforeOrder, $payment->order->fresh()->getAttributes());
        $this->assertDatabaseCount('order_refunds', 0);
    }

    private function makeCallbackPayment(): Payment
    {
        $payment = $this->makePayment($this->makeOnlineOrder(100));
        $payment->update([
            'transaction_reference' => '265715299',
            'meta' => ['paymob_order_id' => '265715299'],
        ]);
        return $payment;
    }

    private function signedCallback(array $overrides = []): array
    {
        $payload = array_replace([
            'amount_cents' => 10000,
            'created_at' => '2026-09-29T16:00:00.000000+00:00',
            'currency' => 'EGP',
            'error_occured' => false,
            'has_parent_transaction' => false,
            'id' => 'PAYMOB-SYNTHETIC-TXN-001',
            'integration_id' => 4345907,
            'is_3d_secure' => true,
            'is_auth' => false,
            'is_capture' => false,
            'is_refunded' => false,
            'is_standalone_payment' => true,
            'is_voided' => false,
            'order' => 265715299,
            'owner' => 123,
            'pending' => false,
            'source_data.pan' => '1234',
            'source_data.sub_type' => 'MasterCard',
            'source_data.type' => 'card',
            'success' => true,
        ], $overrides);
        $payload['hmac'] = hash_hmac('sha512', implode('', array_map(
            static fn ($value) => is_bool($value) ? ($value ? 'true' : 'false') : (string) $value,
            $payload
        )), 'test-hmac-secret');
        return $payload;
    }

    public function test_provider_refund_callback_never_marks_pending_payment_as_paid_even_when_provider_success_is_true(): void
    {
        $order = $this->makeOnlineOrder(100);
        $payment = $this->makePayment($order);

        $gateway = \Mockery::mock(PaymobGatewayService::class);
        $gateway->shouldReceive('handleCallback')
            ->once()
            ->andReturn([
                'valid' => true,
                'success' => true,
                'pending' => false,
                'message' => 'Provider refund observed.',
                'order' => $order,
                'payment' => $payment,
                'provider_status' => 'refunded',
                'provider_refunded' => true,
                'provider_voided' => false,
                'provider_refunded_amount_cents' => 10000,
                'transaction_id' => 'PAYMOB-REFUND-SUCCESS-001',
                'paymob_order_id' => '265715299',
                'merchant_order_id' => (string) $order->id,
                'response_code' => '00',
                'response_message' => 'Refunded',
                'hmac_valid' => true,
            ]);
        $this->app->instance(PaymobGatewayService::class, $gateway);

        $this->postJson(route('payments.paymob.callback'), ['hmac' => 'signed-test-callback'])
            ->assertOk()
            ->assertJson([
                'status' => 'ok',
                'payment_status' => Payment::STATUS_FAILED,
                'order_payment_status' => Order::PAYMENT_STATUS_FAILED,
                'provider_status' => 'refunded',
            ]);

        $freshPayment = $payment->fresh();
        $freshOrder = $order->fresh();

        $this->assertSame(Payment::STATUS_FAILED, $freshPayment->status);
        $this->assertSame(Order::PAYMENT_STATUS_FAILED, $freshOrder->payment_status);
        $this->assertSame('refunded', data_get($freshPayment->meta, 'provider_reversal_evidence.type'));
        $this->assertSame(
            'PAYMOB-REFUND-SUCCESS-001',
            data_get($freshPayment->meta, 'provider_reversal_evidence.transaction_id')
        );
        $this->assertSame(10000, (int) data_get($freshPayment->meta, 'provider_reversal_evidence.provider_refunded_amount_cents'));
        $this->assertFalse((bool) data_get($freshPayment->meta, 'provider_reversal_evidence.canonical_refund_recorded'));
        $this->assertDatabaseCount('order_refunds', 0);
    }

    public function test_recent_unified_checkout_session_is_reused_without_creating_second_intention(): void
    {
        $order = $this->makeOnlineOrder(75);
        $payment = $this->makePayment($order);

        Http::fake([
            'https://accept.paymob.com/v1/intention/' => Http::response([
                'id' => 'pi_test_reuse',
                'intention_order_id' => 265715203,
                'client_secret' => 'egy_csk_test_reuse_secret',
            ], 201),
        ]);

        $gateway = app(PaymobGatewayService::class);

        $first = $gateway->checkoutUrl($order, $payment);
        $second = $gateway->checkoutUrl($order, $payment->fresh());

        $this->assertSame($first, $second);
        Http::assertSentCount(1);
    }

    public function test_online_checkout_initiation_claim_blocks_duplicate_gateway_start_until_release_or_expiry(): void
    {
        $order = $this->makeOnlineOrder(90);
        $payment = $this->makePayment($order);
        $service = app(PaymentService::class);

        $firstToken = $service->claimOnlineCheckoutInitiation($payment);

        $this->assertNotNull($firstToken);
        $this->assertNull($service->claimOnlineCheckoutInitiation($payment->fresh()));

        $service->releaseOnlineCheckoutInitiation($payment, 'wrong-token');
        $this->assertNull($service->claimOnlineCheckoutInitiation($payment->fresh()));

        $service->releaseOnlineCheckoutInitiation($payment, $firstToken);

        $secondToken = $service->claimOnlineCheckoutInitiation($payment->fresh());
        $this->assertNotNull($secondToken);
        $this->assertNotSame($firstToken, $secondToken);

        $fresh = $payment->fresh();
        $meta = $fresh->meta ?? [];
        $meta['online_checkout_initiation_claim']['expires_at'] = now()->subSecond()->toIso8601String();
        $fresh->update(['meta' => $meta]);

        $thirdToken = $service->claimOnlineCheckoutInitiation($fresh->fresh());

        $this->assertNotNull($thirdToken);
        $this->assertNotSame($secondToken, $thirdToken);
    }

    public function test_second_customer_retry_request_does_not_create_another_paymob_intention_while_claim_is_active(): void
    {
        $user = User::factory()->create();
        $order = $this->makeOnlineOrder(110);
        $order->update(['user_id' => $user->id]);
        $payment = $this->makePayment($order);
        $service = app(PaymentService::class);

        $claimToken = $service->claimOnlineCheckoutInitiation($payment);
        $this->assertNotNull($claimToken);

        Http::fake();

        $response = $this->actingAs($user)->get(route('payments.paymob.redirect', $order));

        $response
            ->assertRedirect(route('payments.paymob.result', $order))
            ->assertSessionHas(
                'status',
                __('A secure payment session is already being prepared. Please wait a moment and try again.')
            );

        Http::assertNothingSent();

        $this->assertSame(
            $claimToken,
            data_get($payment->fresh()->meta, 'online_checkout_initiation_claim.token')
        );
    }

    public function test_unified_configuration_is_preferred_over_legacy_if_both_exist(): void
    {
        config([
            'services.paymob.api_key' => 'legacy-api-key',
            'services.paymob.iframe_id' => '999999',
        ]);

        $gateway = app(PaymobGatewayService::class);

        $this->assertSame('unified', $gateway->checkoutMode());
        $this->assertTrue($gateway->isConfigured());

        $diagnostics = $gateway->configurationDiagnostics();
        $this->assertTrue($diagnostics['secret_key_present']);
        $this->assertTrue($diagnostics['public_key_present']);
        $this->assertSame('unified', $diagnostics['checkout_mode']);
    }

    public function test_unified_retry_preserves_old_provider_order_identity_and_routes_historical_callback(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://accept.paymob.com/v1/intention/' => Http::sequence()
                ->push(['id' => 'pi_attempt_a', 'intention_order_id' => 265715401, 'client_secret' => 'fake-secret-a'], 201)
                ->push(['id' => 'pi_attempt_b', 'intention_order_id' => 265715402, 'client_secret' => 'fake-secret-b'], 201),
        ]);
        $order = $this->makeOnlineOrder(100);
        $payment = $this->makePayment($order);
        $gateway = app(PaymobGatewayService::class);
        $gateway->checkoutUrl($order, $payment);
        $this->travel(16)->minutes();
        $gateway->checkoutUrl($order->fresh(), $payment->fresh());
        Http::assertSentCount(2);
        $fresh = $payment->fresh();
        $this->assertSame('265715402', (string) data_get($fresh->meta, 'paymob_order_id'));
        $attempts = collect(data_get($fresh->meta, 'paymob_attempts.attempts', []));
        $this->assertCount(2, $attempts);
        $this->assertSame(['265715401', '265715402'], $attempts->pluck('provider_order_id')->map(fn ($id) => (string) $id)->sort()->values()->all());
        $historical = $gateway->handleCallback($this->signedCallback(['order' => 265715401, 'id' => 'TX-OLD-A']));
        $this->assertTrue($historical['valid']);
        $this->assertSame($payment->id, $historical['payment']->id);
        $this->assertSame('265715401', $historical['callback_identity']['provider_order_id']);
        $this->assertSame('265715402', (string) data_get($payment->fresh()->meta, 'paymob_order_id'));
    }

    public function test_unified_unknown_initiation_outcome_blocks_new_provider_request(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://accept.paymob.com/v1/intention/' => Http::sequence()
                ->push(['id' => 'pi_unresolved', 'intention_order_id' => 265715403], 201)
                ->push(['id' => 'pi_second', 'intention_order_id' => 265715404, 'client_secret' => 'fake-secret'], 201),
        ]);
        $order = $this->makeOnlineOrder(100);
        $payment = $this->makePayment($order);
        $gateway = app(PaymobGatewayService::class);
        try {
            $gateway->checkoutUrl($order, $payment);
            $this->fail('Incomplete intention response must not issue a checkout URL.');
        } catch (PaymobCheckoutException $exception) {
            $this->assertNotEmpty($exception->getMessage());
        }
        $this->travel(16)->minutes();
        try {
            $gateway->checkoutUrl($order->fresh(), $payment->fresh());
            $this->fail('Unknown initiation outcome must block another checkout.');
        } catch (PaymobCheckoutException|\Illuminate\Validation\ValidationException $exception) {
            $this->assertNotEmpty($exception->getMessage());
        }
        Http::assertSentCount(1);
    }

    public function test_legacy_checkout_reuses_first_key_but_never_issues_second_key_for_same_provider_order(): void
    {
        config([
            'services.paymob.secret_key' => '',
            'services.paymob.public_key' => '',
            'services.paymob.api_key' => 'fake-legacy-api-key',
            'services.paymob.iframe_id' => '999999',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'https://accept.paymob.com/api/auth/tokens' => Http::response(['token' => 'fake-auth-token']),
            'https://accept.paymob.com/api/ecommerce/orders' => Http::response(['id' => 265715405]),
            'https://accept.paymob.com/api/acceptance/payment_keys' => Http::sequence()
                ->push(['token' => 'fake-first-key'])
                ->push(['token' => 'fake-second-key']),
        ]);
        $order = $this->makeOnlineOrder(100);
        $payment = $this->makePayment($order);
        $gateway = app(PaymobGatewayService::class);
        $this->assertSame('legacy_iframe', $gateway->checkoutMode());
        $first = $gateway->checkoutUrl($order, $payment);
        $this->assertSame($first, $gateway->checkoutUrl($order, $payment->fresh()));
        Http::assertSentCount(3);
        $this->travel(16)->minutes();
        try {
            $gateway->checkoutUrl($order->fresh(), $payment->fresh());
            $this->fail('A second Legacy key for the same provider order is not safe.');
        } catch (PaymobCheckoutException|\Illuminate\Validation\ValidationException $exception) {
            $this->assertNotEmpty($exception->getMessage());
        }
        Http::assertSentCount(3);
    }

    public function test_distinct_authenticated_success_is_retained_without_duplicate_ledger_or_refund(): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://accept.paymob.com/v1/intention/' => Http::response([
                'id' => 'pi_duplicate_capture', 'intention_order_id' => 265715406, 'client_secret' => 'fake-secret',
            ], 201),
        ]);
        $order = $this->makeOnlineOrder(100);
        $payment = $this->makePayment($order);
        app(PaymobGatewayService::class)->checkoutUrl($order, $payment);
        $order->update(['status' => Order::STATUS_CANCELLED]);
        $first = $this->signedCallback(['order' => 265715406, 'id' => 'TX-FIRST-CAPTURE']);
        $second = $this->signedCallback(['order' => 265715406, 'id' => 'TX-SECOND-CAPTURE']);
        $this->postJson(route('payments.paymob.callback'), $first)->assertOk();
        $this->assertSame(Payment::STATUS_PAID, $payment->fresh()->status);
        $this->postJson(route('payments.paymob.callback'), $first)->assertOk();
        $this->postJson(route('payments.paymob.callback'), $second)->assertOk();
        $this->postJson(route('payments.paymob.callback'), $second)->assertOk();
        $fresh = $payment->fresh();
        $evidence = collect(data_get($fresh->meta, 'paymob_attempts.attention', []));
        $distinct = $evidence->where('transaction_id', 'TX-SECOND-CAPTURE')->values();
        $this->assertCount(1, $distinct);
        $this->assertSame('10000', (string) $distinct[0]['amount_cents']);
        $this->assertFalse((bool) ($distinct[0]['resolved'] ?? false));
        $this->assertSame('TX-FIRST-CAPTURE', $fresh->transaction_reference);
        $this->assertSame(Payment::STATUS_PAID, $fresh->status);
        $this->assertSame(Order::STATUS_CANCELLED, $order->fresh()->status);
        $this->assertSame(1, $order->payments()->count());
        $this->assertDatabaseCount('order_refunds', 0);
    }

    private function makeOnlineOrder(float $grandTotal): Order
    {
        return Order::query()->create([
            'order_number' => 'PAYMOB-'.Str::upper(Str::random(10)),
            'status' => Order::STATUS_PENDING,
            'payment_status' => Order::PAYMENT_STATUS_PENDING,
            'payment_method' => Order::PAYMENT_METHOD_ONLINE,
            'delivery_status' => Order::DELIVERY_STATUS_PENDING,
            'delivery_method' => Order::DELIVERY_METHOD_STANDARD,
            'currency' => 'EGP',
            'subtotal' => $grandTotal,
            'discount_total' => 0,
            'shipping_total' => 0,
            'tax_total' => 0,
            'grand_total' => $grandTotal,
            'customer_name' => 'Paymob Test Customer',
            'customer_email' => 'paymob@example.test',
            'customer_phone' => '+201000000000',
            'shipping_address_line_1' => 'Test street',
            'shipping_city' => 'Cairo',
            'shipping_country' => 'Egypt',
            'billing_same_as_shipping' => true,
            'refund_total' => 0,
            'placed_at' => now(),
        ]);
    }

    private function makePayment(Order $order): Payment
    {
        return Payment::query()->create([
            'order_id' => $order->id,
            'method' => Order::PAYMENT_METHOD_ONLINE,
            'provider' => 'paymob',
            'status' => Payment::STATUS_PENDING,
            'amount' => $order->grand_total,
            'currency' => $order->currency,
        ]);
    }
}
