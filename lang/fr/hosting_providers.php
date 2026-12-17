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

    'form' => [
        'identity' => 'Identification',
    ],

    'create' => [
        'title' => 'Ajouter un hébergeur',
        'submit' => 'Enregistrer',
    ],

    'edit' => [
        'title' => 'Modifier :name',
        'submit' => 'Enregistrer',
        'servers_tab' => 'Serveurs (:count)',
    ],

    'flash' => [
        'created' => 'L’hébergeur :name est enregistré.',
        'updated' => 'L’hébergeur :name est enregistré.',
    ],
];
