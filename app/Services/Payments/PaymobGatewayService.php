<?php

namespace App\Services\Payments;

use App\Exceptions\PaymobCheckoutException;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Commerce\StoreSettingsService;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class PaymobGatewayService
{
    protected string $logChannel = 'payments';
    protected string $baseUrl;
    protected string $unifiedBaseUrl;
    protected string $apiKey;
    protected string $secretKey;
    protected string $publicKey;
    protected string $hmacSecret;
    protected string $integrationId;
    protected string $iframeId;
    protected string $currency;
    protected bool $verifySsl;
    protected array $settingsSource = [];

    protected function logInfo(string $message, array $context = []): void
    {
        Log::channel($this->logChannel)->info($message, $context);
    }

    protected function logWarning(string $message, array $context = []): void
    {
        Log::channel($this->logChannel)->warning($message, $context);
    }

    protected function logError(string $message, array $context = []): void
    {
        Log::channel($this->logChannel)->error($message, $context);
        Log::error($message, $context);
    }

    public function __construct(StoreSettingsService $storeSettingsService)
    {
        $settings = [];

        try {
            if (Schema::hasTable('website_settings')) {
                $settings = $storeSettingsService->all();
            }
        } catch (\Throwable $e) {
            // Fall back to env/config based credentials when database access is not ready yet.
            $this->logWarning('Paymob settings fallback to config/env because website settings could not be loaded.', [
                'message' => $e->getMessage(),
            ]);
        }

        $this->baseUrl = rtrim((string) $this->setting($settings, 'paymob_base_url', config('services.paymob.base_url')), '/');
        $this->unifiedBaseUrl = rtrim((string) config('services.paymob.unified_base_url', 'https://accept.paymob.com'), '/');
        // Secrets are server-managed only. Never allow plaintext database settings
        // to override rotated environment credentials.
        $this->apiKey = (string) config('services.paymob.api_key');
        $this->secretKey = (string) config('services.paymob.secret_key');
        $this->publicKey = (string) config('services.paymob.public_key');
        $this->hmacSecret = (string) config('services.paymob.hmac_secret');
        $this->integrationId = (string) $this->setting($settings, 'paymob_integration_id', config('services.paymob.integration_id'));
        $this->iframeId = (string) $this->setting($settings, 'paymob_iframe_id', config('services.paymob.iframe_id'));
        $this->currency = (string) $this->setting($settings, 'paymob_currency', config('services.paymob.currency', 'EGP'));
        $this->verifySsl = (bool) config('services.paymob.verify_ssl', true);
        $this->settingsSource = [
            'base_url' => (! array_key_exists('paymob_base_url', $settings) || blank($settings['paymob_base_url'] ?? null)) ? 'config/env' : 'website_settings',
            'api_key' => 'config/env',
            'secret_key' => 'config/env',
            'public_key' => 'config/env',
            'hmac_secret' => 'config/env',
            'integration_id' => (! array_key_exists('paymob_integration_id', $settings) || blank($settings['paymob_integration_id'] ?? null)) ? 'config/env' : 'website_settings',
            'iframe_id' => (! array_key_exists('paymob_iframe_id', $settings) || blank($settings['paymob_iframe_id'] ?? null)) ? 'config/env' : 'website_settings',
            'currency' => (! array_key_exists('paymob_currency', $settings) || blank($settings['paymob_currency'] ?? null)) ? 'config/env' : 'website_settings',
        ];

        $this->logInfo('Paymob runtime config resolved', [
            'base_url' => $this->baseUrl,
            'unified_base_url' => $this->unifiedBaseUrl,
            'api_key_present' => $this->apiKey !== '',
            'secret_key_present' => $this->secretKey !== '',
            'public_key_present' => $this->publicKey !== '',
            'hmac_secret_present' => $this->hmacSecret !== '',
            'integration_id' => $this->integrationId,
            'iframe_id' => $this->iframeId,
            'currency' => $this->currency,
            'verify_ssl' => $this->verifySsl,
            'checkout_mode' => $this->checkoutMode(),
            'settings_keys_present' => array_values(array_intersect(array_keys($settings), [
                'paymob_base_url',
                'paymob_api_key',
                'paymob_hmac_secret',
                'paymob_integration_id',
                'paymob_iframe_id',
                'paymob_currency',
            ])),
            'settings_source' => $this->settingsSource,
        ]);
    }

    protected function setting(array $settings, string $key, mixed $fallback = null): mixed
    {
        $value = $settings[$key] ?? null;

        if ($value === null) {
            return $fallback;
        }

        if (is_string($value) && trim($value) === '') {
            return $fallback;
        }

        return $value;
    }

    public function isUnifiedConfigured(): bool
    {
        return $this->unifiedBaseUrl !== ''
            && $this->secretKey !== ''
            && $this->publicKey !== ''
            && $this->hmacSecret !== ''
            && $this->integrationId !== '';
    }

    public function isLegacyConfigured(): bool
    {
        return $this->baseUrl !== ''
            && $this->apiKey !== ''
            && $this->hmacSecret !== ''
            && $this->integrationId !== ''
            && $this->iframeId !== '';
    }

    public function checkoutMode(): string
    {
        if ($this->isUnifiedConfigured()) {
            return 'unified';
        }

        if ($this->isLegacyConfigured()) {
            return 'legacy_iframe';
        }

        return 'unconfigured';
    }

    public function isConfigured(): bool
    {
        return $this->checkoutMode() !== 'unconfigured';
    }

    public function configurationDiagnostics(): array
    {
        return [
            'base_url' => $this->baseUrl,
            'unified_base_url' => $this->unifiedBaseUrl,
            'integration_id' => $this->integrationId,
            'iframe_id' => $this->iframeId,
            'currency' => $this->currency,
            'verify_ssl' => $this->verifySsl,
            'settings_source' => $this->settingsSource,
            'api_key_present' => $this->apiKey !== '',
            'secret_key_present' => $this->secretKey !== '',
            'public_key_present' => $this->publicKey !== '',
            'hmac_secret_present' => $this->hmacSecret !== '',
            'checkout_mode' => $this->checkoutMode(),
            'is_configured' => $this->isConfigured(),
        ];
    }

    protected function unifiedCheckoutUrl(string $clientSecret): string
    {
        if ($clientSecret === '' || $this->publicKey === '') {
            throw new RuntimeException('Paymob Unified Checkout is not configured correctly.');
        }

        return $this->unifiedBaseUrl
            . '/unifiedcheckout/?publicKey=' . rawurlencode($this->publicKey)
            . '&clientSecret=' . rawurlencode($clientSecret);
    }

    protected function checkoutUrlFromToken(string $paymentToken): string
    {
        if ($paymentToken === '' || $this->iframeId === '') {
            throw new RuntimeException('Paymob iframe checkout is not configured correctly.');
        }

        return $this->baseUrl
            . '/acceptance/iframes/' . rawurlencode($this->iframeId)
            . '?payment_token=' . rawurlencode($paymentToken);
    }

    protected function client()
    {
        return Http::acceptJson()
            ->timeout(60)
            ->withOptions([
                'verify' => $this->verifySsl,
            ]);
    }

    protected function sanitizePayloadForLogs(array $payload): array
    {
        $sensitiveKeys = [
            'api_key', 'auth_token', 'payment_token', 'client_secret', 'secret_key', 'token', 'hmac',
            'pan', 'masked_pan', 'card_number', 'cvv', 'card_cvn',
            'email', 'phone_number', 'first_name', 'last_name',
            'street', 'building', 'apartment', 'postal_code',
        ];

        $sanitized = [];

        foreach ($payload as $key => $value) {
            if (in_array(strtolower((string) $key), $sensitiveKeys, true)) {
                $sanitized[$key] = '[redacted]';
                continue;
            }

            $sanitized[$key] = is_array($value)
                ? $this->sanitizePayloadForLogs($value)
                : $value;
        }

        return $sanitized;
    }

    protected function sanitizeGatewayFailureBody(mixed $body): array|string
    {
        return is_array($body)
            ? $this->sanitizePayloadForLogs($body)
            : '[non-json gateway response]';
    }

    protected function formatApiFailureMessage(string $endpoint, int $status, mixed $body): string
    {
        if ($endpoint === 'acceptance/payment_keys' && $status === 403) {
            return 'Paymob rejected the payment key request. This usually means the integration is not active for this account, the iframe is not linked to the same integration, or the app is reading stale credentials from website settings instead of the current .env values.';
        }

        return 'Paymob request failed.';
    }

    protected function buildFailureDiagnostics(string $endpoint, int $status, mixed $body, array $payload): array
    {
        return [
            'endpoint' => $endpoint,
            'status' => $status,
            'body' => $body,
            'integration_id' => $payload['integration_id'] ?? $this->integrationId,
            'iframe_id' => $this->iframeId,
            'currency' => $payload['currency'] ?? $this->currency,
            'order_id' => $payload['order_id'] ?? null,
            'merchant_order_id' => $payload['merchant_order_id'] ?? null,
            'amount_cents' => $payload['amount_cents'] ?? null,
            'settings_source' => $this->settingsSource,
        ];
    }

    protected function post(string $endpoint, array $payload): array
    {
        $url = $this->baseUrl . '/' . ltrim($endpoint, '/');

        $this->logInfo('Paymob API request started', [
            'endpoint' => $endpoint,
            'url' => $url,
            'payload' => $this->sanitizePayloadForLogs($payload),
            'payload_meta' => [
                'integration_id' => $payload['integration_id'] ?? null,
                'amount_cents' => $payload['amount_cents'] ?? null,
                'currency' => $payload['currency'] ?? null,
                'order_id' => $payload['order_id'] ?? null,
                'merchant_order_id' => $payload['merchant_order_id'] ?? null,
                'has_billing_data' => isset($payload['billing_data']),
            ],
        ]);

        $response = $this->client()->post($url, $payload);

        if (! $response->successful()) {
            $this->logError('Paymob API request failed', [
                'endpoint' => $endpoint,
                'url' => $url,
                'status' => $response->status(),
                'body' => $this->sanitizeGatewayFailureBody($response->json() ?: $response->body()),
                'payload' => $this->sanitizePayloadForLogs($payload),
                'payload_meta' => [
                    'integration_id' => $payload['integration_id'] ?? null,
                    'amount_cents' => $payload['amount_cents'] ?? null,
                    'currency' => $payload['currency'] ?? null,
                    'order_id' => $payload['order_id'] ?? null,
                    'merchant_order_id' => $payload['merchant_order_id'] ?? null,
                    'has_billing_data' => isset($payload['billing_data']),
                ],
            ]);

            $diagnostics = $this->buildFailureDiagnostics(
                $endpoint,
                $response->status(),
                $this->sanitizeGatewayFailureBody($response->json() ?: $response->body()),
                $payload
            );

            throw new PaymobCheckoutException(
                $this->formatApiFailureMessage($endpoint, $response->status(), $diagnostics['body']),
                $diagnostics,
                $endpoint === 'acceptance/payment_keys' && $response->status() === 403
                    ? __('We could not open the secure payment page because the Paymob integration is rejecting payment key creation. Please try again later or contact support.')
                    : __('Unable to contact the payment gateway right now. Please try again shortly.')
            );
        }

        $this->logInfo('Paymob API request succeeded', [
            'endpoint' => $endpoint,
            'url' => $url,
            'status' => $response->status(),
            'response' => is_array($response->json())
                ? $this->sanitizePayloadForLogs($response->json())
                : '[non-json response]',
        ]);

        return $response->json();
    }

    protected function resolveOrderAmount(Order $order): float
    {
        $candidates = [
            $order->grand_total ?? null,
            $order->total ?? null,
            $order->subtotal ?? null,
        ];

        foreach ($candidates as $candidate) {
            if ($candidate !== null && $candidate !== '' && is_numeric($candidate) && (float) $candidate > 0) {
                return (float) $candidate;
            }
        }

        throw new RuntimeException(
            "Unable to resolve payable amount for order #{$order->id}."
        );
    }

    protected function amountCentsFromOrder(Order $order): int
    {
        $resolvedAmount = $this->resolveOrderAmount($order);
        $amountCents = (int) round($resolvedAmount * 100);

        $this->logInfo('Paymob amount conversion', [
            'order_id' => $order->id,
            'order_number' => $order->order_number ?? null,
            'grand_total' => $order->grand_total ?? null,
            'total' => $order->total ?? null,
            'subtotal' => $order->subtotal ?? null,
            'resolved_amount' => $resolvedAmount,
            'amount_cents' => $amountCents,
        ]);

        if ($amountCents < 10) {
            throw new RuntimeException(
                "Invalid Paymob amount. Resolved order amount [{$resolvedAmount}] produced [{$amountCents}] cents."
            );
        }

        return $amountCents;
    }

    protected function assertCheckoutIntegrity(Order $order, ?Payment $payment = null): string
    {
        $orderCurrency = strtoupper(trim((string) ($order->currency ?: 'EGP')));
        $gatewayCurrency = strtoupper(trim((string) ($this->currency ?: 'EGP')));
        $paymentCurrency = $payment
            ? strtoupper(trim((string) ($payment->currency ?: $orderCurrency)))
            : $orderCurrency;
        $orderAmountCents = $this->amountCentsFromOrder($order);
        $paymentAmountCents = $payment
            ? (int) round(((float) $payment->amount) * 100)
            : $orderAmountCents;

        $integrityValid = $orderCurrency !== ''
            && $gatewayCurrency !== ''
            && hash_equals($orderCurrency, $gatewayCurrency)
            && (! $payment || (
                (int) $payment->order_id === (int) $order->id
                && $paymentCurrency !== ''
                && hash_equals($orderCurrency, $paymentCurrency)
                && $paymentAmountCents === $orderAmountCents
            ));

        if (! $integrityValid) {
            $diagnostics = [
                'order_id' => (int) $order->id,
                'payment_id' => $payment?->id,
                'order_currency' => $orderCurrency,
                'payment_currency' => $paymentCurrency,
                'gateway_currency' => $gatewayCurrency,
                'order_amount_cents' => $orderAmountCents,
                'payment_amount_cents' => $paymentAmountCents,
                'payment_order_id' => $payment?->order_id,
            ];

            $this->logWarning('Paymob checkout blocked because local payment details do not match gateway configuration.', $diagnostics);

            throw new PaymobCheckoutException(
                'Paymob checkout integrity preflight failed.',
                $diagnostics,
                __('Online payment configuration does not match this order. Please choose another payment method or contact support.')
            );
        }

        return $orderCurrency;
    }

    protected function splitCustomerName(?string $fullName): array
    {
        $fullName = trim((string) $fullName);

        if ($fullName === '') {
            return ['Customer', 'User'];
        }

        $parts = preg_split('/\s+/', $fullName) ?: [];
        $firstName = $parts[0] ?? 'Customer';
        $lastName = count($parts) > 1 ? implode(' ', array_slice($parts, 1)) : 'User';

        return [$firstName, $lastName];
    }

    protected function paymentMeta(Payment $payment): array
    {
        return is_array($payment->meta) ? $payment->meta : [];
    }

    protected function appendEvent(array $meta, string $event, string $message, array $extra = []): array
    {
        $events = $meta['events'] ?? [];
        $events[] = array_filter(array_merge([
            'event' => $event,
            'message' => $message,
            'at' => now()->toDateTimeString(),
        ], $extra), static fn ($value) => $value !== null);

        $meta['events'] = array_slice($events, -20);

        return $meta;
    }

    protected function truthy(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if ($value === null) {
            return false;
        }

        $normalized = strtolower(trim((string) $value));

        return in_array($normalized, ['1', 'true', 't', 'yes', 'y', 'on'], true);
    }

    protected function normalizeStatusValue(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = strtolower(trim((string) $value));

        return $normalized === '' ? null : $normalized;
    }

    protected function normalizeCountry(?string $country): string
    {
        $country = strtolower(trim((string) $country));

        return match ($country) {
            '', 'egypt', 'eg' => 'EG',
            'saudi arabia', 'sa', 'ksa' => 'SA',
            'united arab emirates', 'uae', 'ae' => 'AE',
            default => strlen($country) === 2 ? strtoupper($country) : 'EG',
        };
    }

    public function authenticate(): string
    {
        if (! $this->isLegacyConfigured()) {
            throw new RuntimeException('Paymob legacy iframe checkout is not fully configured.');
        }

        $this->logInfo('Paymob authentication started');

        $response = $this->post('auth/tokens', [
            'api_key' => $this->apiKey,
        ]);

        $token = $response['token'] ?? null;

        if (! $token) {
            throw new RuntimeException('Paymob auth token missing.');
        }

        $this->logInfo('Paymob authentication succeeded', [
            'token_prefix' => substr((string) $token, 0, 10) . '***',
        ]);

        return $token;
    }

    public function registerOrder(Order $order, string $authToken): int
    {
        $currency = $this->assertCheckoutIntegrity($order);
        $amountCents = $this->amountCentsFromOrder($order);

        $this->logInfo('Paymob register order started', [
            'local_order_id' => $order->id,
            'order_number' => $order->order_number ?? null,
            'amount_cents' => $amountCents,
            'currency' => $currency,
        ]);

        $response = $this->post('ecommerce/orders', [
            'auth_token' => $authToken,
            'delivery_needed' => false,
            'amount_cents' => $amountCents,
            'currency' => $currency,
            'merchant_order_id' => (string) $order->id,
            'items' => [],
        ]);

        $paymobOrderId = $response['id'] ?? null;

        if (! $paymobOrderId) {
            throw new RuntimeException('Paymob order id missing.');
        }

        $this->logInfo('Paymob register order succeeded', [
            'local_order_id' => $order->id,
            'order_number' => $order->order_number ?? null,
            'paymob_order_id' => $paymobOrderId,
            'amount_cents' => $amountCents,
        ]);

        return (int) $paymobOrderId;
    }

    public function generatePaymentKey(Order $order, string $authToken, int $paymobOrderId): string
    {
        $currency = $this->assertCheckoutIntegrity($order);
        $amountCents = $this->amountCentsFromOrder($order);

        [$firstName, $lastName] = $this->splitCustomerName($order->customer_name);

        $billingData = [
            'apartment' => 'NA',
            'email' => $order->customer_email ?: 'no-reply@example.com',
            'floor' => 'NA',
            'first_name' => $firstName,
            'street' => $order->shipping_address_line_1 ?: 'NA',
            'building' => 'NA',
            'phone_number' => $order->customer_phone ?: 'NA',
            'shipping_method' => 'NA',
            'postal_code' => $order->shipping_postal_code ?: 'NA',
            'city' => $order->shipping_city ?: 'NA',
            'country' => $this->normalizeCountry($order->shipping_country),
            'last_name' => $lastName,
            'state' => $order->shipping_state ?: 'NA',
        ];

        $this->logInfo('Paymob generate payment key started', [
            'local_order_id' => $order->id,
            'order_number' => $order->order_number ?? null,
            'paymob_order_id' => $paymobOrderId,
            'integration_id' => (int) $this->integrationId,
            'iframe_id' => $this->iframeId,
            'amount_cents' => $amountCents,
            'currency' => $currency,
            'billing_data' => $billingData,
        ]);

        $response = $this->post('acceptance/payment_keys', [
            'auth_token' => $authToken,
            'amount_cents' => $amountCents,
            'expiration' => 3600,
            'order_id' => $paymobOrderId,
            'billing_data' => $billingData,
            'currency' => $currency,
            'integration_id' => (int) $this->integrationId,
            'lock_order_when_paid' => true,
        ]);

        $paymentToken = $response['token'] ?? null;

        if (! $paymentToken) {
            throw new RuntimeException('Paymob payment token missing.');
        }

        $this->logInfo('Paymob generate payment key succeeded', [
            'local_order_id' => $order->id,
            'paymob_order_id' => $paymobOrderId,
            'payment_token_prefix' => substr((string) $paymentToken, 0, 10) . '***',
        ]);

        return $paymentToken;
    }

    protected function createUnifiedIntention(Order $order): array
    {
        $currency = $this->assertCheckoutIntegrity($order);

        if (! $this->isUnifiedConfigured()) {
            throw new RuntimeException('Paymob Unified Checkout is not fully configured.');
        }

        $amountCents = $this->amountCentsFromOrder($order);
        [$firstName, $lastName] = $this->splitCustomerName($order->customer_name);

        $payload = [
            'amount' => $amountCents,
            'currency' => $currency,
            'payment_methods' => [(int) $this->integrationId],
            'items' => [[
                'name' => 'Order ' . ($order->order_number ?: $order->id),
                'amount' => $amountCents,
                'description' => 'Dynamic e-commerce order ' . ($order->order_number ?: $order->id),
                'quantity' => 1,
            ]],
            'billing_data' => [
                'apartment' => 'NA',
                'first_name' => $firstName,
                'last_name' => $lastName,
                'street' => $order->shipping_address_line_1 ?: 'NA',
                'building' => 'NA',
                'phone_number' => $order->customer_phone ?: 'NA',
                'city' => $order->shipping_city ?: 'NA',
                'country' => $this->normalizeCountry($order->shipping_country),
                'email' => $order->customer_email ?: 'no-reply@example.com',
                'floor' => 'NA',
                'state' => $order->shipping_state ?: 'NA',
            ],
            'extras' => [
                'local_order_id' => (int) $order->id,
                'order_number' => (string) $order->order_number,
            ],
            'special_reference' => (string) $order->id,
            'expiration' => 3600,
            'notification_url' => route('payments.paymob.callback'),
            'redirection_url' => route('payments.paymob.result', $order),
        ];

        $url = $this->unifiedBaseUrl . '/v1/intention/';

        $this->logInfo('Paymob Unified Checkout intention started', [
            'local_order_id' => $order->id,
            'order_number' => $order->order_number,
            'integration_id' => (int) $this->integrationId,
            'amount_cents' => $amountCents,
            'currency' => $currency,
        ]);

        $response = $this->client()
            ->withHeaders([
                'Authorization' => 'Token ' . $this->secretKey,
                'Content-Type' => 'application/json',
            ])
            ->post($url, $payload);

        if (! $response->successful()) {
            $body = $response->json() ?: $response->body();

            $this->logError('Paymob Unified Checkout intention failed', [
                'endpoint' => 'v1/intention',
                'status' => $response->status(),
                'integration_id' => (int) $this->integrationId,
                'amount_cents' => $amountCents,
                'currency' => $this->currency,
                'response' => is_array($body) ? $this->sanitizePayloadForLogs($body) : '[non-json response]',
            ]);

            throw new PaymobCheckoutException(
                'Paymob intention creation failed.',
                [
                    'endpoint' => 'v1/intention',
                    'status' => $response->status(),
                    'integration_id' => $this->integrationId,
                    'currency' => $this->currency,
                    'amount_cents' => $amountCents,
                ],
                __('We could not open the secure payment page right now. Please try again shortly.')
            );
        }

        $data = $response->json();
        $clientSecret = (string) ($data['client_secret'] ?? '');
        $intentionId = (string) ($data['id'] ?? '');
        $paymobOrderId = (string) ($data['intention_order_id'] ?? '');

        if ($clientSecret === '' || $intentionId === '' || $paymobOrderId === '') {
            throw new PaymobCheckoutException(
                'Paymob intention response was incomplete.',
                [
                    'endpoint' => 'v1/intention',
                    'has_client_secret' => $clientSecret !== '',
                    'has_intention_id' => $intentionId !== '',
                    'has_order_id' => $paymobOrderId !== '',
                ],
                __('We could not open the secure payment page right now. Please try again shortly.')
            );
        }

        return [
            'client_secret' => $clientSecret,
            'intention_id' => $intentionId,
            'paymob_order_id' => $paymobOrderId,
        ];
    }

    protected function checkoutUnified(Order $order, ?Payment $payment = null): string
    {
        $intention = $this->createUnifiedIntention($order);
        $clientSecret = $intention['client_secret'];
        $paymobOrderId = $intention['paymob_order_id'];

        if ($payment) {
            $meta = $this->paymentMeta($payment);
            $meta['paymob_flow'] = 'unified';
            $meta['paymob_intention_id'] = $intention['intention_id'];
            $meta['paymob_order_id'] = $paymobOrderId;
            $meta['encrypted_client_secret'] = Crypt::encryptString($clientSecret);
            $meta['last_initiated_at'] = now()->toDateTimeString();
            unset($meta['payment_token'], $meta['checkout_error'], $meta['checkout_error_at'], $meta['checkout_error_context']);
            $meta = $this->appendEvent($meta, 'paymob_intention_created', 'Paymob Unified Checkout intention created.', [
                'paymob_order_id' => $paymobOrderId,
                'paymob_intention_id' => $intention['intention_id'],
            ]);

            $payment->update([
                'provider' => 'paymob',
                'provider_status' => 'initiated',
                'transaction_reference' => (string) $paymobOrderId,
                'meta' => $meta,
            ]);
        }

        $this->logInfo('Paymob Unified Checkout URL generated', [
            'local_order_id' => $order->id,
            'payment_id' => $payment?->id,
            'paymob_order_id' => $paymobOrderId,
            'paymob_intention_id' => $intention['intention_id'],
        ]);

        return $this->unifiedCheckoutUrl($clientSecret);
    }

    public function reuseCheckoutUrlIfAvailable(?Payment $payment): ?string
    {
        if (! $payment) {
            return null;
        }

        if (in_array($payment->status, [
            Payment::STATUS_PAID,
            Payment::STATUS_FAILED,
            Payment::STATUS_REFUNDED,
        ], true)) {
            return null;
        }

        $meta = $this->paymentMeta($payment);
        $lastInitiatedAt = data_get($meta, 'last_initiated_at');

        if (! $lastInitiatedAt) {
            return null;
        }

        try {
            $lastInitiated = \Carbon\Carbon::parse($lastInitiatedAt);
        } catch (\Throwable $e) {
            return null;
        }

        if ($lastInitiated->diffInMinutes(now()) > 15) {
            return null;
        }

        if ($this->checkoutMode() === 'unified') {
            $encryptedClientSecret = data_get($meta, 'encrypted_client_secret');

            if (! $encryptedClientSecret) {
                return null;
            }

            try {
                return $this->unifiedCheckoutUrl(Crypt::decryptString($encryptedClientSecret));
            } catch (\Throwable) {
                return null;
            }
        }

        $paymentToken = data_get($meta, 'payment_token');

        return $paymentToken ? $this->checkoutUrlFromToken($paymentToken) : null;
    }

    public function checkoutUrl(Order $order, ?Payment $payment = null): string
    {
        $this->assertCheckoutIntegrity($order, $payment);

        $this->logInfo('Paymob checkout flow started', [
            'local_order_id' => $order->id,
            'order_number' => $order->order_number ?? null,
            'payment_id' => $payment?->id,
        ]);

        $reusedUrl = $this->reuseCheckoutUrlIfAvailable($payment);
        if ($reusedUrl) {
            $this->logInfo('Paymob checkout URL reused from existing checkout session', [
                'local_order_id' => $order->id,
                'payment_id' => $payment?->id,
                'checkout_mode' => $this->checkoutMode(),
            ]);

            return $reusedUrl;
        }

        if ($this->checkoutMode() === 'unified') {
            return $this->checkoutUnified($order, $payment);
        }

        if ($this->checkoutMode() !== 'legacy_iframe') {
            throw new RuntimeException('Paymob is not fully configured yet.');
        }

        $authToken = $this->authenticate();

        $existingPaymobOrderId = null;
        $meta = [];

        if ($payment) {
            $meta = $this->paymentMeta($payment);
            $existingPaymobOrderId = data_get($meta, 'paymob_order_id');
        }

        $paymobOrderId = $existingPaymobOrderId
            ? (int) $existingPaymobOrderId
            : $this->registerOrder($order, $authToken);

        if ($payment && ! $existingPaymobOrderId) {
            $meta['paymob_order_id'] = $paymobOrderId;
            $meta = $this->appendEvent($meta, 'paymob_order_registered', 'Paymob order registration completed.', [
                'paymob_order_id' => $paymobOrderId,
            ]);

            $payment->update([
                'provider' => 'paymob',
                'provider_status' => $payment->provider_status ?: 'initiated',
                'transaction_reference' => (string) $paymobOrderId,
                'meta' => $meta,
            ]);

            $payment->refresh();
            $meta = $this->paymentMeta($payment);
        }

        $paymentToken = $this->generatePaymentKey($order, $authToken, $paymobOrderId);

        if ($payment) {
            $meta = $this->paymentMeta($payment);
            $meta['payment_token'] = $paymentToken;
            $meta['last_initiated_at'] = now()->toDateTimeString();
            $meta['paymob_payment_key_created_at'] = now()->toDateTimeString();
            unset($meta['checkout_error']);
            unset($meta['checkout_error_at']);
            unset($meta['checkout_error_context']);
            $meta = $this->appendEvent($meta, 'paymob_checkout_started', 'Customer was redirected to the Paymob hosted checkout.', [
                'paymob_order_id' => $paymobOrderId,
            ]);

            $payment->update([
                'provider' => 'paymob',
                'provider_status' => 'initiated',
                'transaction_reference' => (string) $paymobOrderId,
                'meta' => $meta,
            ]);
        }

        $this->logInfo('Paymob checkout flow completed', [
            'local_order_id' => $order->id,
            'payment_id' => $payment?->id,
            'paymob_order_id' => $paymobOrderId,
            'iframe_id' => $this->iframeId,
        ]);

        return $this->checkoutUrlFromToken($paymentToken);
    }

    /**
     * One field contract for both HMAC verification and financial decisions.
     * No unsigned aliases or envelope values can fill missing signed fields.
     */
    protected function canonicalCallbackFields(array $payload): ?array
    {
        $nested = array_key_exists('obj', $payload);
        if ($nested && (! is_array($payload['obj']) || $payload['obj'] === [])) {
            return null;
        }

        $source = $nested ? $payload['obj'] : $payload;
        $names = [
            'amount_cents', 'created_at', 'currency', 'error_occured',
            'has_parent_transaction', 'id', 'integration_id', 'is_3d_secure',
            'is_auth', 'is_capture', 'is_refunded', 'is_standalone_payment',
            'is_voided', 'order', 'owner', 'pending', 'source_data.pan',
            'source_data.sub_type', 'source_data.type', 'success',
        ];
        $flags = [
            'error_occured', 'has_parent_transaction', 'is_3d_secure', 'is_auth',
            'is_capture', 'is_refunded', 'is_standalone_payment', 'is_voided',
            'pending', 'success',
        ];
        $fields = [];

        foreach ($names as $name) {
            $values = [];
            if ($name === 'order') {
                if ($nested) {
                    if (is_array($source['order'] ?? null) && array_key_exists('id', $source['order'])) {
                        $values[] = $source['order']['id'];
                    }
                } else {
                    foreach (['order', 'order_id'] as $key) {
                        if (array_key_exists($key, $source)) {
                            $values[] = $source[$key];
                        }
                    }
                }
            } elseif (str_starts_with($name, 'source_data.')) {
                $key = substr($name, strlen('source_data.'));
                if (is_array($source['source_data'] ?? null) && array_key_exists($key, $source['source_data'])) {
                    $values[] = $source['source_data'][$key];
                }
                if (! $nested) {
                    foreach ([$name, str_replace('.', '_', $name)] as $alias) {
                        if (array_key_exists($alias, $source)) {
                            $values[] = $source[$alias];
                        }
                    }
                }
            } elseif (array_key_exists($name, $source)) {
                $values[] = $source[$name];
            }

            if ($values === []) {
                return null;
            }

            $normalized = [];
            foreach ($values as $value) {
                if (in_array($name, $flags, true)) {
                    if (in_array($value, [true, 1, '1', 'true'], true)) {
                        $normalized[] = 'true';
                    } elseif (in_array($value, [false, 0, '0', 'false'], true)) {
                        $normalized[] = 'false';
                    } else {
                        return null;
                    }
                } elseif (is_string($value) || is_int($value)) {
                    $normalized[] = (string) $value;
                } elseif ($value === null && str_starts_with($name, 'source_data.')) {
                    $normalized[] = '';
                } else {
                    return null;
                }
            }

            if (count(array_unique($normalized)) !== 1) {
                return null;
            }
            $fields[$name] = $normalized[0];
        }

        if (! preg_match('/^(0|[1-9][0-9]*)$/D', $fields['amount_cents'])
            || ! preg_match('/^[1-9][0-9]*$/D', $fields['order'])
            || ! preg_match('/^[1-9][0-9]*$/D', $fields['integration_id'])
            || ! preg_match('/^[A-Z]{3}$/D', $fields['currency'])
            || $fields['id'] === '' || trim($fields['id']) !== $fields['id']
            || $fields['created_at'] === '' || $fields['owner'] === '') {
            return null;
        }

        return $fields;
    }

    protected function validateHmac(array $fields, mixed $providedHmac): ?bool
    {
        if ($this->hmacSecret === '') {
            return null;
        }
        if (! is_string($providedHmac) || ! preg_match('/^[a-fA-F0-9]{128}$/D', $providedHmac)) {
            return false;
        }

        $calculated = hash_hmac('sha512', implode('', $fields), $this->hmacSecret);

        return hash_equals($calculated, strtolower($providedHmac));
    }

    /**
     * Current stored provider order identity, not a reconstructed retry history.
     * Both checkout implementations store this value on the payment.
     */
    protected function resolvePaymentFromFields(array $fields): ?Payment
    {
        $matches = Payment::query()
            ->where('provider', 'paymob')
            ->where('meta->paymob_order_id', $fields['order'])
            ->limit(2)
            ->get();

        return $matches->count() === 1 ? $matches->first() : null;
    }

    public function handleCallback(array $payload): array
    {
        $fields = $this->canonicalCallbackFields($payload);
        $hmacValid = $fields === null ? false : $this->validateHmac($fields, $payload['hmac'] ?? null);
        $rejected = [
            'valid' => false,
            'success' => false,
            'pending' => false,
            'message' => 'Invalid or unmatched Paymob callback.',
            'order' => null,
            'payment' => null,
            'provider_status' => 'rejected',
            'transaction_id' => null,
            'paymob_order_id' => null,
            'merchant_order_id' => null,
            'hmac_valid' => $hmacValid,
            'data' => [],
        ];

        if ($hmacValid !== true) {
            $this->logWarning('Paymob callback rejected because signature or signed fields were invalid.');
            return $rejected;
        }

        $payment = $this->resolvePaymentFromFields($fields);
        $order = $payment?->order;
        $expectedAmount = $payment ? (string) (int) round(((float) $payment->amount) * 100) : null;
        $expectedCurrency = strtoupper((string) ($payment?->currency ?? ''));

        if (! $payment || ! $order
            || $payment->method !== Order::PAYMENT_METHOD_ONLINE
            || $order->payment_method !== Order::PAYMENT_METHOD_ONLINE
            || (string) data_get($payment->meta, 'paymob_order_id') !== $fields['order']
            || $fields['amount_cents'] !== $expectedAmount
            || $fields['currency'] !== $expectedCurrency
            || $fields['currency'] !== strtoupper((string) $order->currency)
            || $this->integrationId === ''
            || ! hash_equals($this->integrationId, $fields['integration_id'])) {
            $this->logWarning('Paymob callback rejected because signed payment identity or integrity checks failed.');
            return $rejected;
        }

        $success = $fields['success'] === 'true';
        $pending = $fields['pending'] === 'true';
        $isVoided = $fields['is_voided'] === 'true';
        $isRefunded = $fields['is_refunded'] === 'true';
        $errorOccured = $fields['error_occured'] === 'true';

        $providerStatus = $isRefunded ? 'refunded'
            : ($isVoided ? 'voided'
                : ($success ? 'paid'
                    : ($pending ? 'pending' : ($errorOccured ? 'declined' : 'failed'))));

        return [
            'valid' => true,
            'success' => $success,
            'pending' => ! $success && $pending,
            'message' => $success ? 'Callback processed successfully.' : 'Callback processed with non-successful status.',
            'order' => $order,
            'payment' => $payment,
            'provider_status' => $providerStatus,
            'provider_refunded' => $isRefunded,
            'provider_voided' => $isVoided,
            // The cumulative refund amount is not in the signed field contract.
            'provider_refunded_amount_cents' => null,
            'transaction_id' => $fields['id'],
            'paymob_order_id' => $fields['order'],
            'merchant_order_id' => null,
            'response_code' => null,
            'response_message' => null,
            'hmac_valid' => true,
            'callback_identity' => [
                'order_id' => (string) $order->id,
                'payment_id' => (string) $payment->id,
                'provider_order_id' => $fields['order'],
                'amount_cents' => $fields['amount_cents'],
                'currency' => $fields['currency'],
            ],
            'data' => [],
        ];
    }
}
