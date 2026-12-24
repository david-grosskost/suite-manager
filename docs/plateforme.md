# La plateforme

La page d'accueil de toute la documentation : ce qui existe, où, et quelle page lire ensuite.

## À quoi elle sert

La plateforme crée et fait vivre des instances **SuiteCRM** pour des clients. Un commercial
crée une démo pour un prospect en quelques minutes. Si le prospect signe, sa démo devient sa
production, avec ce qu'il y a déjà saisi. Ensuite, la plateforme met cette production à jour,
la surveille, la sauvegarde, la change de serveur et, à la fin du contrat, l'efface. L'équipe
fait tout cela depuis une seule application, le **Suite Manager**.

## Le schéma

```mermaid
flowchart LR
  E[Équipe] --> SM[Suite Manager]
  V[Personne qui approuve] -->|approuve les prods et les clés| A

  subgraph GH[GitHub]
    EXT[suitecrm-ext-*] -->|paquets| CORE[suitecrm-core]
    CORE -->|image de base| CLI[suitecrm-client-*]
    TPL[suitecrm-client-template] -->|modèle| CLI
    DEV[suitecrm-devkit] -->|workflows et commandes| CORE
    DEV --> CLI
    DEV --> EXT
    CORE --> A[GitHub Actions]
    CLI --> A
    A -->|images| R[(GHCR)]
  end

  SM -->|GitHub App : lance, suit, règle| GH
  A -->|SSH| S1
  A -->|SSH| S2
  R -->|images| S1
  R -->|images| S2
  A -->|adresses| DNS[DNS OVH]

  subgraph S1[VPS OVH]
    T1[Traefik] --> I1[Instances SuiteCRM]
    G[Grafana]
  end
  subgraph S2[VPS Hostinger]
    T2[Traefik] --> I2[Instances SuiteCRM]
  end

  S2 -->|mesures| G
  G -->|état, alertes| SM
  S1 <-->|copies de secours| S2
```

Trois choses à retenir :

- **Le Suite Manager n'a pas accès aux serveurs.** Il lance des workflows GitHub, et ce sont
  eux qui agissent. Il vérifie seulement qu'un serveur répond, sans s'y connecter.
- **Une personne approuve toujours**, dans GitHub, ce qui change la production d'un client.
  Le Suite Manager attend, il n'approuve jamais.
- **Chaque serveur se suffit** : ses instances tournent sans GitHub ni le Suite Manager.

Le Suite Manager tourne lui-même sur le VPS OVH, à part des instances.

## Les dépôts

