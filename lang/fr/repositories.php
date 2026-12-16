<?php

// The GitHub settings of the SuiteCRM repositories (administrators).
return [
    'fields' => [
        'repository' => 'Dépôt',
        'variable' => 'Client ID de l’App',
        'secret' => 'Clé de l’App',
        'signon_key' => 'Clé publique phpMyAdmin',
        'result' => 'Résultat',
    ],

    'index' => [
        'title' => 'Dépôts GitHub',
        'intro' => 'Chaque dépôt SuiteCRM, et celui du suite-manager, reçoit la variable :variable (Client ID de l’App) et le secret :secret (clé de l’App) : la publication de ses versions passe alors par la GitHub App. Il reçoit aussi la variable :signon_variable, la clé publique qui permet d’ouvrir le phpMyAdmin d’une démo depuis le suite-manager. La synchronisation a aussi lieu chaque nuit.',
        'sync' => 'Synchroniser',
        'repositories' => 'Dépôts',
        'none' => 'Aucun dépôt suitecrm-* ni suite-manager n’est accessible à la GitHub App.',
        'load_error' => 'Impossible de lire les dépôts : :reason',
        'open' => 'Ouvrir :name sur GitHub',
    ],

    'state' => [
        'variable_up_to_date' => 'À jour',
        'variable_outdated' => 'Différente',
        'missing' => 'Absente',
        'secret_missing' => 'Absent',
        'secret_written' => 'Posé le :date',
        'signon_key_missing' => 'Pas encore de paire',
    ],

    'last_sync' => [
        'title' => 'Dernière synchronisation',
        'never' => 'Aucune synchronisation depuis le démarrage du suite-manager.',
        'running' => 'Synchronisation en cours depuis :date…',
        'done' => 'Terminée le :date : :count dépôt(s), :failures en erreur.',
        'failed' => 'Échec le :date : :reason',
    ],

    // What was done to a setting.
    'changes' => [
        'created' => 'Créée',
        'updated' => 'Mise à jour',
        'unchanged' => 'Déjà à jour',
        'written' => 'Réécrit',
    ],

    // What a dry run would do.
    'planned' => [
        'created' => 'À créer',
        'updated' => 'À mettre à jour',
        'unchanged' => 'Déjà à jour',
        'written' => 'À réécrire',
    ],

    'results' => [
        'done' => 'Posé',
        'planned' => 'Simulation',
    ],

    'errors' => [
        'github' => 'GitHub a répondu :status : :message',
        'other' => ':message',
        'unknown' => 'Erreur inconnue.',
    ],

    'flash' => [
        'queued' => 'Synchronisation lancée : le résultat s’affiche ici dans un instant.',
        'already_running' => 'Une synchronisation est déjà en cours.',
    ],

    'command' => [
        'summary' => ':count dépôt(s) traités, :failures en erreur.',
        'dry_run_summary' => 'Simulation : :count dépôt(s), :failures en erreur. Rien n’a été écrit.',
        'signon_key_missing' => 'La clé publique phpMyAdmin n’est pas publiée : la paire n’existe pas encore (php artisan signon:generate-key).',
    ],
];
