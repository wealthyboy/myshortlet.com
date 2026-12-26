<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Stripe, Mailgun, SparkPost and others. This file provides a sane
    | default location for this type of information, allowing packages
    | to have a conventional place to find your various credentials.
    |
    */

    'google_map' => ['map' => env('GOOGLE_MAP')],

    'currency_api' => [
        'key' => env('EXCHANGE_RATE_API_KEY'),
    ],

    // Invoice payment links use the same Paystack account as the booking
    // checkout. The public key is safe for the browser; the secret key is
    // only used to verify Paystack webhooks on the server.
    'paystack' => [
        'public_key' => env('PAYSTACK_PUBLIC_KEY', 'pk_live_c5fd554e0bc5c39d5f8f14b5f2a6263a403b9e55'),
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
        'webhook_signing_secret' => env('PAYSTACK_WEBHOOK_SIGNING_SECRET'),
        'hotel_collect_currencies' => explode(',', env('PAYSTACK_HOTEL_COLLECT_CURRENCIES', 'NGN,USD')),
        // The existing Paystack checkout handles card entry and authorization. Preserve explicit opt-outs.
        'expedia_vcc_enabled' => env('PAYSTACK_EXPEDIA_VCC_ENABLED', true),
        'expedia_vcc_currencies' => explode(',', env('PAYSTACK_EXPEDIA_VCC_CURRENCIES', 'USD')),
        // Only amounts independently verified in Expedia Partner Central, never the guest total.
        'expedia_payouts' => json_decode(env('PAYSTACK_EXPEDIA_PAYOUTS', '{}'), true) ?: [],
        // Values are per individual Paystack charge, in major currency units.
        // Keep these configurable so Finance can change them after Paystack's
        // written confirmation without a code deployment.
        'invoice_installment_limits' => [
            'NGN' => env('PAYSTACK_INVOICE_MAX_NGN', 4500000),
            'USD' => env('PAYSTACK_INVOICE_MAX_USD', 3000),
        ],
    ],

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.eu.mailgun.net'),
    ],
    'mailchimp' => [
        'secret' => env('MAILCHIMP_SECRET'),
        'list' => env('MAILCHIMP_LISTID'),
    ],
    'channex' => [
        'base_url' => env('CHANNEX_BASE_URL'),
        'key' => env('CHANNEX_API_KEY'),
        'webhook_secret' => env('CHANNEX_WEBHOOK_SECRET'),
        'webhook_secret_header' => env('CHANNEX_WEBHOOK_SECRET_HEADER', 'X-Channex-Webhook-Secret'),
        'ari_limit_per_minute' => env('CHANNEX_ARI_LIMIT_PER_MINUTE', 20),
        'ari_endpoint_limit_per_property' => env('CHANNEX_ARI_ENDPOINT_LIMIT_PER_PROPERTY', 10),
        'verification_token' => env('CHANNEX_VERIFICATION_TOKEN'),
    ],

    'channexpro' => [
        // One shared ChannexPro-issued token is used in both directions.
        // LIVE_EXPORT_TOKEN remains as a temporary fallback for existing installs.
        'shared_token' => env('CHANNEXPRO_SHARED_TOKEN', env('LIVE_EXPORT_TOKEN')),
        'base_url' => env('CHANNEXPRO_URL', 'https://channexpro.com'),
        'restrictions_key' => env('CHANNEXPRO_RESTRICTIONS_KEY'),
        'restrictions_property_id' => env('CHANNEXPRO_RESTRICTIONS_PROPERTY_ID'),
        'ari_source_property_id' => env('CHANNEXPRO_ARI_SOURCE_PROPERTY_ID'),
        'website_price_override' => env('CHANNEXPRO_WEBSITE_PRICE_OVERRIDE', false),
        'webhook_url' => env(
            'CHANNEXPRO_WEBHOOK_URL',
            rtrim(env('CHANNEXPRO_URL', 'https://channexpro.com'), '/').'/api/v1/source/webhook'
        ),
        'events_enabled' => env('CHANNEXPRO_EVENTS_ENABLED', true),
        'reservations_enabled' => env('CHANNEXPRO_RESERVATIONS_ENABLED', false),
    ],

    'live_export' => [
        'token' => env('LIVE_EXPORT_TOKEN'),
    ],

    'ses' => [
        'key' => env('SES_KEY'),
        'secret' => env('SES_SECRET'),
        'region' => env('SES_REGION', 'us-east-1'),
    ],
    'facebook' => [
        'client_id' => env('FACEBOOK_CLIENT_ID'),
        'client_secret' => env('FACEBOOK_CLIENT_SECRET'),
        'redirect' => env('FACEBOOK_URL'),
    ],
    'sparkpost' => [
        'secret' => env('SPARKPOST_SECRET'),
    ],
    'stripe' => [
        'model' => App\Models\User::class,
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook' => [
            'secret' => env('STRIPE_WEBHOOK_SECRET'),
            'tolerance' => env('STRIPE_WEBHOOK_TOLERANCE', 300),
        ],
    ],

];
