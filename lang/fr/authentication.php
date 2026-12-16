<?php

// Sign-in, forgotten password and invitation pages (Fortify, InvitationController).
return [
    'fields' => [
        'email' => 'Adresse e-mail',
        'password' => 'Mot de passe',
        'password_confirmation' => 'Confirmez le mot de passe',
        'remember' => 'Rester connecté',
    ],

    'password_help' => 'Au moins 12 caractères, avec des lettres et des chiffres.',

    'login' => [
        'title' => 'Connexion',
        'intro' => 'Connectez-vous pour accéder au suite-manager.',
        'submit' => 'Se connecter',
        'forgot_password' => 'Mot de passe oublié ?',
        'no_account' => 'Pas de compte ? Demandez-le à un administrateur.',
        'deactivated' => 'Ce compte est désactivé. Adressez-vous à un administrateur.',
    ],

    'logout' => 'Se déconnecter',

    'forgot_password' => [
        'title' => 'Mot de passe oublié',
        'intro' => 'Indiquez votre adresse e-mail : nous vous envoyons un lien pour choisir un nouveau mot de passe.',
        'submit' => 'Envoyer le lien',
        'back' => 'Retour à la connexion',
    ],

    'reset_password' => [
        'title' => 'Nouveau mot de passe',
        'submit' => 'Enregistrer le mot de passe',
    ],

    // The e-mail sent from « Mot de passe oublié ? » (ResetPasswordLink).
    'reset_mail' => [
        'subject' => 'Nouveau mot de passe pour le :app',
        'greeting' => 'Bonjour :name,',
        'intro' => 'Vous avez demandé à changer le mot de passe de votre compte sur le :app.',
        'action' => 'Choisir un nouveau mot de passe',
        'expiry' => 'Ce lien est valable :minutes minute.|Ce lien est valable :minutes minutes.',
        'ignore' => 'Si vous n’avez rien demandé, ignorez cet e-mail : votre mot de passe ne change pas.',
        'salutation' => 'L’équipe du :app',
    ],

    'invitation' => [
        'title' => 'Bienvenue',
        'intro' => 'Bonjour :name, choisissez le mot de passe de votre compte (:email).',
        'submit' => 'Enregistrer et me connecter',
        'accepted' => 'Votre mot de passe est enregistré. Bienvenue !',
        'invalid_title' => 'Lien non valable',
        'invalid_text' => 'Ce lien d’invitation a expiré ou a déjà servi. Si vous n’avez pas encore de mot de passe, demandez une nouvelle invitation à un administrateur.',
        'invalid_back' => 'Aller à la connexion',
    ],
];
