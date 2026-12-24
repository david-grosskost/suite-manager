# Mise en production

Le Suite Manager tourne sur le VPS OVH, dans `/srv/suite-manager`, derrière le
reverse-proxy : https://suite-manager.david-grosskost.fr. L'image est construite sur le
serveur, avec le code et les fichiers JS et CSS dedans. Les commandes sont les mêmes qu'en
local : `APP_ENV=production` dans le `.env` fait la différence.

## Première installation

Sur le VPS, une fois le code fusionné dans `main` :

```bash
sudo mkdir -p /srv/suite-manager && sudo chown "$USER": /srv/suite-manager
git clone https://github.com/david-grosskost/suite-manager.git /srv/suite-manager
cd /srv/suite-manager
make app@install APP_ENV=production APP_HOST=suite-manager.david-grosskost.fr
```

`app@install` crée le `.env` (mots de passe générés), construit l'image (quelques minutes),
démarre les conteneurs, crée les tables, les rôles et les hébergeurs. Aucun compte n'est
créé : ceux de l'équipe (`make db@seed`) sont réservés au local.

Ensuite, poser la clé de la GitHub App et ajouter ses lignes au `.env` : voir la section
suivante. Sans elles, le Suite Manager ne peut ni créer ni suivre une démo.

Puis inviter le premier administrateur. Le lien pour choisir son mot de passe s'affiche :

```bash
make app@artisan ARGS='users:create-administrator prenom.nom@exemple.fr Prénom Nom'
```

Il reste à ajouter le serveur dans **Administration > Serveurs**, ouvert aux démos.

## La GitHub App

Le Suite Manager parle à GitHub au nom de la GitHub App `suite-manager-david-grosskost`
(installée sur le compte david-grosskost, tous les dépôts). Elle est obligatoire : il n'y a
plus de jeton personnel. Il signe un jeton court (JWT) avec la clé privée de l'App,
l'échange contre un jeton d'installation valable une heure, et le garde en cache (chiffré)
jusqu'à 5 minutes avant qu'il expire.

**La clé privée** (`github-app.pem`) ne va ni dans Git, ni dans l'image, ni dans une
conversation. Sur le VPS, elle se pose ici :

| | |
|---|---|
| Chemin | `/srv/suite-manager/storage/app/private/github-app.pem` |
| Propriétaire | `33:33` : l'utilisateur `www-data` des conteneurs, qui doit pouvoir la lire |
| Droits | `600` : lisible par ce seul utilisateur |

Le dossier `storage/app/private` est monté en lecture seule dans les conteneurs `app`,
`queue` et `scheduler` (`compose.production.yaml`), au même chemin qu'en local. D'abord, mettre le code à
jour sur le VPS (voir « Mettre à jour ») pour que ce montage existe.

1. Depuis le PC (PowerShell ou Git Bash), copier la clé dans le dossier personnel du VPS :

   ```bash
   cd F:/projects/suite-manager
   scp storage/app/private/github-app.pem ubuntu@vps-ovh.david-grosskost.fr:github-app.pem
   ```

2. Sur le VPS, la mettre en place avec le bon propriétaire et les bons droits, puis
   effacer la copie :

   ```bash
   sudo install -o 33 -g 33 -m 600 ~/github-app.pem /srv/suite-manager/storage/app/private/github-app.pem
   rm ~/github-app.pem
   sudo ls -l /srv/suite-manager/storage/app/private/
   ```

   La dernière ligne doit montrer `-rw------- 1 www-data www-data … github-app.pem`.

3. Ajouter ces lignes au `.env` (les deux numéros ne sont pas secrets ; le chemin est
   relatif au dossier du projet), puis appliquer :

   ```bash
   cd /srv/suite-manager && nano .env
   ```

   ```dotenv
   GITHUB_APP_ID=6233861
   GITHUB_APP_CLIENT_ID=Iv23lid5jwQAbrWazEUQ
   GITHUB_APP_INSTALLATION_ID=193282552
   GITHUB_APP_PRIVATE_KEY_PATH=storage/app/private/github-app.pem
   ```

   ```bash
   make app@start
   ```

4. Vérifier : ouvrir une démo en cours ou en créer une. En cas d'erreur, le journal
   (`make app@logs SERVICE=queue`) dit ce qui manque : clé introuvable, illisible
   (propriétaire ou droits) ou invalide, `GITHUB_APP_ID`, `GITHUB_APP_CLIENT_ID` ou
   `GITHUB_APP_INSTALLATION_ID` vides.

### Passer une démo en prod : DNS et approbation

« Passer en prod » crée le dépôt du client avec le jeton d'installation de l'App (essai
du 17 décembre 2026 : GitHub l'accepte sur le compte personnel, l'App ayant
`Administration` en écriture), puis le règle. Il pose dans chaque nouveau dépôt les
secrets `OVH_*`, pour que ses déploiements pointent ses adresses dans la zone DNS.
David colle dans le `.env` la clé OVH **limitée au DNS** (droits sur
`/domain/zone/david-grosskost.fr/*` seulement), la même que dans les dépôts des clients
existants :

