<?php

// The clients' productions (« Clients »), read from GitHub.
return [
    'fields' => [
        'client' => 'Client',
        'production' => 'Adresse de la prod',
        'server' => 'Serveur',
        'deployed' => 'Version déployée',
        'release' => 'Dernière version',
        'repository' => 'Dépôt',
    ],

    'index' => [
        'title' => 'Clients',
        'intro' => 'Les productions des clients, lues dans GitHub (dépôts suitecrm-client-*) et gardées :minutes minutes.',
        'refresh' => 'Actualiser',
        'open_repository' => 'Ouvrir le dépôt :name dans GitHub',
        'load_error' => 'GitHub n’a pas pu être lu. Réessayez dans un moment.',
    ],

    'state' => [
        'never_deployed' => 'Jamais déployé',
        'no_release' => 'Aucune version',
        'unknown_server' => 'Serveur non enregistré',
        'newer' => 'Plus récente',
        'newer_title' => 'Cette version n’est pas encore en production.',
    ],

    'flash' => [
        'refreshed' => 'Les clients vont être relus dans GitHub.',
    ],
];
