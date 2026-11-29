<?php

namespace App\Http\Controllers\Admin;

use App\Contracts\Services\WhatsAppServiceInterface;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\WebsiteSetting;
use App\Models\WhatsAppLog;
use App\Services\Commerce\NotificationActionSafetyService;
use App\Services\Commerce\StoreSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use App\Support\NotificationPrivacy;
use App\Services\Commerce\WhatsAppRecipientPolicy;
use App\Support\NotificationActionFeedback as Feedback;
use Illuminate\Http\Response;

class WhatsAppSettingsController extends Controller
{
    public function __construct(
        protected StoreSettingsService $settingsService,
        protected WhatsAppServiceInterface $whatsAppService,
        protected NotificationActionSafetyService $notificationActionSafetyService,
    ) {
    }

    public function edit(Request $request): Response
    {
        $storeSettings = $this->settingsService->all();

        $filters = NotificationPrivacy::filters($request, true);
        $logs = WhatsAppLog::query()
            ->select(NotificationPrivacy::WHATSAPP_COLUMNS)
            ->with('order:id,order_number')
            ->when(isset($filters['log_id']), fn ($query) => $query->whereKey($filters['log_id']))
            ->when(isset($filters['order_id']), fn ($query) => $query->where('order_id', $filters['order_id']))
            ->when(isset($filters['status']), fn ($query) => $query->where('status', $filters['status']))
            ->when(isset($filters['message_type']), fn ($query) => $query->where('message_type', $filters['message_type']))
            ->latest()
            ->paginate(15, ['*'], 'page', $filters['page'] ?? 1)
            ->appends(array_diff_key($filters, ['page' => true]))
            ->through(NotificationPrivacy::whatsapp(...));

        $summary = [
            'total' => WhatsAppLog::query()->count(),
            'sent' => WhatsAppLog::query()->where('status', WhatsAppLog::STATUS_SENT)->count(),
            'failed' => WhatsAppLog::query()->where('status', WhatsAppLog::STATUS_FAILED)->count(),
            'skipped' => WhatsAppLog::query()->where('status', WhatsAppLog::STATUS_SKIPPED)->count(),
            'pending' => WhatsAppLog::query()->where('status', WhatsAppLog::STATUS_PENDING)->count(),
        ];

        $messageTypeSummary = [
            'order_confirmation' => WhatsAppLog::query()->where('message_type', 'order_confirmation')->count(),
            'order_status_update' => WhatsAppLog::query()->where('message_type', 'order_status_update')->count(),
            'delivery_update' => WhatsAppLog::query()->where('message_type', 'delivery_update')->count(),
        ];

        $recentOrders = Order::query()
            ->select('id', 'order_number')
            ->latest('id')
            ->limit(20)
            ->get()->map(NotificationPrivacy::orderOption(...));

        return response()->view('admin.settings.whatsapp', compact('storeSettings', 'logs', 'summary', 'messageTypeSummary', 'recentOrders', 'filters'), 200, NotificationPrivacy::HEADERS);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'whatsapp_enabled' => ['nullable', 'boolean'],
            'whatsapp_default_provider' => ['required', 'string', 'max:50'],
            'whatsapp_feature_order_confirmation' => ['nullable', 'boolean'],
            'whatsapp_feature_order_status_update' => ['nullable', 'boolean'],
            'whatsapp_feature_delivery_update' => ['nullable', 'boolean'],
            'whatsapp_fallback_locale' => ['required', 'in:ar,en'],
            'whatsapp_queue_enabled' => ['nullable', 'boolean'],
            'whatsapp_queue_connection' => ['nullable', 'string', 'max:100'],
            'whatsapp_queue_queue' => ['nullable', 'string', 'max:100'],
            'whatsapp_queue_tries' => ['nullable', 'integer', 'min:1', 'max:20'],
            'whatsapp_queue_backoff_seconds' => ['nullable', 'integer', 'min:0', 'max:3600'],
            'whatsapp_queue_timeout' => ['nullable', 'integer', 'min:10', 'max:600'],
            'whatsapp_duplicate_window_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'whatsapp_rate_limit_window_minutes' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'whatsapp_rate_limit_max_attempts' => ['nullable', 'integer', 'min:1', 'max:100'],

            'whatsapp_meta_base_url' => ['nullable', 'url', 'max:255'],
            'whatsapp_meta_graph_version' => ['required', 'string', 'max:30'],
            'whatsapp_meta_phone_number_id' => ['nullable', 'string', 'max:100'],
            'whatsapp_meta_business_account_id' => ['nullable', 'string', 'max:100'],
            'whatsapp_meta_timeout' => ['nullable', 'integer', 'min:5', 'max:120'],

            'whatsapp_template_order_confirmation_name_ar' => ['nullable', 'string', 'max:191'],
            'whatsapp_template_order_confirmation_name_en' => ['nullable', 'string', 'max:191'],
            'whatsapp_template_order_confirmation_language_ar' => ['required', 'string', 'max:20'],
            'whatsapp_template_order_confirmation_language_en' => ['required', 'string', 'max:20'],

            'whatsapp_template_order_status_update_name_ar' => ['nullable', 'string', 'max:191'],
            'whatsapp_template_order_status_update_name_en' => ['nullable', 'string', 'max:191'],
            'whatsapp_template_order_status_update_language_ar' => ['required', 'string', 'max:20'],
            'whatsapp_template_order_status_update_language_en' => ['required', 'string', 'max:20'],

            'whatsapp_template_delivery_update_name_ar' => ['nullable', 'string', 'max:191'],
            'whatsapp_template_delivery_update_name_en' => ['nullable', 'string', 'max:191'],
            'whatsapp_template_delivery_update_language_ar' => ['required', 'string', 'max:20'],
            'whatsapp_template_delivery_update_language_en' => ['required', 'string', 'max:20'],
        ]);

        foreach ([
            'whatsapp_enabled',
            'whatsapp_feature_order_confirmation',
            'whatsapp_feature_order_status_update',
            'whatsapp_feature_delivery_update',
            'whatsapp_queue_enabled',
        ] as $booleanField) {
            $data[$booleanField] = $request->boolean($booleanField) ? '1' : '0';
        }

        $data['whatsapp_meta_base_url'] = ($data['whatsapp_meta_base_url'] ?? null) ?: 'https://graph.facebook.com';
        $data['whatsapp_meta_timeout'] = (string) ($data['whatsapp_meta_timeout'] ?? 20);
        $data['whatsapp_queue_tries'] = (string) ($data['whatsapp_queue_tries'] ?? 3);
        $data['whatsapp_queue_backoff_seconds'] = (string) ($data['whatsapp_queue_backoff_seconds'] ?? 30);
        $data['whatsapp_queue_timeout'] = (string) ($data['whatsapp_queue_timeout'] ?? 120);
        $data['whatsapp_duplicate_window_minutes'] = (string) ($data['whatsapp_duplicate_window_minutes'] ?? 30);
        $data['whatsapp_rate_limit_window_minutes'] = (string) ($data['whatsapp_rate_limit_window_minutes'] ?? 15);
        $data['whatsapp_rate_limit_max_attempts'] = (string) ($data['whatsapp_rate_limit_max_attempts'] ?? 5);

        $this->settingsService->save($data);

        WebsiteSetting::query()
            ->whereIn('key', StoreSettingsService::sensitiveSettingKeys())
            ->delete();

        return Feedback::response('success', __('WhatsApp settings were saved successfully.'));
    }

    public function retry(WhatsAppLog $log): RedirectResponse
    {
        if (! WhatsAppRecipientPolicy::allows()) {
            return Feedback::response('error', WhatsAppRecipientPolicy::feedback());
        }
        $inspection = $this->notificationActionSafetyService->inspectWhatsAppRetry($log);

        if (! ($inspection['allowed'] ?? false)) {
            return Feedback::response('error', Feedback::guardMessage($inspection));
        }

        $retried = $this->whatsAppService->retry($log);

        return $this->whatsAppResultResponse(
            $retried
        );
    }


    public function testSend(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'phone' => ['required', 'string', 'max:30'],
            'locale' => ['required', 'in:ar,en'],
            'message_type' => ['required', 'in:order_confirmation,order_status_update,delivery_update'],
            'order_id' => ['nullable', 'integer', 'exists:orders,id'],
        ]);

        if (! WhatsAppRecipientPolicy::allows()) {
            return Feedback::response('error', WhatsAppRecipientPolicy::feedback());
        }
        $order = isset($validated['order_id'])
            ? Order::query()->findOrFail($validated['order_id'])
            : Order::query()->latest('id')->first();

        if (! $order) {
            return Feedback::response('error', __('Create at least one order before running a WhatsApp test send.'));
        }

        $meta = (array) ($order->meta ?? []);
        $meta['locale'] = $validated['locale'];
        $order->customer_phone = $validated['phone'];
        $order->meta = $meta;

        $result = match ($validated['message_type']) {
            'order_confirmation' => $this->whatsAppService->sendOrderConfirmation($order),
            'order_status_update' => $this->whatsAppService->sendOrderStatusUpdate($order),
            'delivery_update' => $this->whatsAppService->sendDeliveryUpdate($order),
        };

        return $this->whatsAppResultResponse(
            $result
        );
    }

    public function resendOrderEvent(Order $order, Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'message_type' => ['required', 'in:order_confirmation,order_status_update,delivery_update'],
        ]);

        if (! WhatsAppRecipientPolicy::allows()) {
            return Feedback::response('error', WhatsAppRecipientPolicy::feedback());
        }
        $result = match ($validated['message_type']) {
            'order_confirmation' => $this->whatsAppService->sendOrderConfirmation($order),
            'order_status_update' => $this->whatsAppService->sendOrderStatusUpdate($order),
            'delivery_update' => $this->whatsAppService->sendDeliveryUpdate($order),
        };

        return $this->whatsAppResultResponse(
            $result
        );
    }

    public function sendOrderEvent(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'message_type' => ['required', 'in:order_confirmation,order_status_update,delivery_update'],
        ]);

        $order = Order::query()->findOrFail($validated['order_id']);

        if (! WhatsAppRecipientPolicy::allows()) {
            return Feedback::response('error', WhatsAppRecipientPolicy::feedback());
        }
        $result = match ($validated['message_type']) {
            'order_confirmation' => $this->whatsAppService->sendOrderConfirmation($order),
            'order_status_update' => $this->whatsAppService->sendOrderStatusUpdate($order),
            'delivery_update' => $this->whatsAppService->sendDeliveryUpdate($order),
        };

        return $this->whatsAppResultResponse(
            $result
        );
    }

    protected function whatsAppResultResponse(?WhatsAppLog $log): RedirectResponse
    {
        if ($log && $log->status === WhatsAppLog::STATUS_SENT) {
            return Feedback::response('success', Feedback::whatsappRecorded());
        }

        return Feedback::response('error', Feedback::whatsappFailure($log));
    }
}