Tous sont sur [github.com/david-grosskost](https://github.com/david-grosskost).

| Dépôt | Rôle |
|---|---|
| [suite-manager](https://github.com/david-grosskost/suite-manager#readme) | l'application d'où l'équipe pilote tout : ce dépôt |
| [suitecrm-core](https://github.com/david-grosskost/suitecrm-core#readme) | l'image SuiteCRM en français, les extensions au catalogue, les workflows des démos |
| [suitecrm-devkit](https://github.com/david-grosskost/suitecrm-devkit#readme) | les workflows et les commandes `make` que tous les dépôts SuiteCRM partagent |
| [suitecrm-client-template](https://github.com/david-grosskost/suitecrm-client-template#readme) | le modèle des dépôts clients, `suitecrm-client-<client>` : un par production |
| [server](https://github.com/david-grosskost/server#readme) | l'administration des serveurs : sauvegardes, copies de secours, surveillance, pare-feu SMTP |
| [reverse-proxy](https://github.com/david-grosskost/reverse-proxy#readme) | Traefik (HTTPS, adresses) et CrowdSec (pare-feu applicatif), en local et sur chaque serveur |
| [suitecrm-extension-template](https://github.com/david-grosskost/suitecrm-extension-template#readme) | le modèle des extensions |
| [suitecrm-ext-upstream-fixes](https://github.com/david-grosskost/suitecrm-ext-upstream-fixes#readme) | corrige des bugs de SuiteCRM ; installée partout |
| [suitecrm-ext-french-locale](https://github.com/david-grosskost/suitecrm-ext-french-locale#readme) | la traduction et les réglages français ; installée partout |
| [suitecrm-ext-custom-theme](https://github.com/david-grosskost/suitecrm-ext-custom-theme#readme) | un menu vertical et les couleurs du client |
| [suitecrm-ext-login-background](https://github.com/david-grosskost/suitecrm-ext-login-background#readme) | une image de fond sur la page de connexion |
| [suitecrm-ext-pwa](https://github.com/david-grosskost/suitecrm-ext-pwa#readme) | SuiteCRM installable comme une application |
| [suitecrm-ext-french-company-fields](https://github.com/david-grosskost/suitecrm-ext-french-company-fields#readme) | SIRET, code NAF et forme juridique sur les comptes |
| [suitecrm-ext-french-company-validation](https://github.com/david-grosskost/suitecrm-ext-french-company-validation#readme) | contrôle le SIRET et le code NAF ; a besoin de la précédente |
| [suitecrm-ext-french-currency-format](https://github.com/david-grosskost/suitecrm-ext-french-currency-format#readme) | les montants au format français |
| [suitecrm-ext-opportunity-reminders](https://github.com/david-grosskost/suitecrm-ext-opportunity-reminders#readme) | une tâche de relance pour les opportunités qui n'avancent plus |

## Les serveurs

| | VPS OVH | VPS Hostinger |
|---|---|---|
| Adresse | `vps-ovh.david-grosskost.fr` | `vps-hostinger.david-grosskost.fr` |
| Instances SuiteCRM | démos, stagings, prods | prods |
| Suite Manager | oui | non |
| Surveillance | le centre : Grafana, mesures et journaux | un agent, qui envoie tout au centre |
| Copies de secours | reçoit celles d'Hostinger | reçoit celles d'OVH |

Ce que chaque serveur accueille **en ce moment** se lit dans le Suite Manager : **Hébergement ›
Serveurs**, onglet « Installations » d'une fiche.

| Dossier | Contenu |
|---|---|
| `/srv/reverse-proxy` | Traefik et CrowdSec |
| `/srv/server` | les scripts d'administration, leurs réglages (`.env`) et leurs secrets (`secrets/`) |
| `/srv/suitecrm/<instance>` | une instance : `<client>`, `staging-<client>` ou `demo-<client>` |
| `/srv/suite-manager` | le Suite Manager (VPS OVH) |
| `/srv/backups/restic` | les sauvegardes de ce serveur |
| `/srv/backups/standby/<serveur>/restic` | les copies de secours reçues d'un autre serveur |

| Adresse | Mène à |
|---|---|
| `suite-manager.david-grosskost.fr` | le Suite Manager |
| `monitoring.david-grosskost.fr` | Grafana |
| `monitoring-push.david-grosskost.fr` | l'envoi des mesures par les autres serveurs (rien à ouvrir) |
| `<instance>.david-grosskost.fr` | une instance |
| `db-<instance>.david-grosskost.fr` | son phpMyAdmin |
| `mail-<instance>.david-grosskost.fr` | sa boîte d'essai (Mailpit) : démos et stagings seulement |

Une adresse sans entrée à elle mène au VPS OVH (entrée générique `*`) : c'est le cas des démos.
Pour un client, chaque déploiement écrit l'entrée de l'instance :
[L'adresse de l'instance](https://github.com/david-grosskost/suitecrm-devkit/blob/main/docs/workflows.md#ladresse-de-linstance-dns).

## La vie d'un projet

| Étape | Qui la lance | Ce qui se passe | Détail |
|---|---|---|---|
| **Démo** | un commercial, dans le Suite Manager | une instance neuve avec les extensions choisies, le logo et le compte du prospect | [Démos](demos.md#créer-une-démo) |
| **Passage en prod** | un commercial, sur la fiche de la démo ; trois approbations | un dépôt client, sa version 1.0.0, sa prod, puis la démo reprise dedans | [Clients](clients.md#passer-une-démo-en-prod) |
| **Staging** | un administrateur ou le support, sur la fiche du client | une copie de la prod, pour essayer avant de livrer ; aucun e-mail n'en part | [Clients](clients.md#agir-sur-un-client) |
| **Mise à jour** | un administrateur ou le support ; une approbation pour la prod | une version publiée du client est déployée, après une sauvegarde | [Clients](clients.md#agir-sur-un-client) |
| **Déménagement** | un administrateur ou le support ; approbations | la prod ou le staging change de serveur ; quelques minutes de coupure pour une prod | [Clients](clients.md#déménager-un-client) |
| **Secours** | une personne, à la main, sur le serveur de secours | la prod d'un serveur en panne repart de sa dernière copie | [server, Basculer](https://github.com/david-grosskost/server/blob/main/docs/secours.md#basculer) |
| **Retrait** | un administrateur ; deux approbations | staging, prod, sauvegardes, clé et dépôt du client sont effacés | [Clients](clients.md#retirer-un-client) |

## Le chemin d'une correction

D'un bug corrigé dans une extension jusqu'à la production d'un client :

1. **L'extension** : une pull request `fix: …`, relue et fusionnée. release-please ouvre la
   pull request de version ; la fusionner publie l'extension.
2. **Le core et les clients** : chaque semaine, Dependabot leur propose la nouvelle version de
   l'extension. Si seul le dernier chiffre a changé et que tout est vert, le Suite Manager
   [fusionne tout seul](github.md#la-fusion-automatique-des-correctifs). Sinon, une personne
   relit.
3. **La version du core** : fusionner sa pull request de version publie l'image et met à jour
   `demo-core`. Les autres démos se mettent à jour
   [une par une](demos.md#mettre-une-démo-à-jour), sur leur fiche.
4. **La version du client** : une nouvelle image du core arrive aussi dans son dépôt par
   Dependabot, à relire. Fusionner la pull request de version publie l'image du client.
   **Rien n'est déployé.**
5. **La prod** : essayer la version en staging, puis la déployer depuis la fiche du client,
   avec une approbation. L'extension déjà installée se met à jour au démarrage.

Une modification du **devkit** suit un autre chemin : son numéro de version se change dans
chaque dépôt ([devkit, Version et propagation](https://github.com/david-grosskost/suitecrm-devkit/blob/main/docs/developpement.md#version-et-propagation)).

## Où sont les secrets

Jamais dans Git, ni dans une conversation. Les originaux à ne pas perdre sont aussi dans le
gestionnaire de mots de passe
([liste](https://github.com/david-grosskost/server/blob/main/docs/reconstruire-le-serveur.md#0-ce-qui-doit-exister-hors-du-serveur)).

| Secret | Où | Comment en changer |
|---|---|---|
| Clé privée de la GitHub App | `/srv/suite-manager/storage/app/private/github-app.pem`, et le secret `SUITE_MANAGER_APP_PRIVATE_KEY` de chaque dépôt | [Mise en production](production.md#changer-la-clé-de-lapp) |
| Réglages du Suite Manager : `APP_KEY`, base, e-mails, notifications, Grafana, OVH | `/srv/suite-manager/.env` | [Mise en production](production.md#le-fichier-env) |
| Clé des liens phpMyAdmin | base du Suite Manager, chiffrée avec `APP_KEY` | [Démos](demos.md#remplacer-la-paire-de-clés) |
| Clé OVH des adresses (DNS) | secrets `OVH_*` de chaque dépôt client ; `.env` du Suite Manager, qui la pose dans les nouveaux | [devkit, L'adresse de l'instance](https://github.com/david-grosskost/suitecrm-devkit/blob/main/docs/workflows.md#ladresse-de-linstance-dns), puis les deux endroits |
| Clé OVH de la bascule | `/srv/server/secrets/ovh-dns` | [server, La clé OVH de la bascule](https://github.com/david-grosskost/server/blob/main/docs/secours.md#la-clé-ovh-de-la-bascule) |
| Clé OVH des certificats | `/srv/reverse-proxy/secrets/acme-dns/` | `make cert@dns` ([reverse-proxy](https://github.com/david-grosskost/reverse-proxy/blob/main/docs/commandes.md#cert--les-certificats)) |
| Clé de déploiement d'un client | secret `DEPLOY_SSH_KEY` de son dépôt ; la partie publique sur les serveurs | [devkit, Clés de déploiement](https://github.com/david-grosskost/suitecrm-devkit/blob/main/docs/workflows.md#clés-de-déploiement-des-clients) |
| Clé de déploiement du core : elle ouvre **tous** les serveurs | secret `DEPLOY_SSH_KEY` de `suitecrm-core` | [server, étape 6](https://github.com/david-grosskost/server/blob/main/docs/reconstruire-le-serveur.md#6-srv-et-lutilisateur-deploy) |
| Mot de passe d'envoi des e-mails d'un client | secret `SMTP_PASSWORD`, environnement `production` de son dépôt | fiche du client ([Clients](clients.md#le-serveur-denvoi-des-e-mails)) |
| Mot de passe du commercial dans les démos | son empreinte, secret `SALES_PASSWORD_HASH` du core | [Démos](demos.md#le-compte-commercial) |
| Mots de passe d'une instance (base, `admin`) | `/srv/suitecrm/<instance>/.env.local` | générés au premier déploiement ; ils ne quittent pas le serveur |
| Mot de passe des sauvegardes | `/srv/server/secrets/restic-password` | à garder : [server, Le mot de passe](https://github.com/david-grosskost/server/blob/main/docs/sauvegardes.md#le-mot-de-passe) |
| Clés et mots de passe des copies de secours | `/srv/server/secrets/standby/` et `standby-from-<serveur>-password` | [server, Mise en place](https://github.com/david-grosskost/server/blob/main/docs/secours.md#mise-en-place) |
| Mots de passe et jeton de la surveillance | `/srv/server/secrets/monitoring/` | [server, Commandes](https://github.com/david-grosskost/server/blob/main/docs/surveillance.md#commandes) |

## Je veux…

| Je veux… | Lire |
|---|---|
| installer le projet sur mon PC | [README](../README.md#démarrage-rapide) |
| inviter un collègue, changer ses droits | [Utilisateurs](utilisateurs.md) |
| créer une démo | [Démos](demos.md#créer-une-démo) |
| passer une démo en prod | [Clients](clients.md#passer-une-démo-en-prod) |
| mettre un client à jour | [Clients](clients.md#agir-sur-un-client) |
| livrer de nouvelles extensions à un client | [devkit, Livrer un lot d'extensions](https://github.com/david-grosskost/suitecrm-devkit/blob/main/docs/workflows.md#livrer-un-lot-dextensions) |
| reproduire le problème d'un client sur mon PC | [Clients](clients.md#installer-en-local) |
| créer une extension | [devkit, le plugin Claude](https://github.com/david-grosskost/suitecrm-devkit/blob/main/plugins/suitecrm-extensions/README.md), ou [à la main](https://github.com/david-grosskost/suitecrm-extension-template/blob/main/docs/developpement.md#créer-une-extension-à-partir-de-ce-modèle) |
| ajouter une extension au catalogue | [suitecrm-core, Extensions](https://github.com/david-grosskost/suitecrm-core#extensions), puis [Extensions](extensions.md) |
| ajouter un serveur | [Serveurs](serveurs.md#ajouter-un-serveur) |
| choisir le serveur de secours d'un serveur | [Serveurs](serveurs.md#les-serveurs-de-secours) |
| réagir à une alerte | [Surveillance](surveillance.md#réagir-à-une-alerte) |
| restaurer une sauvegarde | [server, Restaurer une instance](https://github.com/david-grosskost/server/blob/main/docs/sauvegardes.md#restaurer-une-instance) |
| faire repartir une prod dont le serveur est en panne | [server, Basculer](https://github.com/david-grosskost/server/blob/main/docs/secours.md#basculer) |
| reconstruire un serveur perdu | [server, Reconstruire le serveur](https://github.com/david-grosskost/server/blob/main/docs/reconstruire-le-serveur.md) |
| corriger une faille critique signalée chez un client | [Clients](clients.md#les-scans-de-failles) |
| mettre à jour le Suite Manager | [Mise en production](production.md#mettre-à-jour) |
| comprendre pourquoi c'est fait ainsi | [Décisions](decisions.md) |
