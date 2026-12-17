<?php

// The demos created for prospects.
return [
    'fields' => [
        'client_name' => 'Nom du client',
        'logo' => 'Logo (facultatif)',
        'prospect_first_name' => 'Prénom',
        'prospect_last_name' => 'Nom',
        'prospect_email' => 'E-mail',
        'server' => 'Serveur',
        'extensions' => 'Extensions',
        'demo_data' => 'Charger les données de démonstration',
    ],

    'index' => [
        'title' => 'Démos',
        'client' => 'Client',
        'created_at' => 'Créée le',
        'status' => 'État',
        'actions' => 'Actions',
        'follow' => 'Voir la démo',
    ],

    'create' => [
        'client' => 'Client',
        'title' => 'Créer une démo',
        'intro' => 'Vous suivez chaque étape de la création, puis transmettez ses identifiants au prospect.',
        'submit' => 'Créer la démo',
        'address' => 'Adresse de la démo :',
        'address_empty' => 'L’adresse de la démo s’affiche ici.',
        'logo_help' => 'PNG, JPEG ou GIF, 2 Mo au plus. Sans logo, la démo garde celui de SuiteCRM.',
        'logo_local' => 'Le logo ne s’ajoute qu’en production : GitHub ne peut pas le télécharger depuis un poste de développement.',
        'logo_preview' => 'Aperçu du logo',
        'logo_remove' => 'Retirer le logo',
        'prospect_help' => 'Son compte est créé avec un mot de passe à usage unique, qu’il change à la première connexion.',
        'server_help' => 'Seuls les serveurs ouverts aux démos sont proposés.',
        'server_unreachable' => 'ne répond pas depuis :time',
        'no_server' => 'Aucun serveur n’accueille de démos pour l’instant. Un administrateur doit en ajouter un dans la page Serveurs.',
        'extensions_help' => 'Toujours installées : les correctifs de SuiteCRM, la traduction et les réglages français.',
        'demo_data_help' => 'Des comptes, contacts et affaires d’exemple, en français. Sans eux, la démo est vide.',
    ],

    'database' => [
        'no_key' => 'La base ne peut pas être ouverte : la paire de clés n’existe pas encore (php artisan signon:generate-key).',
    ],

    'promoted' => 'Passée en prod',

    'show' => [
        'promoted' => 'Passée en prod le :date : c’est désormais la prod d’un client. La démo est gardée ; la supprimer quand le client est content.',
        'installation' => 'Installation',
        'demo' => 'Démo',
        'credentials_pending' => 'Ces accès fonctionneront dès que la démo sera prête.',
        'configuration' => 'Configuration',
        'address' => 'Adresse',
        'login' => 'Identifiant',
        'password' => 'Mot de passe à usage unique',
        'password_once' => 'Copiez-le maintenant : il n’est affiché qu’une fois et n’est gardé nulle part. Le prospect le change à sa première connexion.',
        'password_gone' => 'Déjà affiché, gardé nulle part',
        'copy' => 'Copier',
        'copied' => 'Copié',
        'open' => 'Ouvrir la démo',
        'retry' => 'Relancer la création',
        'renew_password' => 'Régénérer un mot de passe',
        'renew_password_question' => 'Donner un nouveau mot de passe au prospect de :name ?',
        'renew_password_consequence' => 'Son mot de passe actuel ne fonctionnera plus. Le nouveau, à usage unique, s’affiche ici une seule fois : vous le lui transmettez, il le change à sa première connexion.',
        'configuring' => 'Le nouveau mot de passe est en cours de pose sur la démo : il fonctionnera dans une ou deux minutes.',
        'missing' => 'Cette démo ne répond plus à son adresse depuis plusieurs heures : elle a sans doute été supprimée ailleurs que dans le Suite Manager. Si elle revient, elle repasse « Prête » toute seule. Sinon, retirez-la de la liste.',
        'forget' => 'Retirer de la liste',
        'forget_question' => 'Retirer la démo de :name de la liste ?',
        'forget_consequence' => 'Rien n’est supprimé sur le serveur : la démo n’y est déjà plus. Son nom redevient libre.',
        'run' => 'Voir le détail sur GitHub',
        'mailbox' => 'Boîte des e-mails',
        'mailbox_intro' => 'Tous les e-mails envoyés par SuiteCRM arrivent ici, et nulle part ailleurs. Le navigateur demande l’identifiant et le mot de passe.',
        'mailbox_address' => 'Adresse',
        'mailbox_login' => 'Identifiant',
        'mailbox_password' => 'Mot de passe',
        'mailbox_password_on_server' => 'Mot de passe défini sur le serveur',
        'mailbox_show' => 'Afficher',
        'mailbox_hide' => 'Masquer',
        'mailbox_copy' => 'Copier',
        'mailbox_copied' => 'Copié',
        'mailbox_error' => 'Impossible de lire le mot de passe. Réessayez.',
        'mailbox_open' => 'Ouvrir la boîte des e-mails',
        'open_database' => 'Ouvrir la base',
        'open_database_help' => 'phpMyAdmin de la démo, déjà connecté, dans un nouvel onglet.',
        'contact' => 'Contact',
        'extensions' => 'Extensions installées',
        'no_extension' => 'Aucune en plus',
        'background' => 'La page se met à jour toute seule. Vous pouvez la quitter : la démo continue de se créer, et vous la retrouvez dans la liste des démos.',
    ],

    'status' => [
        'creating' => 'En création',
        'ready' => 'Prête',
        'failed' => 'Échec',
        'deleting' => 'Suppression…',
        'configuring' => 'Nouveau mot de passe…',
        'missing' => 'Introuvable',
    ],

    'failure' => [
        'launch' => 'La demande n’a pas pu être envoyée. Relancez la création ; si l’erreur revient, prévenez un administrateur.',
        'workflow' => 'La création s’est arrêtée en route. Vous pouvez la relancer : elle reprend la même démo, avec un nouveau mot de passe pour le prospect.',
        'lost' => 'La création n’a pas pu être suivie jusqu’au bout. Relancez-la ; si l’erreur revient, prévenez un administrateur.',
        'configuration' => 'Le nouveau mot de passe du prospect n’a peut-être pas été posé : ni l’ancien ni le nouveau ne sont sûrs de fonctionner. Redemandez un nouveau mot de passe ; si l’erreur revient, prévenez un administrateur.',
        'deletion' => 'La suppression n’a pas abouti : la démo existe peut-être encore. Relancez la suppression ; si l’erreur revient, prévenez un administrateur.',
    ],

    'delete' => [
        'action' => 'Supprimer',
        'retry' => 'Relancer la suppression',
        'question' => 'Supprimer la démo de :name ?',
        'consequence' => 'C’est définitif : :host et toutes ses données disparaîtront.',
        'in_progress' => 'Cette démo est en cours de suppression. Elle disparaîtra de la liste dès que ce sera terminé.',
    ],

    'flash' => [
        'deleting' => 'La démo de :name est en cours de suppression.',
        'deletion_refused' => 'La suppression de la démo de :name n’a pas pu être lancée : rien n’a changé. Réessayez dans un instant.',
        'configuration_refused' => 'Le nouveau mot de passe n’a pas pu être demandé : rien n’a changé, l’ancien fonctionne toujours. Réessayez dans un instant.',
        'forgotten' => 'La démo de :name a été retirée de la liste.',
        'server_unreachable' => 'Le serveur :server ne répond pas : la création n’a pas été relancée. Réessayez quand il sera revenu ; s’il ne revient pas, prévenez un administrateur.',
    ],

    // The hourly check of the ready demos (demos:check-presence).
    'presence' => [
        'demo' => 'Démo',
        'answer' => 'Réponse',
        'misses' => 'Échecs de suite',
        'status' => 'État',
        'answered' => 'Oui',
        'miss' => [
            'connection' => 'Aucune (nom inconnu ou connexion impossible)',
            'not_found' => 'Aucune (le reverse-proxy ne la connaît pas)',
        ],
        'summary' => ':count démo(s) vérifiée(s), :changed changement(s) d’état.',
        'dry_run_summary' => 'Essai : :count démo(s) vérifiée(s), :changed changement(s) d’état, rien d’enregistré.',
    ],

    'stages' => [
        'request' => 'Demande envoyée',
        'deploy' => 'Installation de SuiteCRM',
        'configure' => 'Configuration : extensions, logo, comptes',
        'seed' => 'Données de démonstration',
        'ready' => 'Démo prête',
    ],

    'stage_status' => [
        'pending' => 'À venir',
        'running' => 'En cours…',
        'done' => 'Terminé',
        'failed' => 'Échec',
    ],

    'duration' => [
        'seconds' => ':seconds s',
        'minutes' => ':minutes min :seconds s',
    ],

    'extensions' => [
        'custom-theme' => [
            'label' => 'Thème du client',
            'description' => 'Menu vertical, couleurs et logo du client',
        ],
        'french-company-fields' => [
            'label' => 'Entreprise française',
            'description' => 'SIRET, code NAF, forme juridique',
        ],
        'french-company-validation' => [
            'label' => 'Contrôle SIRET et NAF',
            'description' => 'Refuse un numéro invalide (ajoute « Entreprise française »)',
        ],
        'opportunity-reminders' => [
            'label' => 'Relance des affaires',
            'description' => 'Rappel des affaires sans nouvelles',
        ],
        'french-currency-format' => [
            'label' => 'Montants à la française',
            'description' => '1 234,56 €',
        ],
        'pwa' => [
            'label' => 'Application mobile',
            'description' => 'SuiteCRM installable sur téléphone',
        ],
        'login-background' => [
            'label' => 'Fond de connexion',
            'description' => 'Une image sur l’écran de connexion',
        ],
    ],

    'errors' => [
        'client_name_empty' => 'Le nom du client doit contenir des lettres ou des chiffres.',
        'client_name_long' => 'Ce nom donne une adresse trop longue : :max caractères au plus.',
        'client_name_reserved' => 'Ce nom est réservé à la démo permanente de la plateforme.',
        'client_name_taken' => 'La démo :name existe déjà. Choisissez un autre nom.',
        'logo_format' => 'Le logo doit être une image PNG, JPEG ou GIF.',
        'logo_size' => 'Le logo ne doit pas dépasser 2 Mo.',
        'logo_not_published' => 'Le logo n’a pas pu être envoyé. Réessayez, ou créez la démo sans logo.',
        'server_unavailable' => 'Ce serveur n’accueille pas de démos.',
        'server_unreachable' => 'Ce serveur ne répond pas : choisissez-en un autre, ou réessayez quand il sera revenu.',
    ],
];
