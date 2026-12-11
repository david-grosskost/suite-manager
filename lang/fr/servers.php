<?php

// The platform's servers (administrators).
return [
    'fields' => [
        'name' => 'Nom',
        'host' => 'Adresse',
        'provider' => 'Hébergeur',
        'ssh_host_key' => 'Empreinte SSH du serveur',
        'comment' => 'Commentaire',
        'hosts' => 'Accueille',
        'hosts_demos' => 'Démos',
        'hosts_staging' => 'Staging',
        'hosts_production' => 'Prods',
    ],

    'index' => [
        'title' => 'Serveurs',
        'create' => 'Ajouter un serveur',
        'actions' => 'Actions',
        'hosts_nothing' => 'Rien',
    ],

    'filter' => [
        'label' => 'Afficher les serveurs',
        'active' => 'En service',
        'retired' => 'Retirés',
    ],

    'form' => [
        'identity' => 'Identification',
        'ssh' => 'Connexion SSH',
        'hosts' => 'Usages',
        'name_help' => 'Le nom court du dépôt server : minuscules, chiffres et tirets (vps-ovh).',
        'provider_help' => 'La liste se gère dans la page',
        'host_help' => 'Le nom de domaine (ou l’adresse IP) où les workflows se connectent.',
        'ssh_host_key_help' => 'La clé publique du serveur, saisie une seule fois ici au lieu d’être recopiée dans chaque dépôt (DEPLOY_KNOWN_HOSTS). Une ligne de ssh-keyscan est acceptée telle quelle.',
        'comment_help' => 'Notes libres pour l’équipe : ce qui tourne dessus, particularités, contacts…',
        'hosts_help' => 'Une case décochée retire le serveur de ce qui est proposé (au commercial pour les démos). Ce qui tourne déjà dessus n’est pas touché.',
    ],

    'create' => [
        'title' => 'Ajouter un serveur',
        'intro' => 'Le serveur doit déjà être installé en suivant le guide « VPS pour les nuls » (utilisateur deploy, reverse proxy, sauvegardes) : l’ajouter ici ne l’installe pas.',
        'submit' => 'Enregistrer',
    ],

    'edit' => [
        'title' => 'Modifier :name',
        'submit' => 'Enregistrer',
    ],

    'actions' => [
        'edit' => 'Modifier',
        'retire' => 'Retirer du service',
        'reactivate' => 'Remettre en service',
        'cancel' => 'Annuler',
        'confirm_retire' => ':name ne sera plus proposé nulle part. Ce qui tourne dessus n’est pas touché, et vous pourrez le remettre en service. Retirer ce serveur ?',
    ],

    'flash' => [
        'created' => 'Le serveur :name est enregistré.',
        'updated' => 'Les informations de :name sont enregistrées.',
        'retired' => 'Le serveur :name est retiré du service.',
        'reactivated' => 'Le serveur :name est remis en service.',
    ],

    'errors' => [
        'name_format' => 'Le nom ne contient que des minuscules, des chiffres et des tirets, et ne commence pas par un tiret.',
        'host_format' => 'L’adresse doit être un nom de domaine (vps-ovh.exemple.fr) ou une adresse IP.',
        'ssh_host_key_format' => 'L’empreinte doit être une clé publique SSH : son type (ssh-ed25519…) suivi de la clé.',
    ],
];
