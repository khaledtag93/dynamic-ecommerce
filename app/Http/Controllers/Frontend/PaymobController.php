<?php

namespace App\Http\Controllers\Frontend;

use App\Exceptions\PaymobCheckoutException;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Commerce\PaymentService;
use App\Services\Payments\PaymobGatewayService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class PaymobController extends Controller
{
    protected string $logChannel = 'payments';
    protected PaymobGatewayService $gateway;
    protected PaymentService $paymentService;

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

    public function __construct(
        PaymobGatewayService $gateway,
        PaymentService $paymentService
    ) {
        $this->gateway = $gateway;
        $this->paymentService = $paymentService;
    }

    protected function storeCheckoutFailure(Payment $payment, \Throwable $e): void
    {
        DB::transaction(function () use ($payment, $e) {
            Order::query()->whereKey($payment->order_id)->lockForUpdate()->firstOrFail();
            $fresh = Payment::query()->whereKey($payment->id)
                ->where('order_id', $payment->order_id)->lockForUpdate()->firstOrFail();
            if (in_array($fresh->status, [Payment::STATUS_PAID, Payment::STATUS_REFUNDED], true)) {
                return;
            }
            $meta = $fresh->meta ?? [];
            $meta['checkout_error'] = $e instanceof PaymobCheckoutException
                ? $e->getMessage() : 'Payment initiation could not be completed.';
            $meta['checkout_error_at'] = now()->toDateTimeString();
            $meta['checkout_error_context'] = $e instanceof PaymobCheckoutException
                ? $e->diagnostics()
                : ['exception' => get_class($e)];

            // An older failing request must not replace the state of a newer
            // issued attempt. Record diagnostics, not a new financial result.
            $updates = ['meta' => $meta];
            if (! data_get($meta, 'paymob_attempts.active_attempt_id')) {
                $updates['provider_status'] = 'initiation_failed';
                $updates['notes'] = __('The secure payment page could not be opened. Please contact support.');
            }
            $fresh->update($updates);
        });
    }

    public function redirect(Order $order)
    {
        abort_unless((int) $order->user_id === (int) auth()->id(), 404);

        try {
            $this->logInfo('Paymob redirect flow started', [
                'order_id' => $order->id,
                'order_number' => $order->order_number ?? null,
                'user_id' => auth()->id(),
                'gateway_diagnostics' => $this->gateway->configurationDiagnostics(),
            ]);

            $payment = $order->payments()->whereNull('meta->paymob_reconciliation->original_payment_id')->latest('id')->first();

            if (! $payment) {
                $this->logWarning('Paymob redirect aborted: no payment record found', [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number ?? null,
                ]);

                return redirect()
                    ->route('orders.success', $order)
                    ->with('error', __('No payment record was found for this order.'));
            }

            if (
                $payment->status === Payment::STATUS_PAID
                || $order->payment_status === Order::PAYMENT_STATUS_PAID
            ) {
                $this->logInfo('Paymob redirect skipped: order already paid', [
                    'order_id' => $order->id,
                    'payment_id' => $payment->id,
                    'payment_status' => $payment->status,
                    'order_payment_status' => $order->payment_status,
                ]);

                return redirect()
                    ->route('payments.paymob.result', $order)
                    ->with('success', __('This order is already marked as paid.'));
            }

            $claimToken = $this->paymentService->claimOnlineCheckoutInitiation($payment);

            if (! $claimToken) {
                $payment = $payment->fresh();
                $order = $order->fresh();

                if (! $order->can_retry_online_payment) {
                    return redirect()
                        ->route('payments.paymob.result', $order)
                        ->with(
                            $order->payment_status === Order::PAYMENT_STATUS_PAID ? 'success' : 'status',
                            $order->payment_status === Order::PAYMENT_STATUS_PAID
                                ? __('This order is already marked as paid.')
                                : __('This order is not eligible for another online payment attempt.')
                        );
                }

                $reusedUrl = $this->gateway->reuseCheckoutUrlIfAvailable($payment);

                if ($reusedUrl) {
                    $this->logInfo('Paymob checkout URL reused while another retry request was already handled', [
                        'order_id' => $order->id,
                        'payment_id' => $payment->id,
                    ]);

                    return redirect()->away($reusedUrl);
                }

                return redirect()
                    ->route('payments.paymob.result', $order)
                    ->with('status', __('A secure payment session is already being prepared. Please wait a moment and try again.'));
            }

            try {
                $payment = $this->paymentService->prepareOnlineRetry($order, $payment->fresh());
                $order = $order->fresh();

                if (! $order->can_retry_online_payment) {
                    return redirect()
                        ->route('payments.paymob.result', $order)
                        ->with(
                            $order->payment_status === Order::PAYMENT_STATUS_PAID ? 'success' : 'status',
                            $order->payment_status === Order::PAYMENT_STATUS_PAID
                                ? __('This order is already marked as paid.')
                                : __('This order is not eligible for another online payment attempt.')
                        );
                }

                $reusedUrl = $this->gateway->reuseCheckoutUrlIfAvailable($payment);

                if ($reusedUrl) {
                    $this->logInfo('Paymob checkout URL reused', [
                        'order_id' => $order->id,
                        'payment_id' => $payment->id,
                    ]);

                    return redirect()->away($reusedUrl);
                }

                $url = $this->gateway->checkoutUrl(
                    $order->loadMissing('items', 'payments'),
                    $payment,
                    $claimToken
                );

                $this->logInfo('Paymob redirect URL generated successfully', [
                    'order_id' => $order->id,
                    'payment_id' => $payment->id,
                ]);

                return redirect()->away($url);
            } finally {
                $this->paymentService->releaseOnlineCheckoutInitiation($payment, $claimToken);
            }
        } catch (ValidationException $e) {
            $this->logWarning('Paymob redirect blocked by stock reservation validation', [
                'order_id' => $order->id,
                'order_number' => $order->order_number ?? null,
                'user_id' => auth()->id(),
                'errors' => $e->errors(),
            ]);

            return redirect()
                ->route('payments.paymob.result', $order)
                ->with('error', $e->errors()['payment'][0] ?? __('Stock is no longer available for this order. Please review the order or contact support.'));
        } catch (\Throwable $e) {
            if (isset($payment)) {
                $this->storeCheckoutFailure($payment, $e);
            }

            $this->logError('Paymob redirect flow failed', [
                'order_id' => $order->id,
                'order_number' => $order->order_number ?? null,
                'user_id' => auth()->id(),
                'exception_class' => get_class($e),
                'message' => $e->getMessage(),
                'diagnostics' => $e instanceof PaymobCheckoutException ? $e->diagnostics() : null,
                'trace' => $e->getTraceAsString(),
            ]);

            report($e);

            return redirect()
                ->route('payments.paymob.result', $order)
                ->with('error', $e instanceof PaymobCheckoutException
                    ? $e->userMessage()
                    : __('Unable to start online payment right now. Please try again or choose another payment method.'));
        }
    }

    public function callback(Request $request)
    {
        $payload = $request->all();
        $isBrowserFlow = $request->isMethod('get');

        try {
            $this->logInfo('Paymob callback route hit', [
                'method' => $request->method(),
                'has_hmac' => $request->filled('hmac'),
                'has_obj' => is_array($payload['obj'] ?? null),
                'ip' => $request->ip(),
            ]);

            $result = $this->gateway->handleCallback($payload);

            $this->logInfo('Paymob callback resolved', [
                'success' => $result['success'] ?? null,
                'pending' => $result['pending'] ?? null,
                'provider_status' => $result['provider_status'] ?? null,
                'transaction_id' => $result['transaction_id'] ?? null,
                'paymob_order_id' => $result['paymob_order_id'] ?? null,
                'merchant_order_id' => $result['merchant_order_id'] ?? null,
                'message' => $result['message'] ?? null,
                'hmac_valid' => $result['hmac_valid'] ?? null,
            ]);

            $payment = $result['payment'] ?? null;
            $order = $result['order'] ?? optional($payment)->order;

            if ($payment && $order && ($result['valid'] ?? false) === true) {
                $context = [
                    'transaction_id' => $result['transaction_id'] ?? null,
                    'raw' => [
                        'transaction_id' => $result['transaction_id'] ?? null,
                        'paymob_order_id' => $result['paymob_order_id'] ?? null,
                        'merchant_order_id' => $result['merchant_order_id'] ?? null,
                        'provider_status' => $result['provider_status'] ?? null,
                        'provider_refunded_amount_cents' => $result['provider_refunded_amount_cents'] ?? null,
                        'response_code' => $result['response_code'] ?? null,
                        'response_message' => $result['response_message'] ?? null,
                        'hmac_valid' => $result['hmac_valid'] ?? null,
                    ],
                    'provider_status' => $result['provider_status'] ?? 'pending',
                    'provider_refunded' => (bool) ($result['provider_refunded'] ?? false),
                    'provider_voided' => (bool) ($result['provider_voided'] ?? false),
                    'provider_refunded_amount_cents' => is_numeric($result['provider_refunded_amount_cents'] ?? null)
                        ? max(0, (int) $result['provider_refunded_amount_cents'])
                        : null,
                    'hmac_valid' => $result['hmac_valid'] ?? null,
                    'paymob_order_id' => $result['paymob_order_id'] ?? null,
                    'response_code' => $result['response_code'] ?? null,
                    'response_message' => $result['response_message'] ?? null,
                    'notes' => $result['message'] ?? __('Payment result received from gateway.'),
                ];

                if (isset($result['callback_identity'])) {
                    $context['paymob_callback_identity'] = $result['callback_identity'];
                }

                $providerReversal = (bool) ($result['provider_refunded'] ?? false)
                    || (bool) ($result['provider_voided'] ?? false);

                if ($providerReversal) {
                    $this->paymentService->markAsFailed($payment, $context);
                } elseif ($result['success'] ?? false) {
                    $this->paymentService->markAsPaid($payment, $context);
                } elseif ($result['pending'] ?? false) {
                    $this->paymentService->markAsPending($payment, $context);
                } else {
                    $this->paymentService->markAsFailed($payment, $context);
                }

                $freshPayment = $payment->fresh();
                $freshOrder = $order->fresh();
                $reviewRequired = data_get($freshPayment?->meta, 'paymob_attempts.needs_attention') === true;
                $transitionMatches = (string) data_get($freshPayment?->meta, 'last_gateway_transition.transaction_id')
                    === (string) ($result['transaction_id'] ?? '');
                $neutralResult = $reviewRequired || (isset($result['callback_identity']) && ! $transitionMatches);
                $customerMessage = $neutralResult
                    ? __('Payment result received. Please contact support if any amount was deducted.')
                    : ($result['message'] ?? __('Payment result received.'));

                $this->logInfo('Paymob payment sync applied', [
                    'payment_id' => $payment->id,
                    'order_id' => $order->id,
                    'payment_status' => $freshPayment?->status,
                    'provider_status' => $freshPayment?->provider_status,
                    'order_payment_status' => $freshOrder?->payment_status,
                ]);

                if ($isBrowserFlow) {
                    return redirect()
                        ->route('payments.paymob.result', $order)
                        ->with(
                            ($providerReversal || $neutralResult) ? 'warning' : (($result['success'] ?? false) ? 'success' : (($result['pending'] ?? false) ? 'info' : 'error')),
                            $customerMessage
                        );
                }

                return response()->json([
                    'status' => 'ok',
                    'payment_status' => $freshPayment?->status,
                    'order_payment_status' => $freshOrder?->payment_status,
                    'provider_status' => $freshPayment?->provider_status,
                    'message' => $customerMessage,
                ]);
            }

            $this->logWarning('Paymob callback unresolved', [
                'message' => $result['message'] ?? null,
                'method' => $request->method(),
                'has_hmac' => $request->filled('hmac'),
                'has_obj' => is_array($payload['obj'] ?? null),
                'payload_keys' => array_slice(array_keys($payload), 0, 30),
            ]);

            if ($isBrowserFlow) {
                return redirect()
                    ->route('frontend.home')
                    ->with('error', $result['message'] ?? __('Unable to resolve payment result.'));
            }

            return response()->json([
                'status' => 'error',
                'message' => $result['message'] ?? 'Unable to resolve payment result.',
            ], 400);
        } catch (\Throwable $e) {
            $this->logError('Paymob callback processing failed', [
                'method' => $request->method(),
                'path' => $request->path(),
                'has_hmac' => $request->filled('hmac'),
                'has_obj' => is_array($payload['obj'] ?? null),
                'payload_keys' => array_slice(array_keys($payload), 0, 30),
                'exception_class' => get_class($e),
                'message' => $e->getMessage(),
            ]);

            report($e);

            if ($isBrowserFlow) {
                return redirect()
                    ->route('frontend.home')
                    ->with('error', __('We could not verify the payment result right now. Please contact support if any amount was deducted.'));
            }

            return response()->json([
                'status' => 'error',
                'message' => 'Callback processing failed.',
            ], 500);
        }
    }

    public function result(Order $order)
    {
        abort_unless((int) $order->user_id === (int) auth()->id(), 404);

        try {
            $order->load(['items', 'payments']);

            $payment = $order->payments()->whereNull('meta->paymob_reconciliation->original_payment_id')->latest('id')->first();

            if (! $payment) {
                $this->logWarning('Paymob result page opened without payment record', [
                    'order_id' => $order->id,
                    'order_number' => $order->order_number ?? null,
                    'user_id' => auth()->id(),
                ]);

                return redirect()
                    ->route('orders.success', $order)
                    ->with('error', __('Payment record was not found.'));
            }

            $status = $payment->status;
            $checkoutDiagnostics = data_get($payment->meta, 'checkout_error_context', []);

            $this->logInfo('Paymob result page rendered', [
                'order_id' => $order->id,
                'payment_id' => $payment->id,
                'status' => $status,
                'provider_status' => $payment->provider_status,
                'checkout_diagnostics' => $checkoutDiagnostics,
            ]);

            return view('frontend.payments.paymob-result', compact('order', 'payment', 'status', 'checkoutDiagnostics'));
        } catch (\Throwable $e) {
            $this->logError('Paymob result page failed', [
                'order_id' => $order->id,
                'order_number' => $order->order_number ?? null,
                'user_id' => auth()->id(),
                'exception_class' => get_class($e),
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            report($e);

            return redirect()
                ->route('frontend.home')
                ->with('error', __('Unable to display the payment result right now.'));
        }
    }
}
