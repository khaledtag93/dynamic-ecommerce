<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WebsiteSetting;
use App\Services\Commerce\StoreSettingsService;
use Illuminate\Http\Request;

class ContentSettingsController extends Controller
{
    public function __construct(protected StoreSettingsService $settingsService)
    {
    }

    private const LOCALIZED_COPY_LIMITS = [
        'contact_page_title'=>255, 'contact_page_subtitle'=>255, 'contact_page_intro'=>2000,
        'checkout_support_note'=>1000, 'checkout_secure_notice'=>2000,
        'checkout_cod_note'=>1000, 'checkout_bank_transfer_note'=>1000, 'checkout_online_note'=>1000,
        'orders_customer_cancellation_note'=>1000,
    ];

    public function edit()
    {
        // Editors must not save a locale-resolved value into the shared key.
        $settings = $this->settingsService->all(false);
        $policyContent = \App\Support\StorePolicyContent::availability($settings);

        return view('admin.settings.content', compact('settings', 'policyContent'));
    }

    public function update(Request $request)
    {
        $rules = [
            'store_support_email' => ['nullable', 'email', 'max:255'],
            'store_support_phone' => ['nullable', 'string', 'max:100'],
            'store_support_whatsapp' => ['nullable', 'string', 'max:100'],
            'store_contact_address' => ['nullable', 'string', 'max:500'],
            'store_contact_map_url' => ['nullable', 'url:http,https', 'max:500'],
            'store_business_website' => ['nullable', 'url:http,https', 'max:255'],
            'store_contact_hours_en' => ['nullable', 'string', 'max:500'],
            'store_contact_hours_ar' => ['nullable', 'string', 'max:500'],
            'contact_page_title' => ['nullable', 'string', 'max:255'],
            'contact_page_subtitle' => ['nullable', 'string', 'max:255'],
            'contact_page_intro' => ['nullable', 'string', 'max:2000'],
            'contact_show_email' => ['nullable', 'boolean'],
            'contact_show_phone' => ['nullable', 'boolean'],
            'contact_show_whatsapp' => ['nullable', 'boolean'],
            'contact_show_address' => ['nullable', 'boolean'],
            'contact_show_hours' => ['nullable', 'boolean'],
            'contact_show_map' => ['nullable', 'boolean'],
            'legal_privacy_title' => ['nullable', 'string', 'max:255'],
            'legal_privacy_intro' => ['nullable', 'string', 'max:2000'],
            'legal_privacy_body' => ['nullable', 'string', 'max:20000'],
            'legal_terms_title' => ['nullable', 'string', 'max:255'],
            'legal_terms_intro' => ['nullable', 'string', 'max:2000'],
            'legal_terms_body' => ['nullable', 'string', 'max:20000'],
            'legal_refund_title' => ['nullable', 'string', 'max:255'],
            'legal_refund_intro' => ['nullable', 'string', 'max:2000'],
            'legal_refund_body' => ['nullable', 'string', 'max:20000'],
            'legal_shipping_title' => ['nullable', 'string', 'max:255'],
            'legal_shipping_intro' => ['nullable', 'string', 'max:2000'],
            'legal_shipping_body' => ['nullable', 'string', 'max:20000'],
            'checkout_support_note' => ['nullable', 'string', 'max:1000'],
            'checkout_secure_notice' => ['nullable', 'string', 'max:2000'],
            'checkout_cod_note' => ['nullable', 'string', 'max:1000'],
            'checkout_bank_transfer_note' => ['nullable', 'string', 'max:1000'],
            'checkout_online_note' => ['nullable', 'string', 'max:1000'],
            'footer_show_shop' => ['nullable', 'boolean'],
            'footer_show_policies' => ['nullable', 'boolean'],
            'footer_show_categories' => ['nullable', 'boolean'],
            'footer_show_support' => ['nullable', 'boolean'],
            'footer_show_trust' => ['nullable', 'boolean'],
            'footer_show_experience_note' => ['nullable', 'boolean'],
            'footer_show_whatsapp' => ['nullable', 'boolean'],
            'footer_show_website' => ['nullable', 'boolean'],
            'footer_show_social' => ['nullable', 'boolean'],
            'store_social_facebook' => ['nullable', 'url:http,https', 'max:500'],
            'store_social_instagram' => ['nullable', 'url:http,https', 'max:500'],
            'store_social_tiktok' => ['nullable', 'url:http,https', 'max:500'],
            'store_social_youtube' => ['nullable', 'url:http,https', 'max:500'],
            'store_social_linkedin' => ['nullable', 'url:http,https', 'max:500'],
            'footer_trust_1_text_ar' => ['nullable', 'string', 'max:120'],
            'footer_trust_1_text_en' => ['nullable', 'string', 'max:120'],
            'footer_trust_2_text_ar' => ['nullable', 'string', 'max:120'],
            'footer_trust_2_text_en' => ['nullable', 'string', 'max:120'],
            'footer_trust_3_text_ar' => ['nullable', 'string', 'max:120'],
            'footer_trust_3_text_en' => ['nullable', 'string', 'max:120'],
            'orders_allow_customer_cancellation' => ['nullable', 'boolean'],
            'orders_customer_cancellation_note' => ['nullable', 'string', 'max:1000'],
        ];
        foreach (self::LOCALIZED_COPY_LIMITS as $key => $max) {
            foreach (['ar', 'en'] as $locale) {
                $rules[$key.'_'.$locale] = ['nullable', 'string', 'max:'.$max];
            }
        }
        $data = $request->validate($rules);

        foreach ([
            'contact_show_email', 'contact_show_phone', 'contact_show_whatsapp', 'contact_show_address', 'contact_show_hours', 'contact_show_map',
            'footer_show_shop', 'footer_show_policies', 'footer_show_categories', 'footer_show_support', 'footer_show_trust', 'footer_show_experience_note', 'footer_show_whatsapp', 'footer_show_website', 'footer_show_social',
            'orders_allow_customer_cancellation',
        ] as $booleanKey) {
            WebsiteSetting::setValue($booleanKey, $request->boolean($booleanKey) ? '1' : '0', 'content');
        }

        foreach ($data as $key => $value) {
            if (in_array($key, ['contact_show_email', 'contact_show_phone', 'contact_show_whatsapp', 'contact_show_address', 'contact_show_hours', 'contact_show_map', 'footer_show_shop', 'footer_show_policies', 'footer_show_categories', 'footer_show_support', 'footer_show_trust', 'footer_show_experience_note', 'orders_allow_customer_cancellation'], true)) {
                continue;
            }

            WebsiteSetting::setValue($key, $value, 'content');
        }

        return back()->with('success', __('Store content settings updated successfully.'));
    }
}
