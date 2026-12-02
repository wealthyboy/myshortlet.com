<?php
return [
    'login_url' => env('POWER_STATS_LOGIN_URL', 'http://178.62.65.190/avenuemontaigne/index.php'),
    'history_url' => env('POWER_STATS_HISTORY_URL', 'http://178.62.65.190/avenuemontaigne/backoffice/clientservices/vendinghx.php'),
    'service_charge_url' => env('SERVICE_CHARGE_VENDOR_URL', 'http://178.62.65.190/avenuemontaigne/backoffice/clientservices/transactions-sc.php'),
    'service_charge_sync_enabled' => env('SERVICE_CHARGE_SYNC_ENABLED', false),
    'username' => env('POWER_STATS_USERNAME'),
    'password' => env('POWER_STATS_PASSWORD'),
    'username_field' => env('POWER_STATS_USERNAME_FIELD'),
    'password_field' => env('POWER_STATS_PASSWORD_FIELD'),
    'allow_insecure_http' => env('POWER_STATS_ALLOW_INSECURE_HTTP', false),
    'sync_days' => 14,
    'sync_enabled' => env('POWER_STATS_SYNC_ENABLED', false),
    'page_size' => 500,
    'max_pages' => 1000,
];
