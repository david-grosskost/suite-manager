<?php

// The key pair of the signed links to the demos' phpMyAdmin.
return [
    'errors' => [
        'exists' => 'La paire de clés existe déjà. --force la remplace : il faudra alors redéployer toutes les démos.',
    ],

    'command' => [
        'created' => 'Paire de clés créée. Clé publique (la clé privée reste dans la base, chiffrée) :',
        'next' => 'Ensuite : php artisan github:sync-repository-settings (publie la clé publique), puis redéployez les démos : chacune ne reçoit la clé qu’à son prochain déploiement.',
    ],
];
