<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // The GitHub API, to launch and follow the platform's workflows.
    'github' => [
        'owner' => env('GITHUB_OWNER', 'david-grosskost'),

        // The GitHub App the suite-manager acts as (installation on the owner).
        'app' => [
            'id' => env('GITHUB_APP_ID'),
            // Its Client ID, given to the SuiteCRM repositories (not secret).
            'client_id' => env('GITHUB_APP_CLIENT_ID'),
            'installation_id' => env('GITHUB_APP_INSTALLATION_ID'),
            // Relative to the project's root, or absolute.
            'private_key_path' => env('GITHUB_APP_PRIVATE_KEY_PATH', 'storage/app/private/github-app.pem'),
        ],

        // Who approves a client's deployments to production (its environment
        // production in GitHub): a GitHub login.
        'production_reviewer' => env('GITHUB_PRODUCTION_REVIEWER', env('GITHUB_OWNER', 'david-grosskost')),
    ],

    // The OVH API key limited to the DNS zone, given to each new client
    // repository (secrets OVH_*): its deployments point its addresses.
    'ovh' => [
        'application_key' => env('OVH_APPLICATION_KEY'),
        'application_secret' => env('OVH_APPLICATION_SECRET'),
        'consumer_key' => env('OVH_CONSUMER_KEY'),
    ],

    // The monitoring of the servers and the sites (make monitoring@token on
    // the server prints these three). Empty: the page says it is not set up.
    'grafana' => [
        'url' => env('GRAFANA_URL'),
        'token' => env('GRAFANA_TOKEN'),
        // Sent by Grafana with each of its calls (POST /webhooks/grafana).
        'webhook_secret' => env('GRAFANA_WEBHOOK_SECRET'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
