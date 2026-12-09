<?php

namespace App\Services\Commerce;

use App\Models\WebsiteSetting;
use App\Support\LocalizedStoreSettings;

class StoreSettingsService
{
    /**
     * Provider credentials must never be exposed through the shared settings bag.
     * Runtime integrations read these values directly from server environment/config.
     */
    private const SENSITIVE_SETTING_KEYS = [
        'payment_gateway_secret_key',
        'payment_gateway_webhook_secret',
        'paymob_api_key',
        'paymob_hmac_secret',
        'whatsapp_meta_access_token',
        'whatsapp_meta_app_secret',
        'whatsapp_meta_verify_token',
    ];
    public static function sensitiveSettingKeys(): array
    {
        return self::SENSITIVE_SETTING_KEYS;
    }

    public function all(bool $localize = true): array
    {
        $defaults = [
            'theme_preset' => 'professional_commerce',
            'default_locale' => 'ar',
            'project_name' => 'Tag Marketplace',
            'store_name' => 'Tag Market Place',
            'store_name_ar' => 'تاج ماركت بليس',
            'store_name_en' => 'Tag Market Place',
            'store_tagline' => 'A reliable shopping experience with clear prices, secure checkout, and dependable support.',
            'store_tagline_ar' => 'تجربة تسوق موثوقة بأسعار واضحة ودفع آمن ودعم يمكن الاعتماد عليه.',
            'store_tagline_en' => 'A reliable shopping experience with clear prices, secure checkout, and dependable support.',
            'footer_about' => 'Browse products across your store with clear prices, secure checkout, and helpful support.',
            'footer_about_ar' => 'تصفّح منتجات المتجر بأسعار واضحة ودفع آمن ودعم يساعدك قبل وبعد الشراء.',
            'footer_about_en' => 'Browse products across your store with clear prices, secure checkout, and helpful support.',
            'footer_copyright' => 'All rights reserved.',
            'footer_copyright_ar' => 'جميع الحقوق محفوظة.',
            'footer_copyright_en' => 'All rights reserved.',
            'footer_show_shop' => '1',
            'footer_show_policies' => '1',
            'footer_show_categories' => '1',
            'footer_show_support' => '1',
            'footer_show_trust' => '1',
            'footer_show_experience_note' => '1',
            'footer_show_whatsapp' => '1',
            'footer_show_website' => '1',
            'footer_show_social' => '1',
            'store_social_facebook' => null,
            'store_social_instagram' => null,
            'store_social_tiktok' => null,
            'store_social_youtube' => null,
            'store_social_linkedin' => null,
            'footer_trust_1_text' => 'Secure checkout',
            'footer_trust_1_text_ar' => 'دفع آمن',
            'footer_trust_1_text_en' => 'Secure checkout',
            'footer_trust_2_text' => 'Dependable service',
            'footer_trust_2_text_ar' => 'خدمة يمكن الاعتماد عليها',
            'footer_trust_2_text_en' => 'Dependable service',
            'footer_trust_3_text' => 'Clear information',
            'footer_trust_3_text_ar' => 'معلومات واضحة',
            'footer_trust_3_text_en' => 'Clear information',
            'brand_primary_color' => '#2563eb',
            'brand_secondary_color' => '#0f172a',
            'brand_accent_color' => '#0891b2',
            'brand_background_color' => '#f8fafc',
            'brand_surface_color' => '#ffffff',
            'brand_soft_color' => '#eff6ff',
            'brand_border_color' => '#dbe3ef',
            'brand_muted_bg_color' => '#f1f5f9',
            'brand_table_head_color' => '#f8fafc',
            'brand_row_hover_color' => '#f8fafc',
            'brand_button_text_color' => '#ffffff',
            'admin_sidebar_color' => '#0b1220',
            'admin_header_color' => '#ffffff',
            'admin_surface_color' => '#ffffff',
            'admin_card_border_color' => '#e2e8f0',
            'admin_accent_soft_color' => '#ecfeff',
            'admin_primary_soft_color' => '#dbeafe',
            'hero_title' => 'Everything you need from one trusted store.',
            'hero_title_ar' => 'كل ما تحتاجه من متجر واحد موثوق.',
            'hero_title_en' => 'Everything you need from one trusted store.',
            'hero_subtitle' => 'Discover products, clear offers, secure checkout, and dependable delivery in one place.',
            'hero_subtitle_ar' => 'اكتشف المنتجات والعروض الواضحة والدفع الآمن والتوصيل الموثوق في مكان واحد.',
            'hero_subtitle_en' => 'Discover products, clear offers, secure checkout, and dependable delivery in one place.',
            'hero_badge_text' => 'Featured offers',
            'hero_badge_text_ar' => 'عروض مميزة',
            'hero_badge_text_en' => 'Featured offers',
            'hero_primary_button_text' => 'Shop now',
            'hero_primary_button_text_ar' => 'ابدأ التسوق',
            'hero_primary_button_text_en' => 'Shop now',
            'hero_primary_button_link' => '#featured-products',
            'hero_secondary_button_text' => 'Browse categories',
            'hero_secondary_button_text_ar' => 'تصفح الأقسام',
            'hero_secondary_button_text_en' => 'Browse categories',
            'hero_secondary_button_link' => '#categories',
            'logo_path' => null,
            'favicon_path' => null,
            'logo' => null,
            'admin_logo_path' => null,
            'admin_logo' => null,
            'hero_banner_path' => null,
            'hero_banner' => null,
            'customer_card_radius' => '18',
            'customer_badge_style' => 'soft',

            'whatsapp_enabled' => config('whatsapp.enabled', false) ? '1' : '0',
            'whatsapp_default_provider' => config('whatsapp.default_provider', 'meta'),
            'whatsapp_feature_order_confirmation' => config('whatsapp.features.order_confirmation', true) ? '1' : '0',
            'whatsapp_feature_order_status_update' => config('whatsapp.features.order_status_update', false) ? '1' : '0',
            'whatsapp_feature_delivery_update' => config('whatsapp.features.delivery_update', false) ? '1' : '0',
            'whatsapp_meta_base_url' => config('whatsapp.meta.base_url', 'https://graph.facebook.com'),
            'whatsapp_meta_graph_version' => config('whatsapp.meta.graph_version', 'v23.0'),
            'whatsapp_meta_phone_number_id' => config('whatsapp.meta.phone_number_id'),
            'whatsapp_meta_business_account_id' => config('whatsapp.meta.business_account_id'),
            'whatsapp_meta_access_token' => config('whatsapp.meta.access_token'),
            'whatsapp_meta_verify_token' => config('whatsapp.meta.verify_token'),
            'whatsapp_meta_app_secret' => config('whatsapp.meta.app_secret'),
            'whatsapp_meta_timeout' => (string) config('whatsapp.meta.timeout', 20),
            'whatsapp_queue_enabled' => config('whatsapp.queue.enabled', false) ? '1' : '0',
            'whatsapp_queue_connection' => config('whatsapp.queue.connection', ''),
            'whatsapp_queue_queue' => config('whatsapp.queue.queue', 'default'),
            'whatsapp_queue_tries' => (string) config('whatsapp.queue.tries', 3),
            'whatsapp_queue_backoff_seconds' => (string) config('whatsapp.queue.backoff_seconds', 30),
            'whatsapp_queue_timeout' => (string) config('whatsapp.queue.timeout', 120),
            'whatsapp_duplicate_window_minutes' => (string) config('whatsapp.duplicate_guard.window_minutes', 30),
            'whatsapp_rate_limit_window_minutes' => (string) config('whatsapp.guards.rate_limit_window_minutes', 15),
            'whatsapp_rate_limit_max_attempts' => (string) config('whatsapp.guards.rate_limit_max_attempts', 5),
            'whatsapp_fallback_locale' => 'ar',
            'whatsapp_template_order_confirmation_name_ar' => config('whatsapp.templates.order_confirmation.name_ar'),
            'whatsapp_template_order_confirmation_name_en' => config('whatsapp.templates.order_confirmation.name_en'),
            'whatsapp_template_order_confirmation_language_ar' => config('whatsapp.templates.order_confirmation.language_ar', 'ar'),
            'whatsapp_template_order_confirmation_language_en' => config('whatsapp.templates.order_confirmation.language_en', 'en_US'),
            'whatsapp_template_order_status_update_name_ar' => config('whatsapp.templates.order_status_update.name_ar'),
            'whatsapp_template_order_status_update_name_en' => config('whatsapp.templates.order_status_update.name_en'),
            'whatsapp_template_order_status_update_language_ar' => config('whatsapp.templates.order_status_update.language_ar', 'ar'),
            'whatsapp_template_order_status_update_language_en' => config('whatsapp.templates.order_status_update.language_en', 'en_US'),
            'whatsapp_template_delivery_update_name_ar' => config('whatsapp.templates.delivery_update.name_ar'),
            'whatsapp_template_delivery_update_name_en' => config('whatsapp.templates.delivery_update.name_en'),
            'whatsapp_template_delivery_update_language_ar' => config('whatsapp.templates.delivery_update.language_ar', 'ar'),
            'whatsapp_template_delivery_update_language_en' => config('whatsapp.templates.delivery_update.language_en', 'en_US'),

            'notification_center_enabled' => '1',
            'notification_channel_database_enabled' => '1',
            'notification_channel_email_enabled' => '1',
            'notification_channel_whatsapp_enabled' => '1',
            'notification_channel_sms_enabled' => '0',
            'notification_event_order_status_updated_database' => '1',
            'notification_event_order_status_updated_email' => '1',
            'notification_event_order_status_updated_whatsapp' => '1',
            'notification_event_order_status_updated_sms' => '0',
            'notification_event_order_cancelled_database' => '1',
            'notification_event_order_cancelled_email' => '1',
            'notification_event_order_cancelled_whatsapp' => '1',
            'notification_event_order_cancelled_sms' => '0',
            'notification_event_delivery_status_updated_database' => '1',
            'notification_event_delivery_status_updated_email' => '1',
            'notification_event_delivery_status_updated_whatsapp' => '1',
            'notification_event_delivery_status_updated_sms' => '0',
            'notification_event_refund_recorded_database' => '1',
            'notification_event_refund_recorded_email' => '1',
            'notification_event_refund_recorded_whatsapp' => '0',
            'notification_event_refund_recorded_sms' => '0',

            'show_home_hero' => '1',
            'show_home_categories' => '1',
            'show_home_featured_categories' => '1',
            'show_home_featured_products' => '1',
            'show_home_manual_featured_products' => '0',
            'show_home_latest_products' => '1',
            'show_home_best_sellers' => '1',
            'show_home_on_sale_products' => '1',
            'show_home_promo_banners' => '1',
            'show_home_promo_banner' => '1',
            'show_home_trust_blocks' => '1',
            'homepage_sections_order' => implode(',', \App\Support\HomepageSectionBuilder::DEFAULT_ORDER),

            'home_promo_banners_title' => 'Featured offers',
            'home_promo_banners_title_ar' => 'عروض مميزة',
            'home_promo_banners_title_en' => 'Featured offers',
            'home_promo_banners_subtitle' => 'Explore highlighted deals and departments.',
            'home_promo_banners_subtitle_ar' => 'اكتشف العروض والأقسام المميزة.',
            'home_promo_banners_subtitle_en' => 'Explore highlighted deals and departments.',

            'home_categories_title' => 'Shop by category',
            'home_categories_title_ar' => 'تسوّق حسب التصنيف',
            'home_categories_title_en' => 'Shop by category',
            'home_categories_subtitle' => 'Find the products you need faster.',
            'home_categories_subtitle_ar' => 'اختار القسم المناسب ووصل للمنتجات اللي محتاجها بسرعة.',
            'home_categories_subtitle_en' => 'Find the products you need faster.',
            'home_categories_limit' => '8',

            'home_featured_categories_title' => 'Featured departments',
            'home_featured_categories_title_ar' => 'أقسام مميزة',
            'home_featured_categories_title_en' => 'Featured departments',
            'home_featured_categories_subtitle' => 'Quick access to the categories customers need most.',
            'home_featured_categories_subtitle_ar' => 'وصول سريع للأقسام التي يحتاجها العملاء أكثر.',
            'home_featured_categories_subtitle_en' => 'Quick access to the categories customers need most.',
            'home_featured_categories_limit' => '4',
            'home_featured_categories_ids' => '',
            'home_featured_categories_source' => 'manual',

            'home_featured_products_title' => 'Top picks for you',
            'home_featured_products_title_ar' => 'اختيارات مميزة لك',
            'home_featured_products_title_en' => 'Top picks for you',
            'home_featured_products_subtitle' => 'Popular products with clear prices and easy ordering.',
            'home_featured_products_subtitle_ar' => 'منتجات مطلوبة بأسعار واضحة وطلب سهل.',
            'home_featured_products_subtitle_en' => 'Popular products with clear prices and easy ordering.',
            'home_featured_products_limit' => '8',

            'home_manual_featured_products_title' => 'Recommended products',
            'home_manual_featured_products_title_ar' => 'منتجات نرشحها لك',
            'home_manual_featured_products_title_en' => 'Recommended products',
            'home_manual_featured_products_subtitle' => 'Hand-picked products worth checking today.',
            'home_manual_featured_products_subtitle_ar' => 'منتجات مختارة تستحق تشوفها النهارده.',
            'home_manual_featured_products_subtitle_en' => 'Hand-picked products worth checking today.',
            'home_manual_featured_products_action_text' => 'Browse products',
            'home_manual_featured_products_action_text_ar' => 'تصفح المنتجات',
            'home_manual_featured_products_action_text_en' => 'Browse products',
            'home_manual_featured_products_ids' => '',
            'home_manual_featured_products_limit' => '8',

            'home_latest_products_title' => 'New arrivals',
            'home_latest_products_title_ar' => 'وصل حديثًا',
            'home_latest_products_title_en' => 'New arrivals',
            'home_latest_products_subtitle' => 'Fresh products added to the store.',
            'home_latest_products_subtitle_ar' => 'أحدث المنتجات المضافة للمتجر.',
            'home_latest_products_subtitle_en' => 'Fresh products added to the store.',
            'home_latest_products_limit' => '8',

            'home_best_sellers_title' => 'Best sellers',
            'home_best_sellers_title_ar' => 'الأكثر مبيعًا',
            'home_best_sellers_title_en' => 'Best sellers',
            'home_best_sellers_subtitle' => 'Products customers already trust and order frequently.',
            'home_best_sellers_subtitle_ar' => 'منتجات يثق بها العملاء ويتم طلبها باستمرار.',
            'home_best_sellers_subtitle_en' => 'Products customers already trust and order frequently.',
            'home_best_sellers_limit' => '8',

            'home_on_sale_products_title' => 'Today\'s offers',
            'home_on_sale_products_title_ar' => 'عروض اليوم',
            'home_on_sale_products_title_en' => 'Today\'s offers',
            'home_on_sale_products_subtitle' => 'Save on selected products and current offers.',
            'home_on_sale_products_subtitle_ar' => 'وفّر في منتجات مختارة وعروض حالية.',
            'home_on_sale_products_subtitle_en' => 'Save on selected products and current offers.',
            'home_on_sale_products_limit' => '8',

            'home_trust_blocks_title' => 'Why shop with us?',
            'home_trust_blocks_title_ar' => 'ليه تشتري من عندنا؟',
            'home_trust_blocks_title_en' => 'Why shop with us?',
            'home_trust_blocks_subtitle' => 'Clear prices, trusted products, secure checkout, and support after purchase.',
            'home_trust_blocks_subtitle_ar' => 'أسعار واضحة، منتجات موثوقة، دفع آمن، ودعم بعد الشراء.',
            'home_trust_blocks_subtitle_en' => 'Clear prices, trusted products, secure checkout, and support after purchase.',

            'trust_block_1_icon' => 'bi bi-truck',
            'trust_block_1_title' => 'Fast delivery',
            'trust_block_1_title_ar' => 'توصيل سريع',
            'trust_block_1_title_en' => 'Fast delivery',
            'trust_block_1_subtitle' => 'Careful packaging and clear delivery updates for every order.',
            'trust_block_1_subtitle_ar' => 'تغليف آمن وتحديثات واضحة لحالة التوصيل.',
            'trust_block_1_subtitle_en' => 'Careful packaging and clear delivery updates for every order.',
            'trust_block_1_active' => '1',
            'trust_block_1_sort_order' => '1',

            'trust_block_2_icon' => 'bi bi-shield-check',
            'trust_block_2_title' => 'Secure payments',
            'trust_block_2_title_ar' => 'دفع آمن',
            'trust_block_2_title_en' => 'Secure payments',
            'trust_block_2_subtitle' => 'Flexible payment options with a protected checkout experience.',
            'trust_block_2_subtitle_ar' => 'طرق دفع مرنة وتجربة دفع محمية.',
            'trust_block_2_subtitle_en' => 'Flexible payment options with a protected checkout experience.',
            'trust_block_2_active' => '1',
            'trust_block_2_sort_order' => '2',

            'trust_block_3_icon' => 'bi bi-patch-check',
            'trust_block_3_title' => 'Clear product information',
            'trust_block_3_title_ar' => 'معلومات منتجات واضحة',
            'trust_block_3_title_en' => 'Clear product information',
            'trust_block_3_subtitle' => 'Clear product details and dependable sourcing information.',
            'trust_block_3_subtitle_ar' => 'تفاصيل منتجات واضحة ومعلومات توريد موثوقة.',
            'trust_block_3_subtitle_en' => 'Clear product details and dependable sourcing information.',
            'trust_block_3_active' => '1',
            'trust_block_3_sort_order' => '3',

            'trust_block_4_icon' => 'bi bi-headset',
            'trust_block_4_title' => 'Helpful support',
            'trust_block_4_title_ar' => 'دعم ومساعدة',
            'trust_block_4_title_en' => 'Helpful support',
            'trust_block_4_subtitle' => 'Get help before ordering and after receiving your product.',
            'trust_block_4_subtitle_ar' => 'مساعدة قبل الطلب وبعد استلام المنتج.',
            'trust_block_4_subtitle_en' => 'Get help before ordering and after receiving your product.',
            'trust_block_4_active' => '1',
            'trust_block_4_sort_order' => '4',

            'home_promo_title' => 'Discover something worth adding to your cart.',
            'home_promo_title_ar' => 'اكتشف شيئًا يستحق الإضافة إلى سلتك.',
            'home_promo_title_en' => 'Discover something worth adding to your cart.',
            'home_promo_subtitle' => 'Browse practical offers across products and categories.',
            'home_promo_subtitle_ar' => 'تصفح عروضًا عملية عبر المنتجات والأقسام.',
            'home_promo_subtitle_en' => 'Browse practical offers across products and categories.',
            'home_promo_button_text' => 'Shop offers',
            'home_promo_button_text_ar' => 'تسوق العروض',
            'home_promo_button_text_en' => 'Shop offers',
            'home_promo_button_link' => '#on-sale-products',
            'home_promo_secondary_button_text' => 'Browse categories',
            'home_promo_secondary_button_text_ar' => 'تصفح التصنيفات',
            'home_promo_secondary_button_text_en' => 'Browse categories',
            'home_promo_secondary_button_link' => '#categories',

            'promo_banner_1_title' => 'Weekend offers',
            'promo_banner_1_title_ar' => 'عروض نهاية الأسبوع',
            'promo_banner_1_title_en' => 'Weekend offers',
            'promo_banner_1_subtitle' => 'Limited offers across selected products and categories.',
            'promo_banner_1_subtitle_ar' => 'عروض محدودة على منتجات وأقسام مختارة.',
            'promo_banner_1_subtitle_en' => 'Limited offers across selected products and categories.',
            'promo_banner_1_button_text' => 'Shop offers',
            'promo_banner_1_button_text_ar' => 'تسوق العروض',
            'promo_banner_1_button_text_en' => 'Shop offers',
            'promo_banner_1_button_link' => '#on-sale-products',
            'promo_banner_1_image_path' => null,
            'promo_banner_1_active' => '1',
            'promo_banner_1_sort_order' => '1',

            'promo_banner_2_title' => 'Featured collection',
            'promo_banner_2_title_ar' => 'مجموعة مميزة',
            'promo_banner_2_title_en' => 'Featured collection',
            'promo_banner_2_subtitle' => 'A curated selection of products worth exploring.',
            'promo_banner_2_subtitle_ar' => 'مجموعة مختارة من المنتجات تستحق الاستكشاف.',
            'promo_banner_2_subtitle_en' => 'A curated selection of products worth exploring.',
            'promo_banner_2_button_text' => 'Explore collection',
            'promo_banner_2_button_text_ar' => 'تصفح المجموعة',
            'promo_banner_2_button_text_en' => 'Explore collection',
            'promo_banner_2_button_link' => '#featured-products',
            'promo_banner_2_image_path' => null,
            'promo_banner_2_active' => '1',
            'promo_banner_2_sort_order' => '2',

            'promo_banner_3_title' => 'Best sellers',
            'promo_banner_3_title_ar' => 'الأكثر مبيعًا',
            'promo_banner_3_title_en' => 'Best sellers',
            'promo_banner_3_subtitle' => 'Popular products customers keep choosing.',
            'promo_banner_3_subtitle_ar' => 'منتجات يختارها العملاء باستمرار.',
            'promo_banner_3_subtitle_en' => 'Popular products customers keep choosing.',
            'promo_banner_3_button_text' => 'Browse best sellers',
            'promo_banner_3_button_text_ar' => 'تصفح الأكثر مبيعًا',
            'promo_banner_3_button_text_en' => 'Browse best sellers',
            'promo_banner_3_button_link' => '#best-sellers',
            'promo_banner_3_image_path' => null,
            'promo_banner_3_active' => '1',
            'promo_banner_3_sort_order' => '3',


            'payment_cod_enabled' => '1',
            'payment_bank_transfer_enabled' => '1',
            'payment_online_enabled' => '1',
            'payment_gateway_provider' => 'paymob',
            'payment_gateway_mode' => 'sandbox',
            'payment_stock_reservation_minutes' => '30',
            'payment_gateway_public_key' => '',
            'payment_gateway_secret_key' => '',
            'payment_gateway_webhook_secret' => '',
            'paymob_api_key' => '',
            'paymob_integration_id' => '',
            'paymob_iframe_id' => '',
            'paymob_hmac_secret' => '',
            'bank_transfer_instructions' => 'Transfer to your business bank account, then share the transfer reference with support.',
            'bank_transfer_instructions_en' => 'Transfer to your business bank account, then share the transfer reference with support.',
            'bank_transfer_instructions_ar' => 'حوّل المبلغ على الحساب البنكي الخاص بالمتجر ثم شارك رقم التحويل مع الدعم لتأكيد الطلب.',


            'store_support_email' => '',
            'store_support_phone' => '',
            'store_support_whatsapp' => '',
            'store_contact_address' => '',
            'store_contact_map_url' => '',
            'store_business_website' => '',
            'store_contact_hours' => '',
            'store_contact_hours_en' => '',
            'store_contact_hours_ar' => '',
            'contact_page_title' => 'Contact us',
            'contact_page_subtitle' => 'Reach our team for orders, payments, shipping, or product support.',
            'contact_page_intro' => 'Use the channels below for order follow-up, payment issues, returns, delivery help, or general questions.',
            'contact_show_email' => '1',
            'contact_show_phone' => '1',
            'contact_show_whatsapp' => '1',
            'contact_show_address' => '1',
            'contact_show_hours' => '1',
            'contact_show_map' => '0',
            'legal_privacy_title' => 'Privacy Policy',
            'legal_privacy_intro' => '',
            'legal_privacy_body' => '',
            'legal_terms_title' => 'Terms & Conditions',
            'legal_terms_intro' => '',
            'legal_terms_body' => '',
            'legal_refund_title' => 'Refund Policy',
            'legal_refund_intro' => '',
            'legal_refund_body' => '',
            'legal_shipping_title' => 'Shipping Policy',
            'legal_shipping_intro' => '',
            'legal_shipping_body' => '',
            'checkout_support_note' => 'Need help before paying? Contact our support team from the contact page and we will help you complete the order safely.',
            'checkout_secure_notice' => 'By placing your order, you agree to our Terms & Conditions, Privacy Policy, Shipping Policy, and Refund Policy.',
            'checkout_cod_note' => 'Pay in cash when the order is delivered to your address.',
            'checkout_bank_transfer_note' => 'After placing the order, follow the transfer instructions and keep your transfer reference ready.',
            'checkout_online_note' => 'You will be redirected to a secure hosted payment page to complete the transaction.',
            'orders_allow_customer_cancellation' => '1',
            'orders_customer_cancellation_note' => 'Orders can usually be cancelled while still pending or before shipping begins.',
            'paymob_billing_apartment' => '',
            'paymob_billing_floor' => '',
            'paymob_billing_building' => '',
            'paymob_billing_first_name_fallback' => 'Customer',
            'paymob_billing_last_name_fallback' => 'Order',
            'custom_themes' => json_encode([]),
        ];

        $db = WebsiteSetting::query()->pluck('value', 'key')->toArray();

        $settings = $this->replaceLegacyStorefrontCopy(array_merge($defaults, $db));
        if ($localize) {
            $settings = LocalizedStoreSettings::apply($settings);
        }

        // Keep the editable base name intact for admin settings. Customer
        // presentation uses explicitly configured localized names, but a
        // legacy seeded name must not override a merchant's custom base name.
        $baseName = filled($db['store_name'] ?? null) ? $db['store_name'] : $defaults['store_name'];
        $settings['customer_store_names'] = [];
        foreach (['en', 'ar'] as $locale) {
            $key = 'store_name_'.$locale;
            $localized = $db[$key] ?? null;
            $customBase = $baseName !== $defaults['store_name'];
            $neutralName = $locale === 'ar' ? 'متجر جديد' : 'New Store';
            $settings['customer_store_names'][$locale] = filled($localized)
                && (! $customBase || $localized !== $defaults[$key])
                && ($baseName === 'New Store' || $localized !== $neutralName)
                ? $localized
                : ($customBase ? $baseName : $defaults[$key]);
        }

        foreach (self::SENSITIVE_SETTING_KEYS as $key) {
            $settings[$key] = '';
        }

        return $settings;
    }


