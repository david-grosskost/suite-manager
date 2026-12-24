<?php

// User management (administrators) and the invitation e-mail.
return [
    'roles' => [
        'administrator' => 'Administrateur',
        'salesperson' => 'Commercial',
        'consultant' => 'Consultant',
        'support' => 'Support',
    ],

    // Under the choice of the role (RoleName::permissions()).
    'role_descriptions' => [
        'administrator' => 'Peut tout faire, y compris gérer les utilisateurs et la configuration, et retirer un client.',
        'salesperson' => 'Crée et gère les démos, et les passe en prod. Consulte les clients sans agir dessus, et ne voit ni la surveillance ni les sauvegardes.',
        'consultant' => 'Consulte les démos, les clients, la surveillance et les sauvegardes, sans rien modifier.',
        'support' => 'Gère les démos et les clients, et consulte la surveillance et les sauvegardes. Ne touche pas à la configuration et ne peut pas retirer un client.',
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