```dotenv
OVH_APPLICATION_KEY=
OVH_APPLICATION_SECRET=
OVH_CONSUMER_KEY=
# Qui approuve les déploiements en prod des clients (compte GitHub) ; vide : GITHUB_OWNER.
GITHUB_PRODUCTION_REVIEWER=
```

Sans la clé OVH, l'étape « Régler le dépôt » s'arrête avec ce qui manque ; après l'ajout
(`make app@start`), « Relancer » sur la fiche du client.

Ensuite, deux étapes attendent GitHub (la fiche du client les suit, et la file d'attente
les relit pendant 24 heures au plus ; au-delà, « Relancer ») :

- **Clé de déploiement** : le Suite Manager crée une clé Ed25519 propre au client et garde
  la moitié publique. La moitié privée attend, chiffrée dans sa base, la réussite de
  l'autorisation : alors seulement elle va dans le secret `DEPLOY_SSH_KEY` du dépôt
  (chiffrée pour GitHub), puis elle est effacée. Il lance « Autoriser une clé » du core,
  qui attend **l'approbation de David** (environnement `servers`) : la fiche affiche
  « En attente de l'approbation de David dans GitHub » avec le lien. Les serveurs qui la
  reçoivent : la prod, le staging, le serveur de la démo et les autres serveurs de prod
  actifs (le secours : le Suite Manager ne sait pas lequel copie l'autre). Si l'exécution
  échoue ou est refusée, « Relancer » crée une **nouvelle** clé, qui remplace la ligne du
  client sur les serveurs. Pour retirer une clé (client arrêté, essai) : Actions >
  « Autoriser une clé » du core > Run workflow, `mode` = `revoke`, le dépôt du client.
- **Initialiser le dépôt** : « Initialiser le client » ouvre la pull request `chore/init`
  (nom, extensions de la démo, logo).
- **Première version** : après la fusion de `chore/init`, « Release » (release-please, au
  nom de l'App) ouvre la pull request de la version 1.0.0. Une fois fusionnée, la même
  exécution « Release » crée le tag `v1.0.0` et sa release, puis construit, scanne et
  publie l'image `ghcr.io/david-grosskost/suitecrm-client-<slug>:1.0.0` : l'étape attend
  qu'elle réussisse. Si l'image est refusée (scan), relancer l'exécution dans GitHub
  (**Re-run failed jobs**) ou corriger, puis « Relancer » sur la fiche.
- **Passage en prod** : « Passer en prod » (`promote.yml`) sur le tag `v1.0.0`, avec la
  démo et son serveur. Ses deux jobs attendent chacun **l'approbation de David**
  (environnement `production`) : « 1/2 : déploiement de la prod », puis « 2/2 : reprise de
  la démo ». Le Suite Manager n'approuve jamais. Réussi : le client est en prod, sa démo
  est gardée, marquée « passée en prod », et la fiche du client dit où lire le mot de passe
  `admin` (à usage unique) : `sudo grep ADMIN_PASSWORD /srv/suitecrm/<slug>/.env.local` sur
  le serveur de la prod (le résumé du workflow ne le donne pas).
  - Un échec **avant la reprise de la démo** (déploiement, capture, sauvegarde) se relance :
    la prod ne contient encore rien du client.
  - Un échec **pendant ou après la reprise** (« Restore into », « Smoke test ») est « À
    reprendre par un administrateur », sans « Relancer » : la prod a été sauvegardée juste
    avant (étiquette `pre-promote`), elle est peut-être déjà marquée reprise
    (`PROMOTED_AT` dans son `.env.local`), et `promote.yml` refuserait de recommencer.
    Regarder l'exécution, puis la prod sur son serveur.

**La fusion automatique** est une exception, décidée par David, à la règle « une personne
relit chaque pull request » : le Suite Manager fusionne lui-même (squash, en nommant le
commit contrôlé), dès que **tous** leurs contrôles sont verts, **deux** pull requests du
dépôt d'un client **en création**, et seulement elles :

- `chore/init`, ouverte par « Initialiser le client » depuis le modèle ;
- la **première** pull request de version de release-please, celle de la **1.0.0** (une
  autre version est laissée à une personne, l'étape en échec).

Un contrôle rouge ou un conflit la laisse ouverte, l'étape en échec avec son lien ; après
correction, « Relancer » relit ses contrôles. Aucune autre pull request d'un client n'est
fusionnée ainsi (hors correctifs Dependabot, plus bas).

### Le serveur d'envoi des e-mails d'un client

Sur la fiche d'un client, avec la permission `clients.mail` : « Serveur d'envoi des
e-mails » (hôte, port, sécurité `tls`, `ssl` ou `none`, utilisateur, adresse et nom
d'expéditeur, mot de passe). Le Suite Manager pose les variables `SMTP_*` et le secret
`SMTP_PASSWORD` dans l'environnement `production` du dépôt ; il ne garde ni ne réaffiche
jamais le mot de passe (la fiche dit seulement quand il a été posé). Le changement n'agit
qu'au **prochain déploiement** de la prod : « Déployer la version en prod » sur la fiche
(approbation de David).

### La copie de secours d'un client

Sur la fiche d'un client, onglet « Sauvegardes », carte « Réglage de la copie de secours » :
la fréquence choisie, ce que le serveur applique, et ce qui manque entre les deux.
« Modifier » (permission `clients.standby`) écrit la variable `STANDBY_SETTING` dans
l'environnement `production` du dépôt : `default` (« Réglage du serveur »), `off` (« Pas de
copie ») ou des minutes, de `15` à `1440`. Enregistrer ne déploie rien : le changement agit au
**prochain déploiement** de la prod, « Déployer la version en prod » sur la carte.

| La carte dit | Que faire |
|---|---|
| Sera appliqué au prochain déploiement | déployer la prod, tout de suite ou plus tard |
| Déployé il y a peu | attendre une dizaine de minutes, puis recharger la page |
| Le serveur applique autre chose | passer le dépôt du client au devkit v0.48.0 ou plus récent, publier sa version, puis la déployer |
| Le serveur ne copie pas cette prod | corriger la raison affichée sur le serveur (dépôt `server`, `docs/secours.md`) |

Le serveur de secours lui-même se choisit pour tout un serveur, dans **Hébergement ›
Configuration** (section suivante).

### Le serveur de secours d'un serveur

**Hébergement › Configuration** (administrateurs) montre, pour chaque serveur qui héberge des
prods, le secours choisi, celui qu'il utilise vraiment et l'état. Le choix **ne change rien sur
les serveurs** : il reste à lancer les commandes que la page affiche, sur le serveur indiqué à
chaque étape (elles viennent de `docs/secours.md`, dépôt `server`).

| État | Que faire |
|---|---|
| En place | rien |
| À faire sur le serveur | suivre les étapes affichées. Sans secours choisi, choisir d'abord celui que le serveur utilise déjà |
| Aucun secours | en choisir un : une panne de ce serveur ferait perdre ses prods |
| Inconnu | la surveillance n'est pas installée sur ce serveur, ou ne répond plus (voir « Surveillance ») |

L'état passe à « En place » après la première copie, au relevé suivant (deux fois par jour ;
tout de suite avec `cd /srv/server && make monitoring@backups FORCE=1` sur le serveur, puis
« Actualiser » dans Surveillance). Après un changement, les anciennes copies restent sur
l'ancien secours. Un serveur qui sert de secours à un autre ne peut pas être supprimé.

**L'ancien jeton personnel** ne sert plus. Si le `.env` du VPS a encore une ligne
`GITHUB_TOKEN=`, la retirer, puis appliquer :

```bash
cd /srv/suite-manager && nano .env
make app@start
```

Puis le révoquer dans GitHub : **Settings > Developer settings > Personal access tokens >
Fine-grained tokens**, le jeton du Suite Manager, **Delete**.

**Changer de clé** : en générer une nouvelle dans les réglages de l'App sur GitHub, la poser
comme ci-dessus, `make app@start`, puis lancer la synchronisation des dépôts (section
suivante) pour qu'ils reçoivent la nouvelle clé, et seulement ensuite supprimer l'ancienne
clé dans GitHub.

## Versions du Suite Manager

Comme les projets SuiteCRM, le Suite Manager a ses versions, tenues par release-please
(`.github/workflows/release.yml`, `release-please-config.json`, `.release-please-manifest.json`,
`CHANGELOG.md`), à partir de 0.1.0. À chaque fusion sur `main`, une PR de version
(« chore(main): release x.y.z ») est tenue à jour ; la fusionner crée le tag et la version
GitHub. La version s'affiche en bas du menu (rien avant la première).

La PR de version est ouverte au nom de la GitHub App dès que la variable
`SUITE_MANAGER_APP_CLIENT_ID` et le secret `SUITE_MANAGER_APP_PRIVATE_KEY` sont dans le dépôt
`suite-manager` : la synchronisation des réglages (nuit, ou **Synchroniser**) les y pose.
Avant, elle part au nom de `github-actions` et sa CI ne se lance pas toute seule.

Aucune image n'est publiée : le VPS construit la sienne (`make app@update`). Pour installer une
version précise plutôt que `main` : `git checkout v0.1.0 && make app@update`.

**Scan de l'image** (Trivy, même règle que le devkit) : la CI construit l'image de production
et la scanne à chaque PR ; `.github/workflows/scan.yml` refait l'image de la dernière version
chaque lundi et la scanne, avec la même règle. Seule une faille **critique corrigeable des
paquets du système** fait échouer, et GitHub prévient par e-mail. Les failles élevées, et
celles des bibliothèques (PHP, JavaScript, et Go dans le binaire `frankenphp`), sont affichées
dans le journal et le résumé du job, sans bloquer.

L'image applique les mises à jour de sécurité Debian à sa construction (`apt-get upgrade`,
comme les images SuiteCRM) : `make app@update` les reprend une fois par jour au plus. Une
faille critique du système se corrige donc en reconstruisant l'image (`make app@update` sur le
VPS ; dans la CI, chaque construction part de zéro). À la main : `make security@image` (après
`docker build -f .docker/Dockerfile --target production -t suite-manager:production .`).

