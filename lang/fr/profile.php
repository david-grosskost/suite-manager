<?php

// "Mon profil" page: what everyone can change on their own account (ProfileController).
return [
    'title' => 'Mon profil',
    'menu' => 'Mon profil',
    'submit' => 'Enregistrer',

    'cards' => [
        'identity' => 'Identité',
        'access' => 'Accès',
        'password' => 'Mot de passe',
    ],

    'access_help' => 'Un administrateur peut changer votre adresse e-mail ou votre rôle.',

    'password' => [
        'current' => 'Mot de passe actuel',
        'new' => 'Nouveau mot de passe',
        'submit' => 'Changer le mot de passe',
    ],

    'flash' => [
        'updated' => 'Votre profil est enregistré.',
        'password_updated' => 'Votre mot de passe est changé.',
    ],
];
