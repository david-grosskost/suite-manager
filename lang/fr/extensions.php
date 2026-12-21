<?php

// Projets › Extensions: the SuiteCRM extensions, read in their GitHub repositories.
return [
    'index' => [
        'title' => 'Extensions',
        'purpose' => 'La liste est lue chaque nuit dans les dépôts GitHub suitecrm-ext-*. « Par défaut » et « active » se règlent ici.',
        'sync' => 'Synchroniser maintenant',
        'last_sync' => 'Dernière synchronisation : :date.',
        'never_synced' => 'Pas encore synchronisée : la liste est celle d’avant la synchronisation.',
        'running' => 'Synchronisation en cours… Rechargez la page dans une minute.',
        'failed' => 'La dernière synchronisation (:date) a échoué : :error',
        'repository' => 'Voir le dépôt',
        'core' => 'Par défaut dans le core',
        'core_help' => 'Toujours installée avec le core : jamais proposée dans les formulaires.',
        'missing' => 'Disparue de GitHub',
        'no_release' => 'Aucune',
        'save_failed' => 'Le réglage de « :name » n’a pas pu être enregistré. Réessayez.',
    ],

    'fields' => [
        'name' => 'Nom',
        'description' => 'Description',
        'latest_version' => 'Dernière version',
        'requires' => 'Dépendances',
        'is_default' => 'Par défaut',
        'active' => 'Active',
        'links' => 'Dépôt',
    ],

    'flash' => [
        'updated' => 'Préférence pour l’extension « :name » enregistrée.',
        'queued' => 'Synchronisation lancée : la liste se met à jour dans une minute.',
        'already_running' => 'Une synchronisation est déjà en cours.',
    ],

    // ExtensionPicker: wherever extensions are chosen.
    'picker' => [
        'installed' => 'Déjà installée',
        'required_by' => 'Ajoutée pour :names',
        'none' => 'Aucune extension proposée : voyez la page Extensions.',
    ],

    // OfferedExtension: wherever extensions are chosen.
    'validation' => [
        'unknown' => 'Extension inconnue : « :name ».',
        'inactive' => 'L’extension « :name » n’est plus proposée.',
        'core' => 'L’extension « :name » est déjà fournie par le core.',
        'installed' => 'L’extension « :name » est déjà installée.',
    ],

    'errors' => [
        'no_repository' => 'Aucun dépôt suitecrm-ext-* trouvé dans l’installation de la GitHub App : rien n’a été changé.',
    ],

    'command' => [
        'summary' => ':added ajoutée(s), :updated mise(s) à jour, :missing disparue(s).',
        'added' => 'Ajoutées',
        'updated' => 'Mises à jour',
        'missing' => 'Disparues (désactivées)',
    ],
];
