# Les clients

Un client est une production SuiteCRM. Il a son dépôt, `suitecrm-client-<client>`, d'où partent
tous ses déploiements. Le Suite Manager lance les workflows de ce dépôt et suit leur exécution.
Qui peut faire quoi : [Utilisateurs](utilisateurs.md#les-droits).

## La liste et la fiche

**Projets › Clients** montre tous les dépôts `suitecrm-client-*`, même ceux créés sans le Suite
Manager. Ces pages lisent une copie gardée en base (`client_snapshots`), relue dans GitHub toutes
les 10 minutes, après chaque action, et par « Actualiser ».

| Information | D'où elle vient |
|---|---|
| Version en place | le dernier déploiement réussi d'une version dans l'environnement GitHub `production` |
| Serveur | la variable `DEPLOY_HOST`, rapprochée des [serveurs](serveurs.md) par nom ou adresse IP |
| Nom | celui saisi dans le Suite Manager, sinon le titre du README du dépôt, sinon le nom du dépôt |

## Passer une démo en prod

Sur la fiche d'une démo prête, « Passer en prod » demande le nom du client, le serveur de la prod
et celui du staging. Le Suite Manager enchaîne ensuite les étapes, que la fiche du client montre
en direct :

| Étape | Ce qui se passe | Approbation |
|---|---|---|
| 1. Créer le dépôt | depuis `suitecrm-client-template`, public | |
| 2. Régler le dépôt | règles, environnements `production`, `staging` et `support`, variables et secrets | |
| 3. Clé de déploiement | une clé propre au client, autorisée sur ses serveurs par « Autoriser une clé » du core | **oui** (`servers`) |
| 4. Initialiser le dépôt | nom, extensions et logo de la démo, dans la pull request `chore/init` | |
| 5. Première version | la version 1.0.0 et son image, scannée puis publiée | |
| 6. Passage en prod | la prod est déployée, puis reçoit ce que contient la démo | **oui**, deux fois (`production`) |

L'approbation se donne dans GitHub, par le lien de la fiche. La personne qui approuve est celle de
`GITHUB_PRODUCTION_REVIEWER` ([réglages](production.md#le-fichier-env)).

**Ensuite, à faire à la main :**

1. Lire le mot de passe de `admin`, à usage unique, sur le serveur de la prod :
   `sudo grep ADMIN_PASSWORD /srv/suitecrm/<client>/.env.local`.
2. Régler [le serveur d'envoi des e-mails](#le-serveur-denvoi-des-e-mails).
3. Supprimer la démo quand le client est content. Elle est gardée, marquée « passée en prod ».

### Les deux pull requests fusionnées sans relecture

Le Suite Manager fusionne lui-même deux pull requests d'un client **en création**, dès que tous
leurs contrôles sont verts : `chore/init`, puis la pull request de la version **1.0.0**. Toutes
les autres attendent une personne, sauf les
[correctifs de Dependabot](github.md#la-fusion-automatique-des-correctifs).

### Une étape en échec

« Relancer » reprend où l'étape en était, sans refaire ce qui est fait. L'étape attend GitHub
24 heures au plus ; au-delà, « Relancer » aussi.

| Étape | À savoir |
|---|---|
| Régler le dépôt | s'arrête avant d'écrire si la clé OVH ou la clé SSH d'un serveur manque : l'ajouter, puis relancer |
| Clé de déploiement | « Relancer » crée une nouvelle clé, qui remplace l'ancienne |
| Initialiser, première version | contrôle rouge ou conflit : corriger la pull request dans GitHub, puis relancer. Image refusée par le scan : **Re-run failed jobs** dans GitHub, puis relancer |
| Passage en prod, avant la reprise de la démo | se relance : la prod ne contient encore rien du client |
| Passage en prod, pendant ou après la reprise | « À reprendre par un administrateur » : la prod a été sauvegardée juste avant (étiquette `pre-promote`). Lire l'exécution, puis regarder la prod sur son serveur |

## Agir sur un client

Une seule action à la fois pour un même client et un même environnement ; aucune pendant un
déménagement ou un retrait. Les 10 dernières exécutions sont dans l'onglet « Historique ».

| Action | Effet | Approbation |
|---|---|---|
| Déployer une version | une des 30 dernières versions publiées, en prod ou en staging | pour la prod |
| Préparer le staging | crée ou refait `staging-<client>`, avec ou sans les données de la prod, et des extensions à essayer | si les données de la prod sont recopiées |
| Installer des extensions | en prod ou en staging ; celles dont une extension a besoin suivent | pour la prod |

**Pour mettre un client à jour** : essayer la version en staging, puis « Déployer une version » en
production. Le workflow sauvegarde la prod avant d'y toucher (étiquette `pre-deploy`). Le détail de ce qu'il fait :
[devkit, Déploiement](https://github.com/david-grosskost/suitecrm-devkit/blob/main/docs/workflows.md#déploiement).

« En attente d'approbation dans GitHub » : le Suite Manager attend 24 heures au plus et n'approuve
jamais.

## Le serveur d'envoi des e-mails

Sur la fiche, « Serveur d'envoi des e-mails ». Le Suite Manager écrit les variables `SMTP_*` et le
secret `SMTP_PASSWORD` dans l'environnement `production` du dépôt. Il ne garde pas le mot de passe
et ne le réaffiche pas. **Le changement agit au prochain déploiement de la prod.**

## La copie de secours d'un client

Onglet « Sauvegardes », carte « Réglage de la copie de secours ». Par défaut, un client suit le
réglage de son serveur. On peut choisir une autre fréquence, de 15 minutes à 24 heures, ou aucune
copie. Enregistrer écrit la variable `STANDBY_SETTING` et ne déploie rien.

| La carte dit | Que faire |
|---|---|
| Sera appliqué au prochain déploiement | déployer la prod, tout de suite ou plus tard |
| Déployé il y a peu | attendre une dizaine de minutes, puis recharger la page |
| Le serveur applique autre chose | passer le dépôt du client au devkit v0.48.0 ou plus récent, publier sa version, puis la déployer |
| Le serveur ne copie pas cette prod | corriger la raison affichée ([server, Copie de secours](https://github.com/david-grosskost/server/blob/main/docs/secours.md)) |

Le serveur qui reçoit les copies se choisit [par serveur](serveurs.md#les-serveurs-de-secours).

## Déménager un client

Carte « Hébergement », « Modifier l'emplacement sur les serveurs » : un nouveau serveur pour la
prod, pour le staging, ou les deux. Le nom du client est à retaper si la prod change.

1. **La clé du client** est autorisée sur le nouveau serveur, si elle n'y est pas (approbation
   dans GitHub).
2. **La clé SSH du serveur** est ajoutée à `DEPLOY_KNOWN_HOSTS`.
3. **La prod**, puis **le staging**, sont déplacés par le workflow « Déménager ». Pour une prod, la
   coupure commence à l'approbation et dure quelques minutes.
4. `DEPLOY_HOST` est mis à jour, seulement après la réussite.

**Après le déménagement d'une prod**, quand tout va bien : lancer sur l'**ancien** serveur les deux
commandes que la fiche affiche (l'ancienne instance arrêtée, puis ses anciennes copies de secours),
puis cliquer « C'est fait ».

**En cas d'échec** :

- « Relancer » : proposé si rien n'a encore changé pour le client.
- « À reprendre par un administrateur » : suivre
  [devkit, Déménager une instance](https://github.com/david-grosskost/suitecrm-devkit/blob/main/docs/workflows.md#déménager-une-instance).
- « Abandonner » (administrateurs) : clôt le déménagement sans rien changer sur les serveurs. La
  fiche liste ce qui est à vérifier à la main.

Une clé de déploiement qui attend son autorisation est effacée à l'abandon, ou après 7 jours. Si
les serveurs l'acceptent déjà, le Suite Manager l'écrit d'abord dans `DEPLOY_SSH_KEY`. S'il ne peut
pas, il garde la clé, le dit (sur la fiche, ou « Pending deploy key kept » dans le journal) et
réessaie la nuit suivante.

## Retirer un client

« Retirer le client » (administrateurs), à la fin d'un essai ou d'un contrat. La fenêtre liste ce
qui sera effacé. Deux cases, cochées par défaut : supprimer les sauvegardes (plus aucune
restauration possible) et supprimer le dépôt GitHub (décochée : il est archivé). Le nom du client
est à retaper.

| Étape | Ce qui se passe |
|---|---|
| 1. Serveurs | staging, prod, adresses, sauvegardes et copies de secours, par le workflow « Retirer le client » (**approbation**). Sautée si rien n'a jamais été déployé |
| 2. Clé | retirée de tous les serveurs (**approbation**) |
| 3. Image | GitHub ne laisse pas l'App la supprimer : **à faire à la main**, par le lien de la page (« Delete this package »). Rien à faire si aucune image n'a été publiée |
| 4. Dépôt | supprimé ou archivé |
| 5. Traces | la fiche et l'historique sont effacés ; « retiré le… par… » reste sous la liste des clients |

La démo d'origine n'est pas touchée. Une étape en échec se relance. Une fois « Retirer le client »
lancé, le retrait ne peut plus être abandonné. Si le dépôt a disparu avant l'étape 1, ce qui reste
sur les serveurs est à retirer à la main :
[devkit, Retirer un client](https://github.com/david-grosskost/suitecrm-devkit/blob/main/docs/workflows.md#retirer-un-client).

## Les scans de failles

Chaque semaine, le Suite Manager fait scanner par GitHub l'image de la version **en place** chez
chaque client, à une heure propre à ce client. Le résultat est dans la colonne « Sécurité » de la
liste et dans l'onglet « Sécurité » de la fiche. « Scanner maintenant » en lance un tout de suite.

| Résultat | Que faire |
|---|---|
| Aucune faille critique | rien |
| Faille critique | publier une nouvelle version du client (l'image reprend les correctifs du système), puis la déployer |
| Scan en échec | ouvrir l'exécution depuis l'historique de l'onglet, puis relancer ; sinon, nouvel essai la semaine suivante |

Seules comptent les failles critiques du système qui ont un correctif. Celles des bibliothèques de
SuiteCRM sont affichées à part. Les administrateurs sont
[prévenus](utilisateurs.md#les-notifications-du-navigateur) d'une nouvelle faille, une fois. Les
10 derniers scans sont gardés.

`clients:scan` passe chaque heure et lance 3 scans au plus : un créneau manqué est rattrapé.

## Installer en local

« Installer en local », sur la fiche d'un client ou d'une démo prête (administrateurs et support),
affiche la commande à coller dans Git Bash pour en avoir une copie sur son PC, avec ses données.
Le Suite Manager ne lance rien : la copie est un workflow GitHub, visible dans Actions. Le dossier
est `~/projects`, ou celui de la variable `SUITECRM_PROJECTS` du PC.

Ces données sont celles d'un vrai client : `make app@uninstall` les efface du PC une fois le
problème réglé. Détail :
[devkit, Support d'un client](https://github.com/david-grosskost/suitecrm-devkit/blob/main/docs/workflows.md#support-dun-client).
