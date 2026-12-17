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
        'version' => 'Version',
        'environment' => 'Environnement',
        'refresh' => 'Recopier la prod',
        'extensions' => 'Extensions',
        'other_extensions' => 'Autres extensions',
        'action' => 'Action',
        'status' => 'État',
        'launched_by' => 'Lancée par',
        'date' => 'Date',
    ],

    'environments' => [
        'production' => 'Production',
        'staging' => 'Staging (préproduction)',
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

    'show' => [
        'production' => 'La production',
        'releases' => 'Dernières versions',
        'releases_none' => 'Aucune version publiée.',
        'release_notes' => 'Notes de la version :tag',
        'runs' => 'Dernières actions',
        'runs_none' => 'Aucune action lancée.',
        'run_open' => 'Voir l’exécution dans GitHub',
        'waiting' => 'En attente d’approbation dans GitHub',
        'from_github' => 'Depuis GitHub',
        'load_error' => 'GitHub n’a pas pu être lu : :reason',
    ],

    'actions' => [
        'deploy' => [
            'label' => 'Déployer une version',
            'help' => 'La version est installée telle que publiée. En production, GitHub attend l’approbation d’une personne avant de la déployer.',
            'confirm_title' => 'Déployer :tag sur :environment ?',
            'confirm_text' => 'Le déploiement est lancé dans GitHub. En production, rien ne se passe avant l’approbation dans GitHub.',
            'none' => 'Aucune version publiée : rien à déployer.',
        ],
        'staging' => [
            'label' => 'Préparer le staging',
            'help' => 'Le staging reprend la dernière version du client. Recopier la prod y remet les données de la production : GitHub attend alors l’approbation de la production.',
            'refresh_help' => 'Les données du staging sont remplacées par celles de la production.',
            'confirm_title' => 'Préparer le staging de :client ?',
            'confirm_text' => 'Le staging est mis à jour dans GitHub. Avec la recopie de la prod, rien ne se passe avant l’approbation dans GitHub.',
        ],
        'extensions' => [
            'label' => 'Installer des extensions',
            'help' => 'Les extensions sont installées comme par le Chargeur de module, sur l’environnement choisi.',
            'confirm_title' => 'Installer :extensions sur :environment ?',
            'confirm_text' => 'L’installation est lancée dans GitHub.',
        ],
        'extensions_known' => 'Extensions connues',
        'extensions_other_help' => 'Noms des paquets sans « suitecrm-ext- », en minuscules, séparés par des espaces (ex. pwa login-background).',
        'submit' => 'Lancer',
    ],

    'runs' => [
        'status' => [
            'queued' => 'En file d’attente',
            'waiting' => 'En attente d’approbation',
            'in_progress' => 'En cours',
            'success' => 'Réussie',
            'failure' => 'Échouée',
            'cancelled' => 'Annulée',
            'lost' => 'Non suivie',
        ],
    ],

    'errors' => [
        'busy' => 'Une action est déjà en cours sur cet environnement du client : attendez qu’elle se termine.',
        'unknown_tag' => 'La version « :tag » n’est pas une version publiée de ce client.',
    ],

    'flash' => [
        'refreshed' => 'Les clients vont être relus dans GitHub.',
        'launched' => 'L’action est lancée dans GitHub : elle est suivie ci-dessous.',
        'launch_failed' => 'GitHub n’a pas lancé l’action : :reason',
    ],
];