**L'image de base** `dunglas/frankenphp` est montée par Dependabot (`.github/dependabot.yml`,
dossier `.docker`) : une PR arrive à chaque nouvelle version. Au 16 décembre 2026, deux failles
élevées de `golang.org/x/net` (CVE-2026-97044 et CVE-2026-97047), compilé dans le binaire
`frankenphp`, sont affichées par le scan : on ne peut pas les corriger nous-mêmes, elles
partiront avec la prochaine version de l'image FrankenPHP.

## Les réglages GitHub des dépôts SuiteCRM

Le workflow de version des dépôts SuiteCRM (`release.yml`, devkit 0.39) passe lui aussi par
la GitHub App : ses PR de version sont ouvertes par l'App, et leur CI se lance seule. Il lit
dans chaque dépôt (réglages **Actions**, au niveau du dépôt) :

| Réglage | Type | Valeur |
|---|---|---|
| `SUITE_MANAGER_APP_CLIENT_ID` | variable | le Client ID de l'App (`GITHUB_APP_CLIENT_ID`) |
| `SUITE_MANAGER_APP_PRIVATE_KEY` | secret | le contenu de `github-app.pem`, chiffré pour le dépôt |
| `SUITE_MANAGER_PUBLIC_KEY` | variable | la clé publique des liens « Ouvrir la base » (voir plus bas), une fois la paire créée |

