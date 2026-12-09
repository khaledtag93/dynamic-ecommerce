<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ShippingMethod;
use App\Models\ShippingRate;
use App\Services\Commerce\StoreSettingsService;
use App\Services\Commerce\MerchantSaleReviewService;
use App\Support\MerchantControlCenter;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class MerchantControlCenterController extends Controller
{
    public function __invoke(Request $request, StoreSettingsService $settingsService, MerchantSaleReviewService $saleReview): View
    {
        $groups = MerchantControlCenter::groups($request->user());
        abort_if($groups === [], 403);

        $canReviewSale = MerchantSaleReviewService::canReview($request->user());
        abort_if($request->hasAny(['review_search','review_product','review_variant','review_delivery','review_city','review_country','review_payment','review_run']) && ! $canReviewSale, 403);
        $review = $canReviewSale ? $saleReview->review($request) : null;
        $operationalTasks = $saleReview->operationalTasks($request->user());
        $settings = $settingsService->all();
        $flags = static function (array $keys) use ($settings): array {
            $rows = [];
            foreach ($keys as $key => $label) {
                $rows[] = ['label' => $label, 'enabled' => filter_var($settings[$key] ?? false, FILTER_VALIDATE_BOOLEAN)];
            }
            return $rows;
        };

        // Only project the allowlisted fields for sections the viewer may manage.
        $cards = [];
        if ($request->user()->hasPermission('settings.manage')) {
            $cards['branding'] = ['kind'=>'Presentation visibility', 'flags'=>$flags([
                'show_home_hero'=>'Show hero', 'show_home_manual_featured_products'=>'Show manual featured',
                'show_home_featured_products'=>'Show featured', 'show_home_latest_products'=>'Show latest',
                'show_home_on_sale_products'=>'Show on sale', 'show_home_best_sellers'=>'Show best sellers',
                'show_home_featured_categories'=>'Show featured categories', 'show_home_categories'=>'Show categories',
                'show_home_promo_banners'=>'Show promo banners', 'show_home_trust_blocks'=>'Show trust blocks',
                'show_home_promo_banner'=>'Keep legacy promo block',
            ]), 'section'=>'homepage'];
            $cards['content'] = ['kind'=>'Presentation visibility', 'flags'=>$flags([
                'footer_show_shop'=>'Shop links', 'footer_show_policies'=>'Policy links',
                'footer_show_categories'=>'Category links', 'footer_show_support'=>'Support links',
                'footer_show_trust'=>'Trust content', 'footer_show_experience_note'=>'Experience note',
                'footer_show_whatsapp'=>'WhatsApp link', 'footer_show_website'=>'Website link',
                'footer_show_social'=>'Social links',
            ]), 'section'=>'footer'];
            $activeMethods = ShippingMethod::query()->where('is_active', true);
            $configuredRates = ShippingRate::query()->where('is_active', true)
                ->whereHas('method', fn ($q) => $q->where('is_active', true)->where('type', ShippingMethod::TYPE_SHIPPING))
                ->whereHas('zone', fn ($q) => $q->where('is_active', true)->whereHas('cities'))->count();
            $cards['shipping'] = [
                'kind'=>'Operational configuration',
                'summary'=>__('Active shipping methods: :count', ['count'=>(clone $activeMethods)->count()]),
                'note'=>__('Active pickup methods: :pickup. Active rates with active shipping methods and zones containing cities: :rates. Configuration is not proof of coverage or provider readiness.', [
                    'pickup'=>(clone $activeMethods)->where('type', ShippingMethod::TYPE_PICKUP)->count(),
                    'rates'=>$configuredRates,
                ]),
            ];
            $cards['whatsapp'] = ['kind'=>'Configured activation', 'flags'=>$flags(['whatsapp_enabled'=>'WhatsApp','whatsapp_queue_enabled'=>'WhatsApp queue']), 'note'=>'Provider readiness not verified.'];
            $cards['notifications'] = ['kind'=>'Configured activation', 'flags'=>$flags([
                'notification_channel_database_enabled'=>'In-app notifications','notification_channel_email_enabled'=>'Email',
                'notification_channel_whatsapp_enabled'=>'WhatsApp','notification_channel_sms_enabled'=>'SMS',
            ]), 'note'=>'Provider readiness not verified.'];
        }
        if ($request->user()->hasPermission('payments.settings')) {
            $cards['payments'] = ['kind'=>'Operational configuration', 'flags'=>$flags([
                'payment_cod_enabled'=>'Cash on delivery','payment_bank_transfer_enabled'=>'Bank transfer','payment_online_enabled'=>'Online payment',
            ]), 'summary'=>__('Gateway mode: :mode', ['mode'=>match ($settings['payment_gateway_mode'] ?? null) {
                'sandbox'=>__('Sandbox'), 'live'=>__('Live'), default=>__('Unknown'),
            }]), 'note'=>'Provider readiness not verified.', 'section'=>'methods'];
        }
        $cards['permissions'] = ['kind'=>'Role access', 'note'=>'Access is controlled by existing roles and permissions.'];
        $cards['imports'] = ['kind'=>'Operational configuration', 'note'=>'Draft-only imports; execution is not available.'];
        $cards['deploy'] = ['kind'=>'Operator tools', 'note'=>'Deployment remains separately authorized.'];

        return view('admin.settings.control-center', [
            'groups'=>$groups,
            'saleReview'=>$review,
            'operationalTasks'=>$operationalTasks,
            'cards'=>array_intersect_key($cards, array_flip(array_column(array_merge(...array_column($groups, 'items')), 'id'))),
        ]);
    }
}
