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
