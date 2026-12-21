<?php

// Projets › Configuration › « Compte commercial des démos »: the account created
// in every new demo, set in GitHub (configuration.sales-account).
return [
    'title' => 'Compte commercial des démos',
    'card' => 'Compte commercial',
    'submit' => 'Enregistrer dans GitHub',
    'load_error' => 'Impossible de lire le compte dans GitHub : :reason',
    'password_set' => 'Mot de passe défini',
    'password_none' => 'Aucun mot de passe défini',
    'password_help' => 'Jamais gardé par le Suite Manager ni réaffiché : seule son empreinte va dans GitHub. Laissez vide pour garder celui qui est défini.',
    'next_demos' => 'Un changement vaut pour les démos créées ensuite, pas pour celles qui existent déjà.',

    'fields' => [
        'first_name' => 'Prénom',
        'last_name' => 'Nom',
        'email' => 'E-mail',
        'password' => 'Mot de passe',
    ],

    // The settings in GitHub, named as the page names them.
    'settings' => [
        'sales_first_name' => 'prénom',
        'sales_last_name' => 'nom',
        'sales_email' => 'e-mail',
        'sales_password_hash' => 'mot de passe',
        'none' => 'aucun',
    ],

    'errors' => [
        'password_required' => 'Aucun mot de passe n’est encore défini : choisissez-en un.',
    ],

    'flash' => [
        'saved' => 'Compte commercial enregistré dans GitHub : il vaut pour les prochaines démos.',
        'failed' => 'GitHub a refusé l’enregistrement (:reason). Enregistrés : :saved. Non enregistrés : :not_saved. Enregistrez de nouveau.',
    ],
];
