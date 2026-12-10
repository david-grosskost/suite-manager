<?php

// Who rents us the servers (administrators).
return [
    'fields' => [
        'name' => 'Nom',
        'servers_count' => 'Serveurs',
    ],

    'index' => [
        'title' => 'Hébergeurs',
        'create' => 'Ajouter un hébergeur',
        'actions' => 'Actions',
    ],

    'filter' => [
        'label' => 'Afficher les hébergeurs',
        'active' => 'Actifs',
        'deactivated' => 'Désactivés',
    ],

    'form' => [
        'identity' => 'Identification',
        'name_help' => 'Le nom proposé dans le formulaire des serveurs.',
    ],

    'create' => [
        'title' => 'Ajouter un hébergeur',
        'submit' => 'Enregistrer',
    ],

    'edit' => [
        'title' => 'Modifier :name',
        'submit' => 'Enregistrer',
    ],

    'actions' => [
        'edit' => 'Modifier',
        'deactivate' => 'Désactiver',
        'reactivate' => 'Réactiver',
        'cancel' => 'Annuler',
        'confirm_deactivate' => ':name ne sera plus proposé pour un nouveau serveur. Les serveurs qui l’ont déjà le gardent. Désactiver cet hébergeur ?',
    ],

    'flash' => [
        'created' => 'L’hébergeur :name est enregistré.',
        'updated' => 'L’hébergeur :name est enregistré.',
        'deactivated' => 'L’hébergeur :name est désactivé.',
        'reactivated' => 'L’hébergeur :name est réactivé.',
    ],
];
