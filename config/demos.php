<?php

/*
 * The demos of the platform: created by the workflows of the core repository.
 */
return [
    // demo-<client>.<domain>, the domain of the "demo" GitHub environment.
    'domain' => env('DEMO_DOMAIN', 'david-grosskost.fr'),

    'repository' => env('DEMO_REPOSITORY', 'suitecrm-core'),

    // Public repository where the clients' logos are published for the workflow.
    'assets_repository' => env('DEMO_ASSETS_REPOSITORY', 'suite-manager-assets'),
];
