<?php

namespace App\Enums;

/**
 * One permission per capability, given to roles by RoleName::permissions().
 */
enum PermissionName: string
{
    case ViewOwnDemos = 'demos.view-own';
    case ViewAllDemos = 'demos.view-all';
    case CreateDemos = 'demos.create';
    case DeleteDemos = 'demos.delete';
    /** Open a demo's phpMyAdmin, signed in (developers: administrators and support). */
    case OpenDemoDatabase = 'demos.open-database';
    /** « Ajouter des extensions » to a ready demo. */
    case AddDemoExtensions = 'demos.extensions';
    /** « Mettre à jour » a ready demo to the latest version of the core. */
    case UpdateDemos = 'demos.update';
    /** The mailbox of a ready demo (Mailpit), with its password. */
    case ViewDemoMailbox = 'demos.mailbox';
    case ManageServers = 'servers.manage';
    /** Hébergement › Surveillance: the state of the servers and the sites, and the alerts. */
    case ViewMonitoring = 'monitoring.view';
    /** Be told, by a push notification, of a critical alert or a new vulnerability (with the right to open its page). */
    case ReceiveAlerts = 'alerts.receive';
    case ManageUsers = 'users.manage';
    case ManageRepositories = 'repositories.manage';
    /** Projets › Configuration › « Compte commercial des démos »: the account created in every new demo. */
    case ManageSalesAccount = 'configuration.sales-account';
    /** The Extensions page: their name, « par défaut » and « active », and their synchronisation. */
    case ManageExtensions = 'extensions.manage';
    /** The « Clients » list: the clients' productions, read from GitHub. */
    case ViewClients = 'clients.view';
    /** Turn a demo into a client's production (its repository, then « Passer en prod »). */
    case CreateClients = 'clients.create';
    /** Deploy a version of a client's production. */
    case DeployClients = 'clients.deploy';
    /** Copy a client's production to its staging. */
    case RefreshClientStaging = 'clients.staging-refresh';
    /** Install extensions on a client's production. */
    case InstallClientExtensions = 'clients.extensions';
    /** Set a client's mail server (its SMTP settings in GitHub). */
    case ManageClientMail = 'clients.mail';
    /** Choose how often a client's production is copied to its standby server (its STANDBY_SETTING in GitHub). */
    case ManageClientStandby = 'clients.standby';
    /** Move a client's production or staging to other servers (« Modifier l'emplacement sur les serveurs »). */
    case MoveClients = 'clients.move';
    /** « Scanner maintenant »: look for known vulnerabilities in the image a client's production runs. */
    case ScanClients = 'clients.scan';
    /** « Installer en local »: the command copying a client's production, or a demo, to one's computer. */
    case LocalInstall = 'local-install';
    /** « Retirer le client »: its instances, backups, key, image and repository removed (administrators only). */
    case RetireClients = 'clients.retire';
    /** « Abandonner » a move or a retirement stopped on a step (administrators only). */
    case AbandonClientOperations = 'clients.abandon';
}