Le Suite Manager les pose lui-même dans tous les dépôts `suitecrm-*` que l'installation de
l'App atteint (core, clients, extensions, modèles ; pas les dépôts archivés), et dans le
sien, `suite-manager`, nommé à part : son propre `release.yml` passe aussi par l'App (voir
« Versions du Suite Manager » plus haut). La variable
est créée ou corrigée ; le secret est réécrit à chaque passage, puisque GitHub ne permet pas
de le relire. Un dépôt en erreur n'empêche pas les autres.

**Chaque nuit à 5 h 17**, le conteneur `suite-manager-scheduler` (planificateur Laravel) lance
la synchronisation : un nouveau dépôt client reçoit ses réglages tout seul. Seulement en
production : en local, rien ne part tout seul.

**À la main**, sur le VPS :

```bash
cd /srv/suite-manager
make app@artisan ARGS='github:sync-repository-settings --dry-run'   # montre ce qui serait fait, n'écrit rien
make app@artisan ARGS='github:sync-repository-settings'             # pose les réglages
```

La commande affiche un tableau (dépôt, variable, secret, clé publique phpMyAdmin, résultat ou
erreur) sans aucune valeur secrète, et finit en erreur si un dépôt a échoué. Tant que la paire
de clés phpMyAdmin n'existe pas, la colonne dit « Pas encore de paire » et rien n'est posé.

**Dans le Suite Manager** : **Administration > Dépôts GitHub** (administrateurs seulement)
montre chaque dépôt avec l'état de ses réglages (variable à jour, différente ou absente ;
secret présent et sa date), et la dernière synchronisation, de la nuit ou de la page. Le
bouton **Synchroniser** la lance en arrière-plan ; le résultat s'affiche dans la page.

## Ouvrir la base d'une démo (phpMyAdmin)

Sur la fiche d'une démo prête, onglet **Informations techniques**, le bouton **Ouvrir la
base** ouvre dans un nouvel onglet le phpMyAdmin de la démo (`https://db-<adresse de la
démo>`), déjà connecté. Il est réservé aux rôles administrateur et support (permission
`demos.open-database`) : l'accès à la base est pour les développeurs.

**Comment ça marche.** Le Suite Manager signe un lien avec sa clé privée (Ed25519), valable
une minute et une seule fois, pour cette démo seulement. Le `signon.php` de la démo (devkit
0.38) le vérifie avec la clé publique, puis ouvre phpMyAdmin avec l'utilisateur et le mot de
passe de la base, qui ne quittent jamais le serveur de la démo. Chaque ouverture est écrite
dans le journal du Suite Manager (qui, quelle démo, quand) et dans celui de phpMyAdmin.

**Où est la clé privée.** Dans la base du Suite Manager (table `signing_keys`), chiffrée avec
`APP_KEY` : hors de Git et de l'image, lue par tous les conteneurs (app, file d'attente,
planificateur) sans fichier à monter, et sauvegardée chaque nuit avec la base. Elle ne
s'affiche jamais : la commande ne montre que la clé publique. Il faut donc garder
`APP_KEY` (dans le `.env`) **et** la base : l'une sans l'autre ne permet pas de la relire.

**Mise en service**, une seule fois, sur le VPS :

```bash
cd /srv/suite-manager
make app@artisan ARGS='signon:generate-key'               # crée la paire, affiche la clé publique
make app@artisan ARGS='github:sync-repository-settings'   # publie SUITE_MANAGER_PUBLIC_KEY dans les dépôts
```

Puis **redéployer les démos** : `deploy.yml` du devkit (appelé par `create-demo.yml` de
`suitecrm-core`) écrit la clé publique dans l'instance (`PHPMYADMIN_SIGNON_KEY`), et une démo
ne la reçoit qu'à son prochain déploiement. Une démo créée après la mise en service la reçoit
à sa création ; une démo plus ancienne doit être redéployée. Tant qu'une démo ne l'a pas, le
bouton mène à la page de connexion habituelle de phpMyAdmin.

