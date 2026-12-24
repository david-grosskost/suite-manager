<?php

// The platform's servers (administrators).
return [
    'fields' => [
        'name' => 'Nom',
        'host' => 'Adresse',
        'provider' => 'Hébergeur',
        'ssh_host_key' => 'Clé SSH du serveur',
        'comment' => 'Commentaire',
        'hosts' => 'Accueille',
        'hosts_demos' => 'Démos',
        'hosts_staging' => 'Préproduction',
        'hosts_production' => 'Production',
        'standby_server' => 'Serveur de secours',
    ],

    'index' => [
        'title' => 'Serveurs',
        'create' => 'Ajouter un serveur',
        'actions' => 'Actions',
        'hosts_nothing' => 'Rien',
    ],

    'form' => [
        'general' => 'Informations générales',
        'identity' => 'Identification',
        'status' => 'Statut',
        'hosts' => 'Usages',
        'standby_none' => 'Aucun',
        'standby_link' => 'Le régler dans Hébergement › Configuration',
        'standby_later' => 'Une fois le serveur enregistré, le choisir dans Hébergement › Configuration',
        'host_placeholder' => 'vps-….david-grosskost.fr ou adresse IP',
        'ssh_host_key_help_before' => 'Pour l’obtenir, lancez la commande',
        'ssh_host_key_command' => 'ssh-keyscan -t ed25519 :host',
        'ssh_host_key_command_host' => 'adresse-du-serveur',
        'ssh_host_key_help_after' => 'dans un terminal, puis collez ici la ligne affichée.',
    ],

    'create' => [
        'title' => 'Ajouter un serveur',
        'submit' => 'Enregistrer',
    ],

    'edit' => [
        'title' => 'Modifier :name',
        'submit' => 'Enregistrer',
    ],

    'actions' => [
        'delete' => 'Supprimer',
    ],

    // What is installed on a server: the « Installations » tab, and why it
    // cannot be deleted.
    'installations' => [
        'title' => 'Installations',
        'tab' => 'Installations (:count)',
        'demos' => 'Démos',
        'stagings' => 'Préproductions',
        'productions' => 'Productions',
        'none' => 'Aucune',
        'name' => 'Nom',
        'url' => 'Adresse',
        'state' => 'État ou version',
        'open' => 'Voir la fiche',
        'counts' => [
            'demos' => '{1} 1 démo|[2,*] :count démos',
            'stagings' => '{1} 1 préproduction|[2,*] :count préproductions',
            'productions' => '{1} 1 production|[2,*] :count productions',
        ],
        'and' => 'et',
        'installed' => '{1} :list installée|[2,*] :list installées',
        'unreadable' => 'Les clients n’ont pas pu être lus dans GitHub (:reason) : une production pourrait être installée sur ce serveur.',
        'never_read' => 'jamais lus : ouvrez la page Clients, elle lance leur lecture',
        'never_deployed' => 'Jamais déployée',
        'in_creation' => 'En création : :step',
        'created' => 'Créée',
    ],

    // Whether the server answers on its SSH port (servers:check-reachability,
    // every 5 minutes in production).
    'reachability' => [
        'label' => 'Réponse',
        'reachable' => 'Répond',
        'unreachable' => 'Ne répond pas',
        'unknown' => 'Pas encore vérifié',
        'checked_at' => 'Vérifié le :date',
        'since' => 'depuis le :date',
        'check' => 'Vérifier maintenant',
        'checking' => 'Vérification en cours',
        'checking_text' => 'Le Suite Manager frappe au port SSH du serveur : 5 secondes au plus.',
        'check_failed' => 'La vérification n’a pas pu se faire. Réessayez.',
        'help' => 'Le Suite Manager ouvre une connexion vers le port SSH (22) du serveur, sans s’y connecter, toutes les 5 minutes en production. Un serveur qui ne répond pas n’est plus proposé pour une nouvelle démo.',
        'server' => 'Serveur',
        'answer' => 'Réponse',
        'answers' => [
            'open' => 'Répond',
            'refused' => 'Connexion refusée',
            'timed_out' => 'Pas de réponse en 5 secondes',
            'unreachable' => 'Injoignable (nom inconnu ou réseau coupé)',
        ],
        'summary' => ':count serveur(s) vérifié(s), :silent sans réponse.',
    ],

    'confirm' => [
        'title' => 'Supprimer le serveur :name ?',
        'text' => 'Il disparaît du Suite Manager, si aucun projet n’est installé dessus et s’il n’est le secours d’aucun autre serveur ; la machine elle-même n’est pas touchée.',
        'deleting' => 'Suppression en cours',
        'deleting_text' => 'Le Suite Manager vérifie qu’aucun projet n’est installé sur le serveur.',
    ],

    'flash' => [
        'created' => 'Le serveur :name est enregistré.',
        'updated' => 'Les informations de :name sont enregistrées.',
        'deleted' => 'Le serveur :name est supprimé.',
        'not_deleted' => 'Suppression impossible : des projets sont installés sur le serveur :name (:reason).',
        'not_deleted_unknown' => 'Suppression impossible de :name : :reason',
        'not_deleted_standby' => 'Suppression impossible : :name est le serveur de secours de :servers. Choisissez d’abord un autre secours dans Hébergement › Configuration.',
        'delete_failed' => 'La suppression n’a pas pu se faire. Réessayez.',
        'reachable' => 'Le serveur :name répond.',
        'unreachable' => 'Le serveur :name ne répond pas : :answer.',
    ],

    'errors' => [
        'host_format' => 'L’adresse doit être un nom de domaine (vps-ovh.exemple.fr) ou une adresse IP.',
        'ssh_host_key_format' => 'La clé doit être une clé publique SSH : son type (ssh-ed25519…) suivi de la clé.',
    ],
];
