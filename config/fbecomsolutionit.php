<?php

/*
|--------------------------------------------------------------------------
| FB Ecom Solution IT defaults
|--------------------------------------------------------------------------
| Non-secret defaults. Business owners change most of these from the admin
| panel (Settings), which stores them in the database. Values here are only
| used until a setting is saved.
*/

// L-34: the chatbot and social keys are defined once here and reused by the
// 'chatbot' / 'social' sections AND by 'overrides' below, so the two copies
// cannot drift apart.
$chatbot = [
    'enabled' => env('FBECOMSOLUTIONIT_CHATBOT_ENABLED', false),
    'text_enabled' => env('FBECOMSOLUTIONIT_CHATBOT_TEXT_ENABLED', true),
    'voice_enabled' => env('FBECOMSOLUTIONIT_CHATBOT_VOICE_ENABLED', false),
    'name' => env('FBECOMSOLUTIONIT_CHATBOT_NAME'),           // default: shop name + " সহকারী"
    'greeting' => env('FBECOMSOLUTIONIT_CHATBOT_GREETING'),   // default greeting built from the name
    'tone' => env('FBECOMSOLUTIONIT_CHATBOT_TONE', 'warm'),   // warm | formal | playful
    'base_url' => env('FBECOMSOLUTIONIT_CHATBOT_BASE_URL', 'https://api.groq.com/openai/v1'),
    'model' => env('FBECOMSOLUTIONIT_CHATBOT_MODEL', 'openai/gpt-oss-20b'), // stronger free option: openai/gpt-oss-120b
    'api_key' => env('FBECOMSOLUTIONIT_CHATBOT_API_KEY'),
    'stt_url' => env('FBECOMSOLUTIONIT_CHATBOT_STT_URL'),     // default: same as base_url
    'stt_api_key' => env('FBECOMSOLUTIONIT_CHATBOT_STT_API_KEY'), // default: same as api_key
    'stt_model' => env('FBECOMSOLUTIONIT_CHATBOT_STT_MODEL', 'whisper-large-v3-turbo'),
    'tts_provider' => env('FBECOMSOLUTIONIT_CHATBOT_TTS_PROVIDER', 'browser'), // browser | server
    'tts_url' => env('FBECOMSOLUTIONIT_CHATBOT_TTS_URL'),     // default: same as base_url
    'tts_api_key' => env('FBECOMSOLUTIONIT_CHATBOT_TTS_API_KEY'), // default: same as api_key
    'tts_model' => env('FBECOMSOLUTIONIT_CHATBOT_TTS_MODEL', 'tts-1'), // OpenAI default; for Groq use canopylabs/orpheus-v1-english
    'tts_voice' => env('FBECOMSOLUTIONIT_CHATBOT_TTS_VOICE'),
    'tts_rate' => env('FBECOMSOLUTIONIT_CHATBOT_TTS_RATE', 1),
    'tts_pitch' => env('FBECOMSOLUTIONIT_CHATBOT_TTS_PITCH', 1),
    'daily_limit_per_customer' => env('FBECOMSOLUTIONIT_CHATBOT_DAILY_LIMIT', 20),
    'monthly_limit' => env('FBECOMSOLUTIONIT_CHATBOT_MONTHLY_LIMIT', 1000),
];
$socialMeta = [
    'meta_app_id' => env('META_APP_ID'),
    'meta_app_secret' => env('META_APP_SECRET'),
];