**Remplacer la paire** (clé perdue, `APP_KEY` changée, doute sur une fuite) :
`signon:generate-key --force`, puis la synchronisation, puis redéployer toutes les démos.
Les liens signés avec l'ancienne paire sont alors refusés.

**Dépannage.** Le lien refusé affiche « Accès refusé : ouvrez la base depuis le
suite-manager. ». La raison est dans le journal du conteneur phpMyAdmin de la démo
(`signon: refused, …` : `expired` si l'horloge du serveur dérive, `bad signature` si la démo
a une autre clé publique, `token already used` si le lien a été rouvert). En secours, la
page de connexion habituelle revient avec `PHPMYADMIN_LOGIN=form` dans le `.env.local` de
l'instance.

## La fusion automatique des correctifs

Toutes les 15 minutes, le conteneur `suite-manager-scheduler` lance `github:merge-fixes` (en
production seulement, jamais deux à la fois). Dans chaque dépôt `suitecrm-*`, le
Suite Manager regarde les pull requests ouvertes par Dependabot et fusionne, en squash et
au nom de la GitHub App, celles qui remplissent **toutes** ces conditions :

- elles ne changent que des fichiers de dépendances : `composer.json`, `composer.lock`,
  `.github/workflows/`, et `.docker/Dockerfile` pour `suitecrm-core` ;
- elles ne montent que `david-grosskost/suitecrm-devkit` ou `david-grosskost/suitecrm-ext-*`,
  et chacun d'un correctif seulement : même majeure, même mineure, seul le dernier chiffre
  monte (0.3.3 → 0.3.4 oui, 0.3.4 → 0.4.0 non). Les versions sont lues dans le titre et
  le corps de la PR ; dans le doute (changement de contrainte, version illisible), la PR
  est laissée ;
- GitHub la dit prête (`mergeable_state` à `clean`) et tous les contrôles du dernier
  commit sont terminés et réussis (aucun en cours, en échec ni ignoré).

La fusion nomme le commit vérifié : si un commit plus récent arrive entre-temps, GitHub la
refuse. Comme la fusion vient de l'App, elle déclenche la CI et release-please comme une
fusion faite à la main, et la règle de `main` s'applique sans dérogation : une PR rouge ne
peut pas être fusionnée.

Tout le reste (mineures, majeures, autres paquets) attend une relecture humaine. Pour un
dépôt client, la fusion ne déploie rien : le déploiement en prod garde son approbation dans
GitHub.

**Historique** : chaque décision (fusionnée, ou laissée et pourquoi) est gardée en base, une
fois par commit. **Administration > Fusions automatiques** (administrateurs) montre les 50
dernières ; le bouton **Vérifier maintenant** lance une vérification en arrière-plan.

**À la main**, sur le VPS :

```bash
cd /srv/suite-manager
make app@artisan ARGS='github:merge-fixes --dry-run'   # dit ce qui serait fusionné, ne fusionne ni n'enregistre rien
make app@artisan ARGS='github:merge-fixes'             # fusionne et enregistre
```

## Les démos : nouveau mot de passe, démos supprimées ailleurs

