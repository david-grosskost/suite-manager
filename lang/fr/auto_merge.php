<?php

// The automatic merge of Dependabot's fixes (administrators).
return [
    'fields' => [
        'date' => 'Date',
        'repository' => 'Dépôt',
        'pull_request' => 'Pull request',
        'title' => 'Titre',
        'outcome' => 'Décision',
        'detail' => 'Détail',
    ],

    'index' => [
        'title' => 'Fusions automatiques',
        'intro' => 'Toutes les 15 minutes, le Suite Manager fusionne au nom de la GitHub App les pull requests de Dependabot qui n’apportent qu’un correctif du devkit ou d’une extension (seul le dernier chiffre de la version monte), une fois tous leurs contrôles passés. Les autres restent à relire.',
        'check' => 'Vérifier maintenant',
        'running' => 'Vérification en cours…',
        'decisions' => 'Les 50 dernières décisions',
        'none' => 'Aucune décision pour l’instant.',
        'open' => 'Ouvrir la pull request :number sur GitHub',
    ],

    'outcomes' => [
        'merged' => 'Fusionnée',
        'would_merge' => 'À fusionner',
        'other_files' => 'Laissée : autres fichiers',
        'other_package' => 'Laissée : autre paquet',
        'not_a_patch' => 'Laissée : pas un correctif',
        'versions_unclear' => 'Laissée : versions illisibles',
        'not_clean' => 'Laissée : pas prête à fusionner',
        'checks_pending' => 'Laissée : contrôles en cours',
        'checks_failed' => 'Laissée : contrôles en échec',
        'merge_refused' => 'Laissée : fusion refusée par GitHub',
        'error' => 'Laissée : erreur',
    ],

    'repository_error' => 'Lecture des pull requests du dépôt',
    'no_checks' => 'aucun contrôle terminé',

    'flash' => [
        'queued' => 'Vérification lancée : les décisions s’affichent ici dans un instant.',
        'already_running' => 'Une vérification est déjà en cours.',
    ],

    'command' => [
        'summary' => ':count pull request(s) de Dependabot examinées, :merged fusionnée(s).',
        'dry_run_summary' => 'Simulation : :count pull request(s) de Dependabot examinées, :merged à fusionner. Rien n’a été fusionné ni enregistré.',
    ],
];
