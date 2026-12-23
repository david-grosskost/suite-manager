<?php

// Hébergement › Surveillance: what Grafana says of the servers and the sites.
return [
    'title' => 'Surveillance',
    'intro' => 'L’état des serveurs et des sites des clients, relevé chaque minute par Grafana.',
    'read_at' => 'Dernier relevé le :date.',
    'never_read' => 'Pas encore de relevé.',
    'refresh' => 'Actualiser',
    'refreshing' => 'Lecture en cours',
    'open_grafana' => 'Ouvrir Grafana',
    'open_grafana_title' => 'Ouvrir Grafana dans un nouvel onglet',

    'states' => [
        'ok' => 'Tout va bien',
        'warning' => 'Attention',
        'problem' => 'Problème',
        'unknown' => 'Inconnu',
    ],

    'severities' => [
        'critical' => 'Critique',
        'warning' => 'Attention',
    ],

    'not_configured' => [
        'title' => 'La surveillance n’est pas configurée.',
        'text' => 'Il manque l’adresse ou le jeton de Grafana dans le fichier .env du Suite Manager (GRAFANA_URL et GRAFANA_TOKEN). La marche à suivre est dans docs/production.md, « Surveillance ».',
    ],

    'outdated' => [
        'title' => 'L’état actuel n’est pas connu.',
        'failure' => 'La dernière lecture a échoué : :reason',
        'old' => 'Le dernier relevé a plus de 5 minutes.',
        'none' => 'Rien n’a encore été lu dans Grafana.',
        'values' => 'Les valeurs et les alertes affichées sont les dernières connues.',
    ],

    'failures' => [
        'silent' => 'Grafana ne répond pas.',
        'refused' => 'Grafana refuse le jeton (erreur :status).',
        'status' => 'Grafana a répondu par une erreur (:status).',
        'unreadable' => 'La réponse de Grafana n’a pas pu être lue.',
    ],

    'alerts' => [
        'title' => 'Alertes en cours',
        'none' => 'Aucune alerte en cours.',
        'none_unknown' => 'Aucune alerte connue.',
        'severity' => 'Gravité',
        'alert' => 'Alerte',
        'since' => 'Depuis',
        'advice' => 'Que faire : :text',
    ],

    'servers' => [
        'title' => 'Serveurs',
        'none' => 'Aucun serveur.',
        'server' => 'Serveur',
        'state' => 'État',
        'cpu' => 'Processeur',
        'memory' => 'Mémoire',
        'disk' => 'Disque',
        'unknown_server' => 'Pas enregistré dans le Suite Manager',
    ],

    'sites' => [
        'title' => 'Sites en production',
        'none' => 'Aucun site en production.',
        'site' => 'Client ou site',
        'state' => 'État',
        'address' => 'Adresse',
        'duration' => 'Temps de réponse',
        'milliseconds' => ':count ms',
        'certificate' => 'Certificat',
        'certificate_days' => '{0} expire aujourd’hui|{1} encore 1 jour|[2,*] encore :count jours',
        'certificate_expired' => 'expiré',
        'unknown_client' => 'Client inconnu du Suite Manager',
        'backup' => 'Sauvegarde',
    ],

    // The backups and the standby copies: shown, never started nor restored here.
    'backups' => [
        'title' => 'Sauvegardes',
        'states' => [
            'ok' => 'À jour',
            'pending' => 'À venir',
            'late' => 'En retard',
            'missing' => 'Absente',
            'unknown' => 'Inconnu',
            'disabled' => 'Pas de copie',
        ],
        'first_nightly' => 'Première sauvegarde cette nuit.',
        'first_standby' => 'Première copie dans l’heure qui vient, ou selon le réglage du client.',
        'last_failed' => 'La dernière tentative a échoué.',
        'reasons' => [
            'off' => 'Pas de copie, réglage du client.',
            'no-host' => 'Aucun serveur de secours n’est réglé pour cette prod.',
            'invalid' => 'Le réglage de la copie est refusé par le serveur.',
            'not-prepared' => 'Le serveur de secours n’est pas encore préparé.',
            'stopped' => 'La prod est arrêtée : pas de nouvelle copie.',
            'other' => 'Cette prod n’est pas copiée.',
        ],
        'types' => [
            'nightly' => 'Nuit',
            'pre-deploy' => 'Avant déploiement',
            'pre-promote' => 'Avant mise en production',
            'pre-move' => 'Avant déménagement',
            'post-move' => 'Après déménagement',
            'pre-seed' => 'Avant import de données',
            'pre-retire' => 'Avant retrait',
            'other' => 'Autre',
        ],
        'nightly' => 'Sauvegarde de nuit',
        'standby' => 'Copie de secours',
        'latest' => 'Dernière',
        'none' => 'Aucune',
        'on_server' => 'Sauvegarde gardée sur :server',
        'kept_on' => 'Copie gardée sur :server',
        'read_at' => 'Liste relevée le :date (heure de Paris).',
        'never_read' => 'Pas encore de relevé.',
        'unknown_help' => 'L’état actuel n’est pas connu : la surveillance n’est pas configurée, ne répond pas, ou la liste du serveur est trop ancienne. Les dates affichées sont les dernières connues.',
        'restore' => 'Une restauration se fait sur le serveur, avec un développeur.',
        'not_deployed' => 'Ce client n’a pas encore de production : rien à sauvegarder.',
        'dates_backup' => 'Sauvegardes du serveur',
        'dates_standby' => 'Copies de secours',
        'no_dates' => 'Aucune date connue.',
        'date' => 'Date',
        'type' => 'Type',
        'server' => 'Serveur',
        'snapshot' => 'Identifiant',
        'keeper' => 'Gardée sur',

        'last_run' => 'Dernier passage',
        'result' => 'Résultat',
        'succeeded' => 'Réussi',
        'failed' => 'En échec',
        'size' => 'Taille du dépôt',
        'size_standby' => 'Copies sur :server',
        'productions' => 'Prods de ce serveur',
        'no_productions' => 'Aucune prod connue sur ce serveur.',
        'client' => 'Client',
    ],

    // The cards of a server's page and of a client's page.
    'card' => [
        'title' => 'Surveillance',
        'details' => 'Voir la surveillance',
    ],

    'flash' => [
        'refreshed' => 'La surveillance est à jour.',
    ],

    'push' => [
        'start' => [
            'title' => 'Alerte critique : :name',
            'body' => ':summary',
        ],
        'end' => [
            'title' => 'Rétabli : :name',
            'body' => 'C’était : :summary',
        ],
    ],
];
