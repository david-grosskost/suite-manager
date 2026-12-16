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
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