**Régénérer un mot de passe** (fiche d'une démo prête, ligne « Mot de passe ») : le Suite Manager lance
le workflow « Reconfigurer une démo » (`configure-demo.yml`) du dépôt des démos, sur `main`.
Il doit donc y être (suitecrm-core, PR « configure a demo again… ») ; sinon GitHub refuse la
demande et la fiche le dit, rien ne change.

**Démos supprimées ailleurs** : chaque heure, le conteneur `suite-manager-scheduler` lance
`demos:check-presence` (production seulement). Une démo prête dont l'adresse ne répond pas
trois fois de suite passe « Introuvable » ; elle redevient « Prête » dès qu'elle répond.
« Retirer de la liste » (sur sa fiche ou dans la liste) l'oublie sans lancer de workflow.

**À la main**, sur le VPS :

```bash
cd /srv/suite-manager
make app@artisan ARGS='demos:check-presence --dry-run'   # dit ce qui changerait, n'enregistre rien
make app@artisan ARGS='demos:check-presence'             # vérifie et enregistre
```

## Les serveurs qui ne répondent pas

Toutes les 5 minutes, le conteneur `suite-manager-scheduler` lance
`servers:check-reachability` (production seulement) : il ouvre une connexion vers le port 22
de chaque serveur, sans s'y connecter, 5 secondes au plus. Un serveur qui ne
répond pas reste dans le formulaire « Créer une démo », grisé (« ne répond pas depuis
HH:MM »), et la relance d'une création sur ce serveur est refusée. Le bouton « Vérifier
maintenant » de la fiche d'un serveur fait la même mesure tout de suite, depuis le conteneur
`suite-manager-app`.

La mesure part du VPS OVH, pas de GitHub : un serveur joignable d'ici peut ne pas l'être de
certaines adresses de GitHub (cas d'Hostinger le 17 décembre 2026).

**Vérifier que les conteneurs sortent vers le port 22.** Le pare-feu du serveur (dépôt
`server`, `docs/pare-feu.md`) ne bloque que le SMTP sortant ; le port 22 doit donc passer.
À la première mise à jour qui apporte la mesure :

```bash
cd /srv/suite-manager
docker exec suite-manager-scheduler php artisan servers:check-reachability   # « Répond » attendu pour chaque serveur allumé
```

Le tableau donne, pour chaque serveur, « Répond », « Connexion refusée », « Pas de réponse
en 5 secondes » ou « Injoignable (nom inconnu ou réseau coupé) ». Si aucun ne répond,
pas même un serveur dont on sait qu'il est allumé, c'est la sortie des conteneurs qui est
bloquée : à régler tout de suite, car plus aucun serveur ne serait proposé pour une
nouvelle démo.

## Le compte commercial des démos

Chaque nouvelle démo reçoit un compte « commercial » (le même identifiant et le même mot de
passe sur toutes les démos). Le workflow « Créer une démo » (`demo-configure.yml` du devkit)
le lit dans les réglages **Actions** du dépôt des démos (`suitecrm-core`) :

| Réglage | Type | Valeur |
|---|---|---|
| `SALES_FIRST_NAME`, `SALES_LAST_NAME`, `SALES_EMAIL` | variables | prénom, nom, e-mail |
| `SALES_PASSWORD_HASH` | secret | l'empreinte du mot de passe, au format de SuiteCRM |

**Ils ne se règlent plus à la main dans GitHub**, ni avec `make user@password-hash` : c'est
**Projets › Configuration › Compte commercial des démos** (administrateurs,
permission `configuration.sales-account`). La page montre les valeurs
lues dans GitHub, et seulement « Mot de passe défini » ou « Aucun mot de passe défini » : le
Suite Manager calcule l'empreinte, l'envoie chiffrée pour le dépôt, et ne garde jamais le
mot de passe. Laissé vide, le mot de passe défini reste. Un changement vaut pour les démos
créées ensuite.

Si GitHub refuse un réglage, la page dit lesquels étaient déjà enregistrés (GitHub les
prend un par un) : enregistrer de nouveau.

## Les notifications push

Quand la création d'une démo se termine (prête, en échec, ou perdue de vue), la personne
qui l'a créée reçoit une notification de son navigateur, même onglet fermé, si elle l'a
activée sur **Mon profil**, card « Notifications », « Activer sur ce navigateur ». Un clic
ouvre la fiche de la démo. L'envoi passe par la file d'attente (`suite-manager-queue`), en
HTTPS vers le service push du navigateur (Google, Mozilla, Apple).

**Les clés VAPID** identifient le Suite Manager auprès de ces services. À générer **une
seule fois** : en changer désabonne tous les navigateurs (chacun doit réactiver).

```bash
cd /srv/suite-manager
docker exec suite-manager-app php artisan webpush:vapid --show   # affiche les deux lignes
nano .env                  # coller VAPID_PUBLIC_KEY=… et VAPID_PRIVATE_KEY=…
make app@start             # recrée les conteneurs avec le nouveau .env
```

| Ligne | Valeur |
|---|---|
| `VAPID_PUBLIC_KEY` | la clé publique affichée (elle part aussi vers les navigateurs) |
| `VAPID_PRIVATE_KEY` | la clé privée affichée : secrète, jamais ailleurs que dans ce `.env` |

Sans ces lignes, la card affiche « Pas encore configurées sur le Suite Manager » et rien
n'est envoyé. Un navigateur qui a retiré son autorisation est oublié au premier envoi
refusé.

## Surveillance

La page **Hébergement › Surveillance** montre ce que dit Grafana. À faire après
l'installation de la surveillance sur les serveurs (dépôt `server`,
`docs/surveillance.md`). Sur le VPS OVH :

```bash
cd /srv/server && make monitoring@token     # crée le jeton et dit quoi coller
cd /srv/suite-manager && nano .env          # coller les trois lignes
make app@start                              # recrée les conteneurs avec le nouveau .env
```

| Ligne | Valeur |
|---|---|
| `GRAFANA_URL` | l'adresse publique de Grafana, `https://grafana.david-grosskost.fr` |
| `GRAFANA_TOKEN` | le jeton en lecture seule : secret |
| `GRAFANA_WEBHOOK_SECRET` | ce que Grafana envoie pour prouver que l'appel vient de lui : secret |

Sans les deux premières, la page dit que la surveillance n'est pas configurée, et rien
d'autre ne change. Sans la troisième, les appels de Grafana sont refusés : pas de
notification push. Pour en recevoir, un administrateur active les notifications sur **Mon
profil** (voir plus haut).

L'adresse d'un serveur, dans **Hébergement › Serveurs**, doit être la même que
`MONITORING_SERVER` dans `/srv/server/.env` sur ce serveur (son nom complet, pas son IP) :
sinon il apparaît deux fois, dont une « inconnu ». Même chose pour les sauvegardes, et pour
`STANDBY_HOST`, qui donne le nom du serveur où une copie est gardée.

Les **sauvegardes** et les copies de secours sont lues par le même chemin, sans réglage de plus.
Un serveur dont la surveillance est déjà installée doit d'abord être mis à jour (dépôt `server`,
`docs/sauvegardes.md`, « Dans le Suite Manager »).

