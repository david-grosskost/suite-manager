<?php

// Hébergement › Configuration: the settings between the servers.
return [
    'title' => 'Configuration de l’hébergement',

    'states' => [
        'in-place' => 'En place',
        'to-do' => 'À faire sur le serveur',
        'none' => 'Aucun secours',
        'unknown' => 'Inconnu',
    ],

    'links' => [
        'title' => 'Serveurs de secours',
        'intro' => 'Chaque serveur copie régulièrement ses prods sur son serveur de secours. S’il tombe en panne, ses prods repartent de là-bas.',
        'only_recorded' => 'Changer le choix ici ne change rien sur les serveurs : le Suite Manager n’y a pas accès. Il faut ensuite suivre les étapes affichées plus bas.',
        'old_copies' => 'Après un changement, les anciennes copies restent sur l’ancien serveur de secours.',
        'server' => 'Serveur',
        'chosen' => 'Secours choisi',
        'used' => 'Secours utilisé',
        'state' => 'État',
        'none' => 'Aucun',
        'unknown' => 'Inconnu',
        'choose' => 'Serveur de secours de :server',
        'save' => 'Enregistrer',
        'productions' => '{0} Aucune prod|{1} 1 prod|[2,*] :count prods',
        'no_copy_yet' => 'Aucune copie n’y est encore.',
        'unprotected' => 'Une panne de ce serveur ferait perdre ses prods.',
        'choose_used' => 'Ce serveur copie déjà ses prods : choisissez ici le même serveur de secours.',
        'empty' => 'Aucun serveur n’héberge de prods.',
        'blind_not_configured' => 'La surveillance n’est pas configurée : le Suite Manager ne peut pas vérifier ce qui est en place sur les serveurs. Le choix reste possible.',
        'blind_outdated' => 'La surveillance ne répond plus : le Suite Manager ne sait pas ce qui est en place sur les serveurs. Le choix reste possible.',
    ],

    // « Mise en place » of docs/secours.md, in the server repository.
    'setup' => [
        'title' => 'Mise en place : :server vers :standby',
        'unknown' => 'L’état est inconnu : à suivre seulement si ce n’est pas déjà fait.',
        'on' => 'Sur :server',
        'setting' => 'La ligne à mettre dans /srv/server/.env (elle remplace la ligne STANDBY_HOST existante) :',
        'command' => 'À lancer :',
        'show' => 'Voir les étapes',
        'copy' => 'Copier',
        'copied' => 'Copié',
        'steps' => [
            'prepare' => 'Préparer l’envoi des copies',
            'authorize' => 'Autoriser ce serveur à déposer ses copies',
            'copy' => 'Créer le dépôt et faire la première copie',
            'alert' => 'Être prévenu si les copies s’arrêtent',
        ],
        'help' => [
            'prepare' => 'La commande crée une clé et un mot de passe sur le serveur, puis affiche deux commandes « cat » pour l’étape 2.',
            'authorize' => 'La commande demande la clé publique et le mot de passe : les copier depuis :server, avec les deux « cat » affichés à l’étape 1. Le mot de passe ne passe jamais par le Suite Manager, un chat ou un dépôt. Si l’étape 1 affiche un autre nom que « :sender » après FROM=, utiliser celui-là.',
            'copy' => 'À lancer une par une. La dernière programme un passage tous les quarts d’heure.',
            'alert' => 'D’abord, sur healthchecks.io, créer le contrôle « srv-standby-:sender » (Period 1 hour, Grace 1 hour), s’il n’existe pas déjà. La commande demande son adresse de signal.',
        ],
        'check' => 'Pour vérifier sans rien copier : make standby@check, dans /srv/server sur :server. L’état passe à « En place » après la première copie, au relevé suivant de la surveillance.',
    ],

    'exceptions' => [
        'title' => 'Exceptions',
        'intro' => 'Ces clients ont leur propre serveur de secours (STANDBY_HOST dans le .env de leur dépôt).',
        'client' => 'Client',
        'server' => 'Serveur de la prod',
        'expected' => 'Secours du serveur',
        'kept_on' => 'Copie gardée sur',
        'none' => 'Aucune : toutes les copies connues partent sur le serveur de secours de leur serveur.',
        'unknown' => 'Aucune connue. Les serveurs à l’état « Inconnu » ne sont pas vérifiés.',
    ],

    'monitoring' => [
        'title' => 'Surveillance',
        'grafana' => 'Adresse de Grafana',
        'not_configured' => 'Pas configurée : les lignes GRAFANA_* du .env du Suite Manager sont vides.',
        'outdated' => 'Le dernier relevé est trop ancien ou a échoué : la liste n’est pas à jour.',
        'server' => 'Serveur',
        'measures' => 'Mesures',
        'sends' => 'Envoie ses mesures',
        'silent' => 'N’en envoie pas',
        'unknown' => 'Inconnu',
        'details' => 'Voir la surveillance',
    ],

    'errors' => [
        'itself' => 'Un serveur ne peut pas être son propre serveur de secours.',
    ],

    'flash' => [
        'chosen' => ':standby est choisi comme secours de :server. Rien n’a changé sur les serveurs.',
        'none' => ':server n’a plus de serveur de secours choisi. Rien n’a changé sur les serveurs.',
    ],
];