    /**
     * Replace old demo/prototype copy that may already be saved in the database.
     *
     * White-label settings stay editable from the admin panel. This only swaps
     * exact legacy defaults from previous phases so Arabic pages do not fall
     * back to English/internal wording and customer-facing wording stays production-ready.
     */
    private function replaceLegacyStorefrontCopy(array $settings): array
    {
        $legacyValues = [
            'Everything your store needs to grow.',
            'كل ما يحتاجه متجرك لينمو بثبات.',
            'A dynamic storefront foundation built for scalable commerce.',
            'واجهة متجر ديناميكية مبنية لتجارة إلكترونية قابلة للتوسع.',
            'Fresh customer experience',
            'تجربة عميل حديثة',
            'A scalable commerce foundation for modern stores.',
            'بنية تجارة إلكترونية قابلة للتوسع لمتاجر عصرية.',
            'A clean, scalable storefront built to look production-ready from day one.',
            'واجهة متجر نظيفة وقابلة للتوسع وتبدو جاهزة للإنتاج من أول يوم.',
            'Build a storefront customers actually enjoy using.',
            'Phase 2 expands the homepage into a more reusable CMS with richer commerce sections and editable promo content.',
            'Phase 1 now supports clean homepage sections, stronger content separation, and room for more dynamic blocks later.',
            'Quality baking tools, ingredients, and supplies in one clean storefront.',
            'أدوات ومستلزمات وخامات خبز بجودة عالية داخل متجر منظم وواضح.',
            'Flexible trust highlights you can reuse for any niche',
            'Quick jumps for your strongest collections',
            'Store map',
            'Offers customers can spot quickly',
            'Weekend offer',
            'Featured collection',
            'Use the second banner for a manual highlight like tools, new stock, or a special category.',
            'Highlight a seasonal campaign, a collection, or a limited-time deal from the admin panel.',
            'Push customers toward the products that already prove themselves in real orders.',
            'Highlight customer support, quick replies, or after-sale care.',
            'Use this block for quality control, authentic products, or supplier confidence.',
            'Show that your checkout flow is safe and payment methods are flexible.',
            'Promote your shipping promise, city coverage, or dispatch speed.',
            'Find the devices and accessories you need faster.',
            'Quick access to phones, laptops, gaming, audio, TVs, and accessories.',
            'Popular electronics with clear prices and easy ordering.',
            'Recommended devices',
            'Fresh devices and accessories added to the store.',
            'Save on selected electronics and must-have accessories.',
            'Original products',
            'Trusted devices, dependable suppliers, and clear product details.',
            'Upgrade your tech setup today.',
            'Discover practical deals on phones, laptops, gaming, audio, TVs, and accessories.',
            'Weekend electronics deals',
            'Limited offers on phones, laptops, accessories, and everyday tech.',
            'Gaming and entertainment',
            'Consoles, controllers, headsets, screens, and accessories for a stronger setup.',
            'Explore gaming',
            'Best-selling tech',
            'Popular devices and accessories customers keep choosing.',
            'عروض إلكترونيات نهاية الأسبوع',
            'ألعاب وترفيه',
            'الأكثر طلبًا في الإلكترونيات',
        ];

        $productionDefaults = [
            'hero_title' => 'Everything you need from one trusted store.',
            'hero_title_ar' => 'كل ما تحتاجه من متجر واحد موثوق.',
            'hero_title_en' => 'Everything you need from one trusted store.',
            'hero_subtitle' => 'Discover products, clear offers, secure checkout, and dependable delivery in one place.',
            'hero_subtitle_ar' => 'اكتشف المنتجات والعروض الواضحة والدفع الآمن والتوصيل الموثوق في مكان واحد.',
            'hero_subtitle_en' => 'Discover products, clear offers, secure checkout, and dependable delivery in one place.',
            'hero_badge_text' => 'Featured offers',
            'hero_badge_text_ar' => 'عروض مميزة',
            'hero_badge_text_en' => 'Featured offers',
            'store_tagline' => 'A reliable shopping experience with clear prices, secure checkout, and dependable support.',
            'store_tagline_ar' => 'تجربة تسوق موثوقة بأسعار واضحة ودفع آمن ودعم يمكن الاعتماد عليه.',
            'store_tagline_en' => 'A reliable shopping experience with clear prices, secure checkout, and dependable support.',
            'footer_about' => 'Browse products across your store with clear prices, secure checkout, and helpful support.',
            'footer_about_ar' => 'تصفّح منتجات المتجر بأسعار واضحة ودفع آمن ودعم يساعدك قبل وبعد الشراء.',
            'footer_about_en' => 'Browse products across your store with clear prices, secure checkout, and helpful support.',
            'home_promo_title' => 'Discover something worth adding to your cart.',
            'home_promo_title_ar' => 'اكتشف شيئًا يستحق الإضافة إلى سلتك.',
            'home_promo_title_en' => 'Discover something worth adding to your cart.',
            'home_promo_subtitle' => 'Browse practical offers across products and categories.',
            'home_promo_subtitle_ar' => 'تصفح عروضًا عملية عبر المنتجات والأقسام.',
            'home_promo_subtitle_en' => 'Browse practical offers across products and categories.',
        ];

        foreach ($productionDefaults as $key => $replacement) {
            if (!array_key_exists($key, $settings) || blank($settings[$key]) || in_array(trim((string) $settings[$key]), $legacyValues, true)) {
                $settings[$key] = $replacement;
            }
        }

        return $settings;
    }

    public function save(array $data): void
    {
        foreach ($data as $key => $value) {
            WebsiteSetting::setValue($key, $value, 'branding');
        }
    }
}
