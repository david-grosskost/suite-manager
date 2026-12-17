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

    // « Passer en prod » from a ready demo: the client's repository, then its production.
    'creation' => [
        'title' => 'Passer en prod',
        'submit' => 'Passer en prod',
        'client' => 'Le client',
        'servers' => 'Les serveurs',
        'progress' => 'Avancement',
        'help' => 'La démo :demo devient la prod du client. Le Suite Manager crée son dépôt GitHub, le règle, puis la suite viendra pas à pas.',
        'repository_preview' => 'Son dépôt (aperçu) :',
        'servers_help' => 'La prod sur un serveur qui accueille des prods et qui répond, le staging sur un serveur qui accueille des préproductions.',
        'unreachable_option' => ':name (ne répond pas)',
        'confirm_title' => 'Passer :client en prod ?',
        'confirm_text' => 'Le dépôt GitHub du client est créé tout de suite (public, comme les autres clients) et réglé. Rien n’est encore déployé.',
        'description' => 'SuiteCRM de :name',
        'badge' => 'En création : :step',
        'background' => 'Le Suite Manager y travaille en tâche de fond : cette page se met à jour toute seule.',
        'later' => 'Bientôt dans le Suite Manager',
        'retry' => 'Relancer',
        'waiting_approval' => 'En attente de l’approbation de David dans GitHub',
        'run' => 'Voir l’exécution dans GitHub',
        'pull_request' => 'Voir la pull request d’initialisation',
        'checks_running' => 'Contrôles de la pull request en cours : elle sera fusionnée quand tout est vert.',
        'next' => 'Prochaine étape : la version 0.1.0 (à venir)',
        'public_key' => 'Clé de déploiement',
        'fields' => [
            'name' => 'Nom du client',
            'repository' => 'Dépôt',
            'demo' => 'Démo d’origine',
            'production_server' => 'Serveur de la prod',
            'staging_server' => 'Serveur du staging',
        ],
        'steps' => [
            'repository' => 'Créer le dépôt',
            'settings' => 'Régler le dépôt',
            'key' => 'Clé de déploiement',
            'init' => 'Initialiser le dépôt',
            'release' => 'Première version',
            'promote' => 'Passage en prod',
            'done' => 'En prod',
        ],
        'status' => [
            'pending' => 'À venir',
            'running' => 'En cours',
            'done' => 'Fait',
            'failed' => 'Échec',
        ],
        'errors' => [
            'name' => 'Ce nom ne donne pas d’adresse utilisable : des lettres et des chiffres, :max caractères au plus une fois mis en forme.',
            'exists' => 'Le dépôt :repository existe déjà dans GitHub.',
            'unreachable' => 'Ce serveur ne répond pas : choisissez-en un autre, ou attendez qu’il réponde.',
            'ovh' => 'La clé OVH du DNS manque dans le .env du Suite Manager (:keys) : ajoutez-la, puis « Relancer ».',
            'host_key' => 'La clé d’hôte SSH du serveur :server n’est pas enregistrée : renseignez-la dans Serveurs, puis « Relancer ».',
            'reviewer' => 'Personne pour approuver la prod : GITHUB_PRODUCTION_REVIEWER (ou GITHUB_OWNER) manque dans le .env.',
            'key_run' => 'L’autorisation de la clé n’a pas abouti (:status) : voyez l’exécution dans GitHub. « Relancer » crée une nouvelle clé.',
            'init_run' => 'L’initialisation n’a pas abouti (:status) : voyez l’exécution dans GitHub, puis « Relancer ».',
            'no_pull_request' => 'L’initialisation a réussi, mais sa pull request (:branch) est introuvable : voyez le dépôt dans GitHub, puis « Relancer ».',
            'checks' => 'Un contrôle de la pull request d’initialisation a échoué (:checks) : elle n’est pas fusionnée. Corrigez-la, puis « Relancer ».',
            'conflict' => 'La pull request d’initialisation est en conflit avec main : elle n’est pas fusionnée. Corrigez-la dans GitHub, puis « Relancer ».',
            'lost' => 'GitHub n’a pas répondu à temps (approbation ou contrôles trop longs) : « Relancer » reprend où l’étape en était.',
        ],
        'flash' => [
            'started' => 'C’est parti pour :name : le Suite Manager crée son dépôt.',
            'retried' => 'L’étape est relancée.',
        ],
    ],
];