| Problème | Que faire |
|---|---|
| Tout est « inconnu » | la page dit pourquoi. « refuse le jeton » : `make monitoring@token RENEW=1`, puis recoller. « ne répond pas » : `make monitoring@status` dans `/srv/server` |
| « Le dernier relevé a plus de 5 minutes » | `make app@logs SERVICE=scheduler` |
| Sauvegardes « inconnu » alors que les sites vont bien | sur le serveur concerné : `cd /srv/server && make monitoring@backups FORCE=1`, puis « Actualiser » |
| Pas de notification push | `cd /srv/server && make monitoring@test`, puis `make app@logs SERVICE=queue` dans `/srv/suite-manager` |

## Déménager un client

« Modifier l'emplacement sur les serveurs », sur la fiche d'un client, lance dans son
dépôt le workflow « Déménager » (devkit v0.42 et plus : le dépôt doit l'avoir). Ce que
David fait pendant ce temps :

- **approuver** dans GitHub « Autoriser une clé » du core, si la clé du client n'est pas
  encore sur le nouveau serveur, puis le job `production` de « Déménager » (la coupure
  commence à l'approbation : quelques minutes) ;
- **après un déménagement de prod**, quand tout va bien sur le nouveau serveur, lancer sur
  l'**ancien** serveur les deux commandes que la fiche affiche (supprimer l'ancienne
  instance arrêtée, puis ses anciennes copies de secours), puis « C'est fait ».

Un échec affiché « À reprendre par un administrateur » se traite avec la section
« Déménager une instance » de `docs/workflows.md` du devkit. Le premier essai : un staging.

**Abandonner** (administrateurs) clôt un déménagement en échec sans rien changer sur les
serveurs ni dans GitHub, sauf la clé ci-dessous : lire ensuite sur la fiche ce qui est à vérifier à la main. Une clé
de déploiement en attente est effacée à ce moment, ou au bout de 7 jours par la tâche de la
nuit (une ligne « Pending deploy key erased » dans le journal). Si les serveurs l'acceptent
déjà, elle est d'abord écrite dans `DEPLOY_SSH_KEY`. Si c'est impossible, ou si « Autoriser
une clé » n'est pas terminée, rien n'est effacé : la fiche le dit, ou la ligne « Pending
deploy key kept » du journal, et la nuit suivante réessaie.

## Retirer un client

**Clients › fiche › Retirer le client** (administrateurs seulement), à la fin d'un essai
ou d'un contrat. La fenêtre liste ce qui sera effacé, avec les serveurs ; deux cases,
cochées par défaut : supprimer les sauvegardes (plus aucune restauration possible) et
supprimer le dépôt GitHub (décochée : il est archivé, code et historique gardés). Le slug
du client est retapé pour valider. Le retrait se suit sur sa propre page, puis la liste des
clients affiche « Le client X est retiré ».

1. **Serveurs** : « Retirer le client » du dépôt client (devkit v0.44.0) : staging, prod,
   adresses, ancienne copie d'un déménagement, sauvegardes et copies de secours. Il attend
   **l'approbation de David** (environnement `production`). Sauté si le client n'a jamais
   été déployé (aucun déploiement dans GitHub).
2. **Clé** : « Autoriser une clé » du core, `mode` = `revoke`, sur tous les serveurs
   enregistrés (**approbation de David**, environnement `servers`).
   Pendant ces deux attentes, la page donne le lien « Approuver dans GitHub ».
3. **Image** : sans objet si le client n'en a jamais publié. Sinon, GitHub ne permet de supprimer une image de GHCR qu'avec un jeton
   personnel (classique, `delete:packages`), pas avec la GitHub App. L'étape est donc
   marquée « à faire à la main », avec le lien vers les réglages de l'image
   (« Delete this package »).
4. **Dépôt** : supprimé ou archivé par l'App (`Administration` en écriture).
5. **Traces** : la fiche, l'instantané, les actions et les déménagements du client sont
   effacés ; la démo d'origine n'est pas touchée. Le retrait reste (table
   `client_retirements`, et le journal) : « retiré le … par … », sous la liste des clients.

Une étape qui échoue s'affiche avec son lien et « Relancer » : ce qui est fait n'est jamais
refait. Si le dépôt n'existe plus quand vient l'étape des serveurs, la page le dit : ce qui
reste peut-être sur les serveurs est à retirer à la main (devkit, `docs/workflows.md`,
« Retirer un client »).

Pendant un retrait, aucune autre action n'est possible sur le client. Un retrait arrêté avant
que « Retirer le client » ait été lancé (workflow absent du dépôt, GitHub en panne) peut être
abandonné ; après, il ne peut qu'être relancé.

## Les scans de failles des clients

Chaque heure, le conteneur `suite-manager-scheduler` lance `clients:scan` (en production
seulement) : il fait scanner par GitHub l'image de la prod des clients dont le créneau de la
semaine est passé, 3 au plus par passage. Le résultat arrive quelques minutes plus tard :
colonne « Sécurité » de la liste des clients, et onglet « Sécurité » de chaque fiche. « Scanner
maintenant » (permission `clients.scan` : administrateurs et support) en lance un tout de suite.

- **Faille critique** : publier une nouvelle version du client, puis la déployer. Les
  administrateurs qui ont activé les notifications (« Mon profil ») sont prévenus une fois.
- **Scan en échec** : rien n'est connu de la version ; ouvrir l'exécution GitHub depuis
  l'historique de l'onglet, puis relancer. Sinon, le prochain essai a lieu la semaine suivante.
- La GitHub App n'a besoin d'aucun droit de plus (`Actions` suffit pour lancer et lire).

À la première mise à jour qui apporte les scans, `make app@update` crée la table et donne le
droit `clients.scan` : rien d'autre à lancer. Les clients jamais scannés le sont dans les
heures qui suivent. Pour voir les scans dus sans attendre l'heure suivante (cela lance de vrais
scans) :

