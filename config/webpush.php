<?php

use NotificationChannels\WebPush\PushSubscription;

/*
 * Browser push notifications (laravel-notification-channels/webpush).
 * The VAPID keys identify the Suite Manager to the browsers' push services:
 * generated once by `php artisan webpush:vapid --show`, pasted in the .env,
 * never changed (every subscription is tied to the public key).
 */
return [

    'vapid' => [
        // Who the push services may contact: the Suite Manager's address.
        'subject' => env('VAPID_SUBJECT', env('APP_URL')),
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        'pem_file' => env('VAPID_PEM_FILE'),
    ],

    'model' => PushSubscription::class,

    'table_name' => 'push_subscriptions',

    'database_connection' => env('DB_CONNECTION', 'mariadb'),

    'client_options' => [],

    'automatic_padding' => env('WEBPUSH_AUTOMATIC_PADDING', true),

];
