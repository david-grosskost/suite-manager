# GitHub

Ce que le Suite Manager fait dans GitHub sans qu'on le lui demande : poser des réglages dans les
dépôts et fusionner les correctifs. Il agit au nom de la GitHub App `suite-manager-david-grosskost`,
installée sur tous les dépôts du compte.

## Ce que l'App peut faire

| Permission | Pour |
|---|---|
| Actions, Workflows : écriture | lancer et suivre les workflows |
| Administration, Contents : écriture | créer, régler, supprimer ou archiver le dépôt d'un client |
| Environments, Secrets, Variables : écriture | poser les réglages d'un client |
| Pull requests : écriture | fusionner les correctifs |
| Deployments : écriture | lire les versions en place |
| Checks, Metadata : lecture | vérifier les contrôles avant de fusionner |

Le jeton de l'App dure une heure. Le Suite Manager le renouvelle seul et le garde chiffré en cache.
L'installation de sa clé : [Mise en production](production.md#la-github-app).

## Les réglages posés dans les dépôts

Chaque nuit à 5 h 17, dans tous les dépôts `suitecrm-*` non archivés et dans `suite-manager` :

| Réglage | Type | Sert à |
|---|---|---|
| `SUITE_MANAGER_APP_CLIENT_ID` | variable | ouvrir les pull requests de version au nom de l'App |
| `SUITE_MANAGER_APP_PRIVATE_KEY` | secret | pareil |
| `SUITE_MANAGER_PUBLIC_KEY` | variable | [ouvrir la base d'une démo](demos.md#ouvrir-la-base-phpmyadmin) |

Une pull request ouverte au nom de l'App lance sa CI toute seule ; avec le jeton ordinaire de GitHub
Actions, non.

**Projets › Configuration › Dépôts GitHub** montre l'état de chaque dépôt et la dernière
synchronisation. « Synchroniser » la lance tout de suite. Un dépôt en erreur n'empêche pas les autres.
Le secret est réécrit à chaque passage : GitHub ne permet pas de le relire. Sur le VPS :

```bash
cd /srv/suite-manager
make app@artisan ARGS='github:sync-repository-settings --dry-run'   # montre ce qui serait fait, n'écrit rien
make app@artisan ARGS='github:sync-repository-settings'             # pose les réglages
```

## La fusion automatique des correctifs

Toutes les 15 minutes, le Suite Manager fusionne les pull requests de Dependabot des dépôts
`suitecrm-*` qui remplissent **toutes** ces conditions :

- elles ne changent que des fichiers de dépendances : `composer.json`, `composer.lock`,
  `.github/workflows/`, et `.docker/Dockerfile` pour `suitecrm-core` ;
- elles ne montent que le devkit ou des extensions `suitecrm-ext-*` ;
- seul le dernier chiffre de la version monte : 0.3.3 → 0.3.4 oui, 0.3.4 → 0.4.0 non ;
- GitHub les dit prêtes, et tous les contrôles sont terminés et réussis.

Au moindre doute, la pull request est laissée à une personne. Tout le reste attend une relecture. La
règle de `main` s'applique sans dérogation, et une fusion **ne déploie aucun client**.

**Projets › Configuration › Fusions automatiques** montre les 50 dernières décisions et leur raison.
« Vérifier maintenant » lance un passage. Sur le VPS :

```bash
cd /srv/suite-manager
make app@artisan ARGS='github:merge-fixes --dry-run'   # dit ce qui serait fusionné, ne fait rien
make app@artisan ARGS='github:merge-fixes'             # fusionne et enregistre
```

Deux pull requests d'un client en création sont aussi fusionnées par le Suite Manager :
[Clients](clients.md#les-deux-pull-requests-fusionnées-sans-relecture).

## Les tâches planifiées

Toutes tournent dans le conteneur `suite-manager-scheduler`, **en production seulement**.

| Tâche | Quand |
|---|---|
| `monitoring:refresh` : [surveillance](surveillance.md) | chaque minute |
| `servers:check-reachability` : [serveurs](serveurs.md#un-serveur-répond-il-) | toutes les 5 minutes |
| `clients:refresh` : [clients](clients.md#la-liste-et-la-fiche) | toutes les 10 minutes |
| `demos:read-versions` : [version des démos](demos.md#mettre-une-démo-à-jour) | toutes les 10 minutes |
| `github:merge-fixes` : correctifs | toutes les 15 minutes |
| `demos:check-presence` : [démos introuvables](demos.md#une-démo--introuvable-) | chaque heure |
| `clients:scan` : [failles](clients.md#les-scans-de-failles) | chaque heure |
| `clients:erase-pending-keys` : [clés en attente](clients.md#déménager-un-client) | 3 h 37 |
| `extensions:sync` : [catalogue](extensions.md) | 4 h 47 |
| `github:sync-repository-settings` : réglages des dépôts | 5 h 17 |
