<?php

// Texts shared by every screen: application name, menu, lists (DataTables).
return [
    'app_name' => 'Suite Manager',

    'menu' => [
        'home' => 'Accueil',
        'demos' => 'Démos',
        'clients' => 'Clients',
        'administration' => 'Administration',
        'servers' => 'Serveurs',
        'hosting_providers' => 'Hébergeurs',
        'users' => 'Utilisateurs',
        'repositories' => 'Dépôts GitHub',
        'auto_merge' => 'Fusions automatiques',
        'version' => 'Version :version',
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
