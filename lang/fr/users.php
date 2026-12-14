<?php

// User management (administrators) and the invitation e-mail.
return [
    'roles' => [
        'administrator' => 'Administrateur',
        'developer' => 'Développeur',
        'consultant' => 'Consultant',
        'salesperson' => 'Commercial',
    ],

    'fields' => [
        'name' => 'Nom',
        'first_name' => 'Prénom',
        'last_name' => 'Nom',
        'email' => 'Adresse e-mail',
        'role' => 'Rôle',
        'status' => 'État',
        'last_login_at' => 'Dernière connexion',
    ],

    'status' => [
        'active' => 'Actif',
        'invited' => 'Invitation envoyée',
        'deactivated' => 'Désactivé',
    ],

    'index' => [
        'title' => 'Utilisateurs',
        'create' => 'Inviter un utilisateur',
        'never' => 'Jamais',
        'actions' => 'Actions',
        'you' => 'vous',
    ],

    'filter' => [
        'label' => 'Afficher les comptes',
        'active' => 'Actifs',
        'deactivated' => 'Désactivés',
    ],

    'form' => [
        'identity' => 'Identité',
        'access' => 'Accès',
        'role_help' => 'Le rôle décide de ce que la personne peut voir et faire.',
    ],

    'create' => [
        'title' => 'Inviter un utilisateur',
        'intro' => 'La personne reçoit un e-mail avec un lien pour choisir son mot de passe.',
        'submit' => 'Envoyer l’invitation',
    ],

    'edit' => [
        'title' => 'Modifier :name',
        'submit' => 'Enregistrer',
        'own_role' => 'Vous ne pouvez pas changer votre propre rôle.',
    ],

    'actions' => [
        'edit' => 'Modifier',
        'deactivate' => 'Désactiver',
        'reactivate' => 'Réactiver',
        'resend_invitation' => 'Renvoyer l’invitation',
    ],

    'confirm' => [
        'title' => 'Désactiver :name ?',
        'text' => 'Ce compte ne pourra plus se connecter. Ses démos et son historique sont conservés.',
    ],

    'flash' => [
        'invited' => 'Invitation envoyée à :email.',
        'updated' => 'Les informations de :name sont enregistrées.',
        'deactivated' => 'Le compte de :name est désactivé.',
        'reactivated' => 'Le compte de :name est réactivé.',
        'invitation_resent' => 'Nouvelle invitation envoyée à :email.',
    ],

    'errors' => [
        'own_role' => 'Vous ne pouvez pas changer votre propre rôle.',
    ],

    'invitation_mail' => [
        'subject' => 'Votre compte sur le :app',
        'greeting' => 'Bonjour :name,',
        'intro' => 'Un administrateur vous a créé un compte sur le :app. Choisissez votre mot de passe pour vous connecter.',
        'action' => 'Choisir mon mot de passe',
        'expiry' => 'Ce lien est valable :days jour.|Ce lien est valable :days jours.',
        'salutation' => 'L’équipe du :app',
    ],

    'command' => [
        'invited' => 'Administrateur invité : :email. Lien d’invitation :',
    ],
];
