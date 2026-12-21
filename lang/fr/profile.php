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
        'notifications' => 'Notifications',
    ],

    'access_help' => 'Un administrateur peut changer votre adresse e-mail ou votre rôle.',

    'password' => [
        'current' => 'Mot de passe actuel',
        'new' => 'Nouveau mot de passe',
        'submit' => 'Changer le mot de passe',
    ],

    // Push notifications of the browser (PushNotificationsCard, PushSubscriptionController).
    'push' => [
        'intro' => 'Recevez une notification quand une démo que vous avez créée est prête ou en échec, même si l’onglet du Suite Manager est fermé.',
        'this_browser' => 'Sur ce navigateur :',
        'state' => [
            'enabled' => 'Activées',
            'disabled' => 'Désactivées',
            'denied' => 'Bloquées dans les réglages du navigateur',
            'unsupported' => 'Non prises en charge par ce navigateur',
            'not_configured' => 'Pas encore configurées sur le Suite Manager',
        ],
        'count' => '{0} Aucun navigateur abonné.|{1} 1 navigateur abonné.|[2,*] :count navigateurs abonnés.',
        'enable' => 'Activer sur ce navigateur',
        'disable' => 'Désactiver',
        'failed' => 'Les notifications n’ont pas pu être changées sur ce navigateur.',
        'flash' => [
            'enabled' => 'Notifications activées sur ce navigateur.',
            'disabled' => 'Notifications désactivées sur ce navigateur.',
        ],
    ],

    'flash' => [
        'updated' => 'Votre profil est enregistré.',
        'password_updated' => 'Votre mot de passe est changé.',
    ],
];