```bash
docker exec suite-manager-scheduler php artisan clients:scan
```

## Mettre à jour

```bash
cd /srv/suite-manager && git pull --ff-only && make app@update
```

L'application est coupée quelques secondes, le temps de recréer les conteneurs.

## E-mails

Le Suite Manager envoie deux e-mails, en français : l'**invitation** (choisir son mot de
passe) et le **mot de passe oublié** (lien « Mot de passe oublié ? » de la page de
connexion). Les deux passent par la file d'attente : seul le conteneur
`suite-manager-queue` les envoie.

**Le pare-feu SMTP du serveur** (dépôt `server`, `docs/pare-feu.md`) refuse le SMTP sortant
à tous les conteneurs, sauf à ceux du réseau Docker `smtp-out`. `compose.production.yaml`
y relie `queue`, et lui seul. Le réseau est créé par `make firewall@install` du dépôt
`server` ; vérifier qu'il existe avant la mise à jour qui l'apporte, sinon `queue` ne démarre
pas :

```bash
docker network ls --filter name=smtp-out        # une ligne smtp-out attendue
make -C /srv/server firewall@status              # sinon : make -C /srv/server firewall@install
```

**Le compte d'envoi**, dans le `.env` du VPS (c'est David qui colle le mot de passe ; aucune
valeur ici) :

| Ligne | Valeur |
|---|---|
| `MAIL_MAILER` | `smtp` (`log` tant qu'aucun compte n'est prêt : les e-mails vont dans les journaux) |
| `MAIL_SCHEME` | `smtps` pour le port 465, vide (`null`) pour le port 587 (STARTTLS) |
| `MAIL_HOST` | le serveur d'envoi du fournisseur |
| `MAIL_PORT` | `587` ou `465`, selon le fournisseur |
| `MAIL_USERNAME` | l'identifiant du compte d'envoi |
| `MAIL_PASSWORD` | son mot de passe |
| `MAIL_FROM_ADDRESS` | l'expéditeur, une adresse du domaine autorisée par le fournisseur (SPF, DKIM) |
| `MAIL_FROM_NAME` | `"Suite Manager"` (avec les guillemets, à cause de l'espace) |

Puis appliquer le `.env` et essayer :

```bash
cd /srv/suite-manager
nano .env                  # les lignes MAIL_* ci-dessus
make app@start             # recrée les conteneurs avec le nouveau .env
```

**Essai** : se déconnecter, cliquer **Mot de passe oublié ?**, donner son adresse. L'e-mail
« Nouveau mot de passe pour le Suite Manager » arrive en une minute ; son lien est valable
60 minutes (le mot de passe ne change que si on s'en sert). S'il n'arrive pas :

```bash
cd /srv/suite-manager && make app@logs SERVICE=queue    # erreur d'envoi (connexion refusée : pare-feu ou réseau smtp-out ; 535 : identifiants)
```

Tant que `MAIL_MAILER=log`, les e-mails sont écrits dans les journaux de la file. Pour
transmettre à la main le lien d'une personne invitée :

```bash
cd /srv/suite-manager && docker logs --since 10m suite-manager-queue 2>&1 | grep 'https://.*/invitation/'
```

Ces liens donnent accès au compte : ne les envoyer qu'à la personne concernée.

## Données et sauvegardes

- **Base** : volume Docker. La sauvegarde de nuit du dépôt `server` l'exporte
  automatiquement, comme celles des instances SuiteCRM.
- **`.env`** : dans `/srv`, donc sauvegardé aussi. Sans sa clé `APP_KEY`, les sessions
  ouvertes et les liens d'invitation ne sont plus valables.
- **Clé des liens phpMyAdmin** : dans la base, chiffrée avec `APP_KEY` : sauvegardée avec
  la base. Si elle est perdue (ou `APP_KEY` changée), la remplacer (voir « Ouvrir la base
  d'une démo »).
- **Clé de la GitHub App** : dans `/srv`, donc sauvegardée aussi. Si elle est perdue, en
  générer une nouvelle dans les réglages de l'App (voir « La GitHub App »).
- **Logos** : volume Docker, non sauvegardé. Ils ne servent que pendant la création d'une
  démo et sont effacés avec elle.
- **Limites** : ces sauvegardes sont sur le même disque que le serveur, et le Suite Manager
  n'est pas copié sur le VPS Hostinger. La commande `make backup@restore` du dépôt `server`
  ne sait restaurer que les instances SuiteCRM : la procédure pour le Suite Manager reste à
  écrire et à essayer.

## En cas de problème

```bash
cd /srv/suite-manager
make app@status
make app@logs SERVICE=app      # ou queue, scheduler
```