return [

    // "demo" or "production". In production, mock integrations and demo data
    // are refused. See docs/DECISIONS.md D-009.
    'mode' => env('APP_MODE', 'production'),

    // Public demo (only with APP_MODE=demo): the admin login is shown to everyone, so risky
    // actions are refused (App\Domain\Settings\PublicDemo) and the sign-in page shows the login.
    'public_demo' => (bool) env('FBECOMSOLUTIONIT_PUBLIC_DEMO', false),

    // True only on a fresh copy before the web setup has finished (written by bootstrap/first-run.php).
    // Every page then goes to /setup and nothing touches the database.
    'setup' => (bool) env('FBECOMSOLUTIONIT_SETUP', false),

    // Shared hosting has no always-running queue worker: the scheduler (cron) works the queue instead.
    'queue_via_cron' => (bool) env('QUEUE_VIA_CRON', false),

    // Testing only: adds a second fold-out group ("Test drawer") to the admin menu, so the browser tests
    // (and a developer) can check moving between pages inside two drawers. Never set on a real shop.
    // L-33: renamed from HS_TEST_MENU; the old name still works as a fallback.
    'test_menu' => (bool) env('FBECOMSOLUTIONIT_TEST_MENU', env('HS_TEST_MENU', false)),

    // "Support" link at the bottom of the admin menu (opens the project's support page in a new tab).
    // Set FBECOMSOLUTIONIT_SUPPORT_URL= (empty) in .env to hide it.
    'support_url' => env('FBECOMSOLUTIONIT_SUPPORT_URL', 'https://wa.me/8801835407350'),

    // URL path of the admin panel, e.g. https://shop.com/admin
    'admin_path' => trim(env('ADMIN_PATH', 'admin'), '/') ?: 'admin',

    // Language of the admin panel (the storefront uses APP_LOCALE).
    'admin_locale' => env('ADMIN_LOCALE', 'en'),

    // Filesystem disk for uploaded images ("public" = this server; "s3" for Cloudflare R2 / S3).
    'media_disk' => env('MEDIA_DISK', 'public'),

    // Largest video file a landing page accepts, in MB (sent in small pieces, so the
    // server's upload limit does not matter; this only protects the disk).
    'landing_video_max_mb' => (int) env('LANDING_VIDEO_MAX_MB', 50),

    // Settings ("footer" or "about"); the credit itself cannot be disabled.
    'attribution' => [
        'text' => 'FB Ecom Solution IT',
        'author' => 'Torikul Islam',
        'url' => 'https://github.com/torikulislam-coder',
        'source_url' => env('FBECOMSOLUTIONIT_SOURCE_URL', 'https://github.com/torikulislam-coder/E-Commerce'),
    ],

    // "Developed by" WhatsApp number in the footer credit (L-31).
    'developer_whatsapp' => env('FBECOMSOLUTIONIT_DEVELOPER_WHATSAPP', '8801943264454'),

    // Add-ons (docs/ADDONS.md): folders searched for add-ons, and add-ons switched off (slugs).
    // Trust boundary (M-22): an add-on is CODE. Only install add-ons from a source
    // you trust, and never point an upload feature at storage/app/addons — any file
    // written there becomes code on the next request. Add-ons that ship an
    // integrity.json (sha256 of the folder, recorded when the add-on was packaged)
    // are verified before they are loaded; a mismatch refuses the add-on.
    'addons' => [
        'paths' => [base_path('addons'), storage_path('app/addons')],
        'disabled' => array_values(array_filter(array_map('trim', explode(',', (string) env('FBECOMSOLUTIONIT_ADDONS_DISABLED', ''))))),
    ],

    // In-app updates (Admin → System → Updates). Releases come from this copy's own repository, so an
    // update never replaces its changes with the original FB Ecom Solution IT files. The token is only needed while that repository is private.
    'updates' => [
        'repo' => env('FBECOMSOLUTIONIT_UPDATE_REPO', 'torikulislam-coder/E-Commerce'),
        'token' => env('FBECOMSOLUTIONIT_UPDATE_TOKEN'),
    ],

    // Default business profile (FB Ecom Solution IT), used until the owner saves Admin → Settings → Business.
    'business' => [
        'name' => env('APP_NAME', 'My Shop'),
        'site_name' => env('APP_NAME', 'My Shop'),
        'tagline' => 'Complete Digital Service Agency',
        'phone' => '01835407350',
        'whatsapp' => '',
        'email' => 'fbecomsolutionit@gmail.com',
        'address' => '',
        'currency' => 'BDT',
        'currency_symbol' => '৳',
        'primary_color' => '#065F46',
        'accent_color' => '#0B7A55',
        'facebook_url' => '',
        'instagram_url' => '',
        'youtube_url' => '',
        'tiktok_url' => '',
        'attribution_placement' => 'footer',
        // Printed on invoices. Empty invoice name = the business name.
        'invoice_name' => '',
        'bin' => '',
        'invoice_footer' => '',
    ],

    // Storefront texts (editable in Admin → Settings → Storefront).
    'storefront' => [
        'announcement' => '',
        'hero_title' => '',
        'hero_subtitle' => '',
        'hero_cta' => '',
        'hero_image_path' => null,
        'show_whatsapp_button' => true,
        'show_search' => true,
        // Home page sections (switch each off in Settings → Storefront).
        'home_slider' => true,
        'home_categories' => true,
        'home_best_sellers' => true,
        'home_category_rows' => true,
        'home_all_products' => true,
        'home_reviews' => true,
        // Product cards
        'cards_per_row' => 4,             // desktop: 3, 4 or 5
        'image_shape' => 'square',        // square | portrait
        'quick_add' => 'always',          // always | hide
        'show_discount_badge' => true,
        'show_stock_left' => false,       // "Only 3 left" when stock is at or under the product's low-stock alert
        // Recent-order popup (Admin → Settings → Storefront): real orders only, first name + district.
        'order_popup_enabled' => true,
        'order_popup_interval' => 9,       // seconds between popups (6-30)
        'order_popup_show_product' => true,
        // Landing pages: the sticky "Order now" bar on phones (Settings → Website widgets).
        'show_landing_order_bar' => true,
    ],

    // Shop open / coming soon and search engines (Settings → Website & domain).
    'shop' => [
        'open' => true,
        'closed_message' => '',
    ],
    'seo' => [
        'home_title' => '',
        'home_description' => '',
        'allow_indexing' => true,
    ],

    // Delivery defaults in poisha (Phase 4 adds full delivery zones).
    'delivery' => [
        'inside_dhaka_charge' => 7000,
        'outside_dhaka_charge' => 13000,
        'inside_dhaka_days' => '1–2',
        'outside_dhaka_days' => '2–4',
    ],

    // Checkout form (editable in Admin → Settings → Checkout).
    'checkout' => [
        'require_district' => true,
        'require_thana' => false,
        'show_email' => true,
        'show_billing_address' => true,
        'min_order_amount' => 0,          // poisha
        'terms_text' => null,
        'show_note' => true,
        'free_delivery_over' => 0,        // poisha; 0 = off. Whole shop, on top of each area's own limit.
    ],

    // Orders
    'orders' => [
        // 'HS' is intentional, not a missed rename: order numbers printed before
        // the rename start with HS-, and keeping the prefix avoids two prefixes
        // in the same shop's history. Change ORDER_NUMBER_PREFIX in .env to rebrand it.
        'number_prefix' => env('ORDER_NUMBER_PREFIX', 'HS'),
    ],

    // Storefront AI chatbot (text chat + voice call). The brain is an
    // OpenAI-compatible chat API — by default the free Groq Cloud plan
    // (console.groq.com, no card): base URL https://api.groq.com/openai/v1,
    // model openai/gpt-oss-20b. Free limits (Dec 2026): 10 requests/min,
    // 100/day, 200K tokens/day — the bot falls back to keyword answers when
    // they run out. Voice uses the browser's own speech recognition and
    // speech synthesis by default (free, no key); the same Groq key is the
    // Whisper fallback for browsers without it. The master toggle
    // (chatbot.enabled) hides the whole widget until the owner turns it on.
    // L-34: defined once above ($chatbot) and reused by 'overrides'.
    'chatbot' => $chatbot,

    // Social channels (Admin → Settings → Social media): ONLY Facebook and
    // WhatsApp. The AI brain is the same chatbot above — social replies use
    // its Groq key and knowledge; the toggles here switch each channel's
    // AI replies on/off. Tokens are stored encrypted in the database, never
    // in .env; only the Meta App ID/Secret may come from .env.
    'social' => [
        // L-34: defined once above ($socialMeta) and reused by 'overrides'.
        'meta_app_id' => $socialMeta['meta_app_id'],
        'meta_app_secret' => $socialMeta['meta_app_secret'],
        'webhook_verify_token' => env('SOCIAL_WEBHOOK_VERIFY_TOKEN'),
        'facebook_page_id' => '',
        'facebook_page_name' => '',
        'facebook_page_token' => '',
        'facebook_connected_at' => null,
        'facebook_comments_ai' => true,
        'facebook_messenger_ai' => true,
        'whatsapp_phone_number_id' => '',
        'whatsapp_display_number' => '',
        'whatsapp_token' => '',
        'whatsapp_connected_at' => null,
        'whatsapp_ai' => true,
        'greeting' => '',
        'spam_words' => 'ফ্রি টাকা,টাকা জিতুন,free money,click here,earn money,bit.ly,t.me,wa.me',
    ],

    // Values from .env that override settings saved in the admin panel.
    // Format: 'group.key' => env('ENV_VAR'). Integrations add their keys here.
    'overrides' => [
        'business.name' => env('BUSINESS_NAME'),
        'sms.bulksmsbd_api_key' => env('BULKSMSBD_API_KEY'),
        'sms.bulksmsbd_sender_id' => env('BULKSMSBD_SENDER_ID'),
        'payments.bkash_base_url' => env('BKASH_BASE_URL'),
        'payments.bkash_username' => env('BKASH_USERNAME'),
        'payments.bkash_password' => env('BKASH_PASSWORD'),
        'payments.bkash_app_key' => env('BKASH_APP_KEY'),
        'payments.bkash_app_secret' => env('BKASH_APP_SECRET'),
        'payments.sslcommerz_store_id' => env('SSLCOMMERZ_STORE_ID'),
        'payments.sslcommerz_store_password' => env('SSLCOMMERZ_STORE_PASSWORD'),
        'payments.aamarpay_store_id' => env('AAMARPAY_STORE_ID'),
        'payments.aamarpay_signature_key' => env('AAMARPAY_SIGNATURE_KEY'),
        'payments.nagad_base_url' => env('NAGAD_BASE_URL'),
        'payments.nagad_merchant_id' => env('NAGAD_MERCHANT_ID'),
        'payments.nagad_merchant_private_key' => env('NAGAD_PRIVATE_KEY'),
        'payments.nagad_public_key' => env('NAGAD_PUBLIC_KEY'),
        'payments.nagad_server_ip' => env('NAGAD_SERVER_IP'),
        'payments.rocket_base_url' => env('ROCKET_BASE_URL'),
        'payments.rocket_biller_id' => env('ROCKET_BILLER_ID'),
        'payments.rocket_terminal_id' => env('ROCKET_TERMINAL_ID'),
        'payments.rocket_password' => env('ROCKET_PASSWORD'),
        'couriers.steadfast_api_key' => env('STEADFAST_API_KEY'),
        'couriers.steadfast_secret_key' => env('STEADFAST_SECRET_KEY'),
        'couriers.steadfast_webhook_token' => env('STEADFAST_WEBHOOK_TOKEN'),
        'couriers.pathao_client_id' => env('PATHAO_CLIENT_ID'),
        'couriers.pathao_client_secret' => env('PATHAO_CLIENT_SECRET'),
        'couriers.pathao_username' => env('PATHAO_USERNAME'),
        'couriers.pathao_password' => env('PATHAO_PASSWORD'),
        'couriers.pathao_store_id' => env('PATHAO_STORE_ID'),
        'couriers.redx_api_token' => env('REDX_API_TOKEN'),
        'couriers.redx_store_id' => env('REDX_STORE_ID'),
        'tracking.meta_pixel_id' => env('META_PIXEL_ID'),
        'tracking.meta_capi_token' => env('META_CAPI_TOKEN'),
        'tracking.meta_test_code' => env('META_TEST_EVENT_CODE'),
        'tracking.ga4_measurement_id' => env('GA4_MEASUREMENT_ID'),
        'tracking.ga4_api_secret' => env('GA4_API_SECRET'),
        'tracking.gtm_id' => env('GTM_ID'),
        'tracking.gads_conversion_id' => env('GOOGLE_ADS_CONVERSION_ID'),
        'tracking.gads_purchase_label' => env('GOOGLE_ADS_PURCHASE_LABEL'),
        'tracking.tiktok_pixel_id' => env('TIKTOK_PIXEL_ID'),
        'tracking.tiktok_access_token' => env('TIKTOK_ACCESS_TOKEN'),
        'tracking.tiktok_test_code' => env('TIKTOK_TEST_EVENT_CODE'),
        'tracking.clarity_id' => env('CLARITY_PROJECT_ID'),
        'ecomdrive.business_id' => env('ECOMDRIVE_BUSINESS_ID'),
        'ecomdrive.api_key' => env('ECOMDRIVE_API_KEY'),
        'ecomdrive.webhook_secret' => env('ECOMDRIVE_WEBHOOK_SECRET'),
        'ecomdrive.base_url' => env('ECOMDRIVE_BASE_URL'),
        'ai.provider' => env('AI_PROVIDER'),
        'ai.api_key' => env('AI_API_KEY'),
        'ai.model' => env('AI_MODEL'),
        'ai.base_url' => env('AI_BASE_URL'),
        // L-34: derived from the single definitions above ($chatbot, $socialMeta).
        'chatbot.api_key' => $chatbot['api_key'],
        'chatbot.base_url' => $chatbot['base_url'],
        'chatbot.model' => $chatbot['model'],
        'chatbot.stt_url' => $chatbot['stt_url'],
        'chatbot.stt_api_key' => $chatbot['stt_api_key'],
        'chatbot.stt_model' => $chatbot['stt_model'],
        'chatbot.tts_url' => $chatbot['tts_url'],
        'chatbot.tts_api_key' => $chatbot['tts_api_key'],
        'chatbot.tts_model' => $chatbot['tts_model'],
        'chatbot.tts_voice' => $chatbot['tts_voice'],
        'social.meta_app_id' => $socialMeta['meta_app_id'],
        'social.meta_app_secret' => $socialMeta['meta_app_secret'],
    ],

    // Data retention (days). Personal data in incomplete checkouts is deleted
    // automatically after this many days (fbecomsolutionit:prune, runs daily).
    'retention' => [
        'incomplete_checkouts_days' => 90,
        'risk_assessments_days' => 365,
        'sms_log_days' => 180,
    ],

    // Cache lifetime for settings (seconds). Settings are also flushed on save.
    'settings_cache_ttl' => 86400,
];
