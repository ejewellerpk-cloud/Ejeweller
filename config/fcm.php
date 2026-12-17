<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Private service-account path (relative to storage/app)
    |--------------------------------------------------------------------------
    | Never store the JSON under public/ or public/storage.
    */
    'credentials_relative_path' => env('FCM_CREDENTIALS_PATH', 'private/fcm/service-account.json'),

    /*
    |--------------------------------------------------------------------------
    | Queue
    |--------------------------------------------------------------------------
    | Prefer database + cron worker on cPanel. When connection is "sync",
    | checkout still avoids blocking via afterResponse where possible.
    */
    'queue_connection' => env('FCM_QUEUE_CONNECTION', env('QUEUE_CONNECTION', 'sync')),
    'queue_name'       => env('FCM_QUEUE', 'notifications'),
    'use_queue'        => filter_var(env('FCM_USE_QUEUE', true), FILTER_VALIDATE_BOOL),

    /*
    |--------------------------------------------------------------------------
    | Send behaviour
    |--------------------------------------------------------------------------
    */
    'http_timeout'           => (int) env('FCM_HTTP_TIMEOUT', 12),
    'max_retries'            => (int) env('FCM_MAX_RETRIES', 3),
    'oauth_cache_seconds'    => (int) env('FCM_OAUTH_CACHE_SECONDS', 3300),
    'deactivate_circuit_pct' => (float) env('FCM_DEACTIVATE_CIRCUIT_PCT', 40),
    'deactivate_circuit_min' => (int) env('FCM_DEACTIVATE_CIRCUIT_MIN', 5),

    /*
    |--------------------------------------------------------------------------
    | Client deep links (path only; APP_URL is prefixed at send time)
    |--------------------------------------------------------------------------
    */
    'customer_order_path' => '/account/order-details/{id}',
    'admin_order_path'    => '/admin/online-orders/show/{id}',
];
