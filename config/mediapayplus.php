<?php

return [

    'base_url' => env('MEDIAPAYPLUS_BASE_URL', 'https://dc.mediapayplus.com'),
    'api_key'  => env('MEDIAPAYPLUS_API_KEY', ''),

    // Must match the `services.lp_name` row already configured for this service.
    'lp_name'      => env('MEDIAPAYPLUS_LP_NAME', 'gr54999ai'),
    'service_id'   => env('MEDIAPAYPLUS_SERVICE_ID', 36),
    'service_name' => env('MEDIAPAYPLUS_SERVICE_NAME', 'GR 54999 AI'),

    // Greece MCC, used to build the `nwc` (mcc+mnc) operator lookup key from the MO callback's mnc.
    'mcc' => env('MEDIAPAYPLUS_MCC', '202'),

    'keywords' => [
        'optin'  => 'AI',
        'optout' => 'STOP',
    ],

    // MediaPayPlus connectionId per operator, keyed by `operators.name` (uppercased).
    'connections' => [
        'COSMOTE'  => (int) env('MEDIAPAYPLUS_CONNECTION_COSMOTE', 3),
        'WIND'     => (int) env('MEDIAPAYPLUS_CONNECTION_WIND', 4),
        'VODAFONE' => (int) env('MEDIAPAYPLUS_CONNECTION_VODAFONE', 6),
    ],

    // shortcode => tariff, per the onboarding docs.
    'shortcodes' => [
        '54999' => 0.00,
        '19000' => 0.57,
        '19999' => 2.29,
    ],

    // Premium shortcode used to send the billed welcome/content MT.
    'default_shortcode' => env('MEDIAPAYPLUS_DEFAULT_SHORTCODE', '19999'),

    // Free/administrative shortcode (tariff 0.00 above) — the one printed on the MO-confirm
    // banner ("SEND {keyword} TO 54999") and used for unbilled service texts (unsubscribe
    // confirmation, error/keyword-mismatch notice). Never used for premium content.
    'free_shortcode' => env('MEDIAPAYPLUS_FREE_SHORTCODE', '54999'),

    // Regulatory ceiling (EETT, Greece) on total confirmed charges per subscriber per
    // calendar month, inc. VAT. Enforced in RebillService and SubscribeService before
    // any billed MT (initial fallback or daily rebill) goes out.
    'monthly_cap' => (float) env('MEDIAPAYPLUS_MONTHLY_CAP', 27.48),
];