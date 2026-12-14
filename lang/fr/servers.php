<?php

// The platform's servers (administrators).
return [
    'fields' => [
        'name' => 'Nom',
        'host' => 'Adresse',
        'provider' => 'Hébergeur',
        'ssh_host_key' => 'Clé SSH du serveur',
        'comment' => 'Commentaire',
        'hosts' => 'Accueille',
        'hosts_demos' => 'Démos',
        'hosts_staging' => 'Préproduction',
        'hosts_production' => 'Production',
        'status' => 'État',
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

    'status' => [
        'active' => 'En service',
        'retired' => 'Retiré',
    ],

    'form' => [
        'identity' => 'Identification',
        'ssh' => 'Connexion SSH',
        'hosts' => 'Usages',
        'host_placeholder' => 'vps-….david-grosskost.fr ou adresse IP',
        'ssh_host_key_help_before' => 'Pour l’obtenir, lancez la commande',
        'ssh_host_key_command' => 'ssh-keyscan -t ed25519 :host',
        'ssh_host_key_command_host' => 'adresse-du-serveur',
        'ssh_host_key_help_after' => 'dans un terminal, puis collez ici la ligne affichée.',
    ],

    'create' => [
        'title' => 'Ajouter un serveur',
        'submit' => 'Enregistrer',
    ],

    'edit' => [
        'title' => 'Modifier :name',
        'submit' => 'Enregistrer',
    ],

    'actions' => [
        'retire' => 'Retirer du service',
        'reactivate' => 'Remettre en service',
    ],

    'confirm' => [
        'title' => 'Retirer :name du service ?',
        'text' => 'Il ne sera plus proposé. Ce qui tourne dessus n’est pas touché.',
    ],

    'flash' => [
        'created' => 'Le serveur :name est enregistré.',
        'updated' => 'Les informations de :name sont enregistrées.',
        'retired' => 'Le serveur :name est retiré du service.',
        'reactivated' => 'Le serveur :name est remis en service.',
    ],

    'errors' => [
        'host_format' => 'L’adresse doit être un nom de domaine (vps-ovh.exemple.fr) ou une adresse IP.',
        'ssh_host_key_format' => 'La clé doit être une clé publique SSH : son type (ssh-ed25519…) suivi de la clé.',
    ],
];
