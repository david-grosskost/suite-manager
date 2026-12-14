<?php

/*
 * The demos of the platform: created by the workflows of the core repository.
 */
return [
    // demo-<client>.<domain>, the domain of the "demo" GitHub environment.
    'domain' => env('DEMO_DOMAIN', 'david-grosskost.fr'),

    'repository' => env('DEMO_REPOSITORY', 'suitecrm-core'),

    // The workflow downloads the client's logo from the suite-manager: GitHub
    // must reach it, which is not the case of a development machine.
    'logos' => env('DEMO_LOGOS', env('APP_ENV') !== 'local'),
];
