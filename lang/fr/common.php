<?php

// Texts shared by every screen: application name, menu, lists (DataTables).
return [
    'app_name' => 'Suite Manager',

    'menu' => [
        'home' => 'Accueil',
        'projects' => 'Projets',
        'clients' => 'Clients',
        'demos' => 'Démos',
        'extensions' => 'Extensions',
        'configuration' => 'Configuration',
        'hosting' => 'Hébergement',
        'servers' => 'Serveurs',
        'hosting_providers' => 'Hébergeurs',
        'monitoring' => 'Surveillance',
        'hosting_configuration' => 'Configuration',
        'administration' => 'Administration',
        'users' => 'Utilisateurs',
    ],

    // Right side of the footer.
    'version' => 'Version :version',

    // Projets › Configuration: its tabs, each opened by what it is for.
    'configuration' => [
        'title' => 'Configuration',
        'repositories' => 'Dépôts GitHub',
        'repositories_purpose' => 'Le Suite Manager pose chaque nuit dans les dépôts SuiteCRM les réglages dont ils ont besoin (GitHub App, clé publique). Cette page montre le résultat de la dernière synchronisation et permet de la relancer.',
        'auto_merge' => 'Fusions automatiques',
        'auto_merge_purpose' => 'Les correctifs proposés par Dependabot pour le devkit et les extensions sont fusionnés automatiquement quand leurs contrôles passent. Cette page en garde l’historique.',
        'sales_account' => 'Compte commercial des démos',
        'sales_account_purpose' => 'Ce compte est créé dans chaque nouvelle démo. Il est enregistré dans GitHub, dans le dépôt suitecrm-core (le mot de passe y est chiffré), d’où le workflow « Créer une démo » le lit.',
    ],

    'close' => 'Fermer',

    // Buttons of the list rows.
    'actions' => [
        'edit' => 'Modifier',
        'deactivate' => 'Désactiver',
        'delete' => 'Supprimer',
    ],

    'form' => [
        'cancel' => 'Annuler',
        'back' => 'Retour',
        'confirm' => 'Confirmer',
        'general_tab' => 'Informations générales',
        'technical_tab' => 'Informations techniques',
    ],

    // DataTables replaces _START_, _END_, _TOTAL_, _MAX_ and _MENU_ itself.
    'datatable' => [
        'search' => 'Rechercher :',
        'length_menu' => '_MENU_ lignes par page',
        'info' => 'Lignes _START_ à _END_ sur _TOTAL_',
        'info_empty' => 'Aucune ligne',
        'info_filtered' => '(filtrées parmi _MAX_)',
        'empty_table' => 'Aucune donnée.',
        'zero_records' => 'Aucune ligne ne correspond à cette recherche.',
        'error' => 'La liste n’a pas pu être chargée. Rechargez la page pour réessayer.',
        'loading' => 'Chargement…',
        'paginate' => [
            'first' => 'Première page',
            'last' => 'Dernière page',
            'next' => 'Page suivante',
            'previous' => 'Page précédente',
            'number' => 'Page',
        ],
        'aria' => [
            'orderable' => 'Trier selon cette colonne',
            'orderable_reverse' => 'Inverser le tri de cette colonne',
            'orderable_remove' => 'Retirer le tri de cette colonne',
        ],
    ],
];
