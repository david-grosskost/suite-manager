# Plan du chantier 7 : le demo builder

Décidé le 8 décembre 2026. Estimation : 35 à 50 h. Suivi : Notion, « Avancement ».
Maquettes : https://claude.ai/artifact/1qTiS6RUnN1yVqzAQRaHaC

## Le but

Un commercial se connecte, remplit un formulaire (client, logo, prospect, serveur,
extensions) et obtient en une à deux minutes l'adresse de la démo et les identifiants à
transmettre au prospect. Il ne passe jamais par GitHub. Derrière, le Suite Manager lance
les workflows GitHub qui existent déjà (voir `docs/contexte.md`) : il les pilote, il ne
les remplace pas.

## Où on en est (16 décembre 2026)

Le Suite Manager est en ligne sur https://suite-manager.david-grosskost.fr. Étapes
1 à 6 faites, la fin du chantier 7 aussi en code (lots 1 à 3, à essayer en prod) :

- **Étape 7 (lot 1)** : nouveau mot de passe pour le prospect (workflow « Reconfigurer une
  démo » du core) et démo supprimée ailleurs (vérification chaque heure, état « Introuvable »,
  « Retirer de la liste »).
- **Étape 8 (lot 2)** : versions avec release-please (à partir de 0.1.0, PR de version au nom
  de la GitHub App), scan Trivy de l'image (chaque PR et chaque lundi), version en bas du menu.
- **Serveurs qui ne répondent pas** (17 décembre 2026) : vérifiés toutes les 5 minutes en
  prod ; un serveur muet n'est plus proposé pour une nouvelle démo ni pour une relance.
- **E-mails (lot 3)** : invitation et mot de passe oublié en français, envoyés par la file
  d'attente seule, reliée en prod au réseau `smtp-out` ; reste à remplir les lignes `MAIL_*`
  du `.env` du VPS.

La suite, dans l'ordre décidé avant la présentation de janvier 2027 :

1. **Vérifier en prod** la création d'une démo avec un logo, puis sa suppression ; puis le
   nouveau mot de passe du prospect, l'envoi des e-mails (« Mot de passe oublié ? ») et la
   première PR de version.
2. **« Passer en prod »** depuis le Suite Manager, puis **« Mes clients »**, réduit à une liste
   si le temps manque.

Reste aussi, sans date :

- **Essai de bout en bout** avec un compte commercial (étape 8).
- **Exploitation** : copie de secours et procédure de restauration du
  Suite Manager (décisions à prendre avec David).

## D'abord en local

Le Suite Manager ne parle qu'à l'API de GitHub : ce sont les workflows qui agissent sur
les serveurs. Il tourne aussi entièrement sur le PC de développement, avec la GitHub App
(clé dans `storage/app/private`, identifiants dans le `.env` local), et pilote les vraies démos. La mise en ligne est venue à la
fin (étape 8) : voir `docs/production.md`.

Deux conséquences :

- **Le logo** : le workflow le télécharge depuis le Suite Manager, à une adresse publique au
  nom aléatoire. GitHub ne peut pas joindre le PC : le logo ne s'ajoute donc qu'en prod
  (décidé le 14 décembre 2026, à la place d'un dépôt `suite-manager-assets`). Il est effacé
  avec la démo.
- **Vérifier un serveur** : par un petit workflow GitHub (connexion SSH avec la clé de
  déploiement), pas depuis le Suite Manager, qui n'a pas les clés. Le Suite Manager vérifie
  seulement qu'un serveur répond sur son port 22, sans s'y connecter (voir « Serveurs qui ne
  répondent pas » plus bas).

## Les e-mails du Suite Manager (16 décembre 2026)

Invitation et mot de passe oublié, en français, tous deux par la file d'attente : seul
`suite-manager-queue` envoie, relié en prod au réseau `smtp-out` que le pare-feu du serveur
laisse sortir en SMTP. En local, vers le Mailpit du projet (`MAIL_HOST=suite-manager-mailpit` :
le nom `mailpit` désigne aussi ceux des autres projets sur le réseau `proxy`). Le compte
d'envoi de la prod (lignes `MAIL_*` du `.env`) et l'essai : `docs/production.md`.

## Les étapes

1. **Cadrage et maquettes (fait)** : menu toujours à gauche ; DataTables pour les
   listes (décidé à l'étape 3 : tri, recherche et pages dans le navigateur) ; onglets possibles, à voir
   pendant l'implémentation.
2. **Le projet en local (4 à 6 h)** : Laravel 13, Inertia et Vue, AdminLTE 4 en Vue,
   Laratrust, Saloon, Wayfinder, Boost et les fichiers de `.ai/` ; Docker et commandes
   make ; base de données ; contrôles de qualité (lint, analyse statique, tests).
3. **Connexion, rôles et utilisateurs (4 à 6 h)** : pas d'inscription libre ; rôles
   administrateur, commercial, consultant, support (voir « Les droits ») ; écran de gestion des
   utilisateurs (liste, création, rôle, désactivation).
4. **Serveurs (3 à 5 h)** : nom, adresse, hébergeur, empreinte SSH, cases démos / staging
   / prods ; le formulaire du commercial ne propose que les serveurs « démos » ; ajouter
   un serveur ne l'installe pas (guide Notion).
5. **Le lien avec GitHub (4 à 6 h)** : lancer un workflow, retrouver son exécution, la
   suivre, lire son résumé ; jeton limité aux dépôts de la plateforme, prêt pour la GitHub
   App de l'entreprise.
6. **Créer une démo (9 à 13 h)** : formulaire, adresse calculée en direct, logo envoyé et
   contrôlé (PNG, JPEG ou GIF, 2 Mo au plus), mot de passe du prospect créé par le
   Suite Manager et affiché une seule fois (le workflow ne reçoit que son empreinte),
   suivi en direct. Côté core et devkit (préparé dans le chat ou ici) : nouvelles entrées
   du workflow « Créer une démo » (empreinte du mot de passe du prospect, serveur choisi),
   secrets `OVH_*` dans le core (collés par David).
7. **Suivre et supprimer les démos (3 à 5 h)** : liste, ouvrir, nouveau mot de passe pour
   le prospect, supprimer (simple confirmation), démo supprimée ailleurs détectée.
8. **Mise en ligne, essai réel et documentation (6 à 9 h)** : image Docker, CI (contrôles,
   versions avec release-please, scan Trivy), déploiement sur le VPS OVH derrière le
   reverse proxy (`suite-manager.david-grosskost.fr`), sauvegardes et copie de secours
   comme une prod ; essai de bout en bout avec un compte commercial ; page Notion et
   documentation du dépôt.

Si le temps le permet avant la présentation aux collègues (morceau du chantier 9) :
« Passer en prod » depuis le Suite Manager (4 à 6 h), puis « Mes clients » en lecture
seule (4 à 6 h).

## Tranché au démarrage (8 décembre 2026)

- **Base de données** : MariaDB 11.8 (image officielle, conteneur `suite-manager-db`). La
  sauvegarde de nuit du dépôt server la prend déjà en compte : elle dumpe tout conteneur
  `mariadb` avec les variables `MARIADB_*`.
- **Tests** : Pest 5 (impose PHP 8.4), sur SQLite en mémoire ; une règle d'architecture
  vérifie que les actions sont `final` avec une seule méthode `handle()`.
- **Style du code** : Pint (réglage Laravel), plus ESLint et Prettier pour Vue et TypeScript.
- **Analyse statique** : Larastan au niveau max sans baseline, sur `app`, `database`,
  `routes` et `bootstrap` (pas `config/`, fourni par Laravel, ni les tests Pest), plus
  `vue-tsc`.
- **Suivi en direct** : rafraîchissement périodique d'Inertia (`usePoll`), pas de Reverb.
- **Place sur le VPS** : `/srv/suite-manager`, déjà dans les sauvegardes restic de `/srv`.
  La copie de secours sur Hostinger ne concerne que les prods SuiteCRM : à décider pour lui.
- **CI** : ses propres workflows, sans dépendre du devkit ; on en recopie ce qui sert
  (hooks Git, gitleaks, shellcheck, contrôle des messages de commit, Dependabot).
  release-please et Trivy à l'étape 8.
- **Serveur web** : FrankenPHP (sans Octane), derrière le reverse-proxy (Traefik), sans
  port publié. En local : https://suite-manager.dev.localhost, Vite (rechargement à chaud)
  sur https://vite-suite-manager.dev.localhost, Mailpit sur
  https://mail-suite-manager.dev.localhost.
- **Textes dans Vue** : laravel-vue-i18n, qui lit `lang/fr/*.php`.

## Étape 8 : versions et scan (16 décembre 2026)

**Versions** : release-please comme les projets SuiteCRM (`release-please-config.json`,
`.release-please-manifest.json`, `CHANGELOG.md`, workflow `release.yml`), à partir de 0.1.0.
La PR de version est ouverte au nom de la GitHub App : la synchronisation des réglages pose
`SUITE_MANAGER_APP_CLIENT_ID` et `SUITE_MANAGER_APP_PRIVATE_KEY` dans le dépôt `suite-manager`
en plus des `suitecrm-*` (nommé explicitement : la fusion automatique, elle, ne le regarde
pas). La version, lue dans le manifeste, s'affiche en bas du menu.

**Scan Trivy** de l'image de production : dans la CI de chaque PR (`make security@image`), et
chaque lundi sur la dernière version (`scan.yml`, qui reconstruit l'image : elle n'est pas
publiée). Bloquant pour une faille critique corrigeable des paquets du système, comme le
devkit.

## GitHub App (16 décembre 2026)

Le Suite Manager parle à GitHub au nom de la GitHub App `suite-manager-david-grosskost`
(installée sur le compte david-grosskost, tous les dépôts) : JWT RS256 signé avec la clé
de l'App (`firebase/php-jwt`), échangé contre un jeton d'installation gardé en cache,
chiffré, jusqu'à 5 minutes avant son expiration. Vérifiée en prod le 16 décembre 2026 ; le
jeton personnel (`GITHUB_TOKEN`) est retiré depuis. Pose de la clé sur le VPS :
`docs/production.md`.

Le workflow de version des dépôts SuiteCRM (`release.yml`, devkit 0.39) passe aussi par
l'App (essai réussi à la main sur `suitecrm-ext-upstream-fixes` : PR de version ouverte par
l'App, CI lancée seule). Le Suite Manager pose dans chaque dépôt `suitecrm-*` la variable
`SUITE_MANAGER_APP_CLIENT_ID` et le secret `SUITE_MANAGER_APP_PRIVATE_KEY` : commande
`github:sync-repository-settings` (avec `--dry-run`), lancée chaque nuit par le planificateur
(nouveau conteneur `suite-manager-scheduler`), et page **Administration > Dépôts GitHub**
(administrateurs, nouvelle permission `repositories.manage`).

Dernière pièce de l'étape D : la **fusion automatique des correctifs**. Toutes les
15 minutes (production seulement), `github:merge-fixes` fusionne en squash, au nom de l'App,
les PR de Dependabot qui ne montent que le devkit ou des extensions d'un correctif (seul le
dernier chiffre monte), une fois `clean` et tous leurs contrôles réussis ; le reste attend une
relecture. Historique en base (table `auto_merge_decisions`) et page **Administration >
Fusions automatiques**. Les PR fusionnées par l'App déclenchent la CI et release-please, et
la règle de `main` n'a plus de dérogation.

**Ouvrir la base** d'une démo : bouton sur la fiche d'une démo prête (onglet Informations
techniques), pour les administrateurs et le support (permission `demos.open-database`). Il
ouvre le phpMyAdmin de la démo déjà connecté, par un lien signé Ed25519 (une minute, usage
unique) que vérifie le `signon.php` du devkit 0.38. La paire est créée une fois
(`signon:generate-key`), la clé privée gardée chiffrée en base ; la synchronisation des dépôts
publie la clé publique (`SUITE_MANAGER_PUBLIC_KEY`), que `deploy.yml` écrit dans chaque
instance à son déploiement. Chaque ouverture est tracée dans le journal.

**Boîte des e-mails** d'une démo (Mailpit, `https://mail-<adresse>`, identifiant `demo`) : à
la création, le Suite Manager choisit le mot de passe (4 groupes de 4 caractères, sans
caractères ambigus), le garde chiffré en base et n'envoie à `create-demo.yml` (core 0.34 et
plus) que son empreinte bcrypt (`mailpit_password_hash`) ; une relance renvoie le même. La
fiche d'une démo prête (onglet Informations techniques) montre l'adresse, l'identifiant, le
mot de passe masqué (« Afficher », « Copier ») et un bouton qui ouvre la boîte : le navigateur
demande l'identifiant et le mot de passe. Visible par tous ceux qui voient la démo (le
commercial le transmet au prospect) ; chaque affichage du mot de passe est tracé dans le
journal. Les e-mails ne sont pas affichés dans le Suite Manager. Les démos créées avant n'ont
pas de mot de passe connu : la fiche dit « mot de passe défini sur le serveur ».

## Étape 7 : le prospect et les démos supprimées ailleurs (16 décembre 2026)

**Régénérer un mot de passe** : bouton sur la fiche d'une démo prête, ligne « Mot de passe », pour ceux
qui créent des démos (simple confirmation). Le Suite Manager choisit un nouveau mot de passe à
usage unique, l'affiche une seule fois comme à la création et n'envoie que son empreinte au
workflow « Reconfigurer une démo » du core (`configure-demo.yml`, qui n'appelle que
`demo-configure.yml` du devkit), avec les entrées gardées de la démo : rien n'est redéployé.
L'exécution est suivie comme une création (état « Nouveau mot de passe… », étape
Configuration). Si elle échoue, la démo reste prête, avec un avertissement : on redemande.

**Ajouter des extensions (23 décembre 2026)** : bouton dans l'en-tête de la card
« Extensions installées » d'une démo prête (permission `demos.extensions`,
voir « Les droits »). La popup propose les extensions actives, hors core, que la démo n'a pas encore ; celles
dont une extension cochée a besoin sont cochées d'office, comme à la création. Le workflow
« Ajouter des extensions à une démo » du core (`add-demo-extensions.yml`, qui appelle
`demo-extensions.yml` du devkit v0.42.1) ne reçoit que la démo, les extensions et son serveur :
il ne lance que `server.sh extensions`, après avoir vérifié qu'elles sont toutes dans l'image
de la démo. Ni mot de passe, ni logo, ni données ne changent. Plutôt qu'un mode de
`demo-configure.yml`, qui redonnerait un mot de passe au prospect si une entrée manquait.

- Suivi comme les autres (état « Ajout d'extensions… », lien GitHub pour ceux qui voient toutes
  les démos), une seule exécution à la fois : la démo doit être prête.
- Les extensions attendent dans `demos.pending_extensions` et ne rejoignent la liste de la démo
  (table `demo_extension`, reprise par « Passer en prod ») qu'**après la réussite**. En cas
  d'échec, la démo reste prête avec ses extensions d'avant, et « Relancer l'ajout » renvoie les
  mêmes.
- À la fin, réussite ou échec, la personne qui les a demandées reçoit une notification push.
- Refusé une fois le passage en prod commencé (un client existe pour la démo) : la liste est
  déjà reprise.
- Le Suite Manager ne connaît pas le catalogue de la version de chaque démo : il propose le
  catalogue actif, et le workflow refuse tout, sans rien installer, si une extension manque à
  l'image.

**Mettre une démo à jour (25 décembre 2026)** : la fiche affiche la version du core de la démo
et, si une plus récente est publiée, « Mettre à jour vers la vX.Y.Z » (permission
`demos.update`, aux mêmes rôles que `demos.extensions`). La liste porte la marque « Mise à jour
disponible ». Le workflow « Mettre à jour une démo » du core (`update-demo.yml`, qui appelle
`demo-update.yml` du devkit v0.47.0) garde données, comptes, logo, extensions et e-mails, et
remet la démo telle qu'avant en cas d'échec. Mêmes refus et même suivi que l'ajout d'extensions.

- `demos.core_version` : la version en place, écrite une fois la mise à jour réussie. Pour une
  création, et pour les démos d'avant, c'est la dernière release du core publiée au moment du
  lancement : « Créer une démo » déploie toujours celle-là.
- `demos:read-versions` (toutes les dix minutes, en production) lit la dernière release, la met
  en cache et remplit les versions manquantes. Les pages ne lisent que le cache.

**Démo supprimée ailleurs** : chaque heure (production seulement), `demos:check-presence`
(avec `--dry-run`) appelle l'adresse de chaque démo prête. Trois fois de suite sans réponse
(nom inconnu, connexion impossible, 404 du reverse-proxy) : la démo passe « Introuvable »,
dans la liste et sur sa fiche, avec un bouton « Retirer de la liste » (sans workflow, son logo
est effacé). Une réponse, quelle qu'elle soit : elle redevient « Prête ».

**Notification push (21 décembre 2026)** : à la fin de la création d'une démo (prête, en échec ou perdue), son créateur reçoit une notification du navigateur, activée sur « Mon profil » (card « Notifications », Web Push, clés VAPID dans le `.env`) ; un clic ouvre la fiche de la démo.

## Serveurs qui ne répondent pas (17 décembre 2026)

Un serveur éteint, endormi ou coupé du réseau faisait attendre le commercial 2 minutes avant
un échec « Connection timed out ». Désormais :

- **La mesure** : `CheckServerReachability` ouvre une connexion TCP vers le port 22 du
  serveur (5 secondes au plus, sans s'authentifier ni rien envoyer) et note sur le serveur
  s'il a répondu (`reachable`), l'heure de la mesure et depuis quand il répond, ou non. Une
  connexion refusée ou sans réponse compte comme « ne répond pas ».
- **Toutes les 5 minutes**, en prod seulement, `servers:check-reachability` mesure tous les
  serveurs. En local, rien n'est mesuré : tout reste proposé.
- **Formulaire « Créer une démo »** : un serveur muet reste listé, grisé, avec « ne répond
  pas depuis HH:MM » ; le serveur refuse aussi un tel choix. Un serveur jamais mesuré reste
  proposé.
- **Relancer une création** : refusé, avec un message, tant que le serveur de la démo ne
  répond pas ; GitHub n'est pas appelé.
- **Page Serveurs** : pastille « Répond / Ne répond pas / Pas encore vérifié » et heure de
  la dernière mesure, dans la liste et sur la fiche ; bouton « Vérifier maintenant » sur la
  fiche (carte « Connexion SSH »), pour ceux qui gèrent les serveurs.

**Limite** : la mesure part du VPS OVH, où tourne le Suite Manager, pas de GitHub. Le
17 décembre, Hostinger répondait depuis OVH mais pas depuis certaines adresses de GitHub :
ce cas-là n'est pas détecté. La mesure détecte un serveur arrêté ou coupé du réseau.

## Étape 9 : les clients (17 décembre 2026)

Le passage d'une démo en prod depuis le Suite Manager, puis « Mes clients », est découpé en
8 lots : `F:\projects\_prompts\passer-en-prod-lots.md` (décisions de David et lots), à
partir de `passer-en-prod-reponses.md` (les vérifications préalables).

**Lot 1, fait : « Clients » en lecture.** Entrée « Clients » du menu, au-dessus
d'« Administration » (permission `clients.view`). Une ligne par dépôt `suitecrm-client-*`
de l'installation de l'App, sans le modèle : adresse de la prod, serveur (`DEPLOY_HOST` de
l'environnement `production`, rapproché des serveurs enregistrés par leur nom ou leur adresse IP), version déployée et
date (dernier déploiement GitHub `production` réussi), dernière version publiée, avec
« Plus récente » si elle n'est pas encore en prod, et lien vers le dépôt. Lu dans GitHub
(`ReadClients`) et gardé 5 minutes ; « Actualiser » relit. Les permissions `clients.*` des
lots suivants existent déjà (voir « Les droits »).

**Liste rapide et fiche en onglets (21 décembre 2026)** : la liste et la fiche ne lisent plus GitHub mais un instantané en base (`client_snapshots`, `clients:refresh` toutes les 10 minutes en prod, après chaque action, « Actualiser » en tâche de fond) ; colonne unique « Version » ; fiche en onglets « Informations générales » (prod, Hébergement avec le serveur de secours réglé sur la fiche d'un serveur, e-mails) et « Historique ».

**Lot 2, fait : les actions sur un client.** La liste mène à la fiche d'un client
(`/clients/<slug>`) : sa prod, ses 5 dernières versions (liens vers les notes) et les 10
dernières exécutions de `deploy.yml`, `staging.yml` et `extensions.yml` (action, version ou
extensions, état, qui l'a lancée depuis le Suite Manager, lien GitHub). Trois actions,
chacune avec sa permission, son formulaire et une confirmation :

- **Déployer une version** (`clients.deploy`) : une version publiée (son tag, parmi les 30
  dernières), en production ou en staging ; `deploy.yml` part de ce tag.
- **Préparer le staging** (`clients.staging-refresh`) : recopier la prod ou non, extensions
  à essayer ; `staging.yml` depuis `main`.
- **Installer des extensions** (`clients.extensions`) : production ou staging, au moins une
  extension (les connues à cocher, d'autres à taper) ; `extensions.yml` depuis `main`.

Chaque lancement est gardé (`client_runs`) et suivi en tâche de fond (`FollowClientRun`,
toutes les 10 s, toutes les minutes pendant une attente d'approbation, 24 h au plus). Quand
GitHub attend l'approbation de la production, la fiche affiche « En attente d'approbation
dans GitHub » avec le lien : le Suite Manager n'approuve jamais. À la fin, ce que la liste
avait lu dans GitHub est oublié. Refusé : deux actions à la fois sur le même client et le
même environnement, un tag qui n'est pas une version publiée, des noms d'extensions hors
minuscules, chiffres et tirets.

**Lot 5, fait : le Suite Manager crée le dépôt du client.** Sur la fiche d'une démo prête,
« Passer en prod » (permission `clients.create`) : nom du client (d'où son slug), serveur
de la prod (qui accueille des prods et répond), serveur du staging. Refusé si
`suitecrm-client-<slug>` existe déjà, sauf pour reprendre un client en cours. Le client
est gardé (`clients`, étape courante `ClientStep` et état de chaque étape) et ses étapes
tournent en tâche de fond (`PrepareClient`) ; sa fiche les suit, et la liste « Clients »
le montre avec son étape.

- **`repository`** : le dépôt, créé depuis le modèle avec le jeton d'**installation** de
  l'App (l'essai l'a montré possible : pas de jeton utilisateur), public comme les autres
  clients (un dépôt privé d'un compte gratuit n'a pas de règles).
- **`settings`** : réglé comme Cyclo Simon : fusion en squash seulement, règles `main` et
  `tags`, environnements `production` (relecteur, tags `v*` et `main`), `staging`, `support` (`main`)
  et leurs variables, `DEPLOY_USER`, `DEPLOY_KNOWN_HOSTS` (prod, staging, serveurs de
  secours, démo), `DEMO_DEPLOY_HOST`, la variable et le secret de l'App, les secrets
  `OVH_*` du `.env`.

Chaque étape se relance seule (la file d'attente, trois essais) ou par « Relancer », sans
refaire ce qui est fait. Suivantes, prévues dans `ClientStep` : `key`, `init` (lot 6),
`release`, `promote` (lot 7).

**Lot 6, fait : la clé de déploiement et l'initialisation.**

- **`key`** : une paire Ed25519 propre au client (sodium, la publique gardée dans
  `clients.deploy_public_key`), puis « Autoriser une clé » du core avec la prod, le
  staging, la démo et les autres serveurs de prod actifs. La clé privée (format OpenSSH)
  attend chiffrée en base (`pending_deploy_key`) ; elle n'est scellée dans le secret
  `DEPLOY_SSH_KEY` qu'**après la réussite** de l'autorisation, puis effacée : le secret
  ouvre toujours les serveurs. La fiche montre l'attente de l'approbation de David ; un
  échec se relance avec une nouvelle paire.
- **`init`** : « Initialiser le client » avec le nom, les extensions de la démo (celles du
  core n'y sont jamais) et son logo s'il est encore publié ; la pull request `chore/init`
  est fusionnée par le Suite Manager quand tous ses contrôles sont verts (exception écrite
  dans `docs/production.md`).

`PrepareClient` relit GitHub tant qu'une étape attend (exécution, approbation, contrôles),
24 heures au plus. Suivante : `release`, la version 1.0.0 (lot 7) ; la fiche l'annonce.

**Lot 7, fait : la version 1.0.0 et le passage en prod.** Un client démarre en 1.0.0 : sa
première version est sa livraison (`initial-version` du modèle). Le parcours complet de « Passer en
prod », depuis la fiche d'une démo prête, se fait maintenant dans le Suite Manager :

1. **`repository`** : le dépôt du client, créé depuis le modèle (public).
2. **`settings`** : ses réglages, comme Cyclo Simon (règles, environnements, variables,
   secrets de l'App et d'OVH).
3. **`key`** : sa clé de déploiement, autorisée sur les serveurs par « Autoriser une clé »
   du core (**approbation de David**).
4. **`init`** : « Initialiser le client », puis la fusion de `chore/init` quand tout est vert.
5. **`release`** : la fusion de la pull request de la version 1.0.0 quand tout est vert,
   puis l'attente de la release `v1.0.0` et de son image (scannée, publiée).
6. **`promote`** : « Passer en prod » sur `v1.0.0`, deux jobs approuvés chacun par David
   (déploiement de la prod, reprise de la démo). Relancé seulement avant la reprise ; après,
   « À reprendre par un administrateur ».
7. **`done`** : la fiche du client dit où lire le mot de passe `admin` ; la démo est gardée,
   marquée « passée en prod » ; la liste des clients est relue.

Avec, sur la fiche d'un client (`clients.mail`), son serveur d'envoi des e-mails (`SMTP_*`
et le secret `SMTP_PASSWORD` de l'environnement `production`, au prochain déploiement), et
son nom partout (celui du Suite Manager, sinon le titre de son README, sinon le slug).
Reste le lot 8 : un essai réel de bout en bout, puis le ménage.

## Déménager un client (22 décembre 2026)

Sur la fiche d'un client, card « Hébergement » : **« Modifier l'emplacement sur les
serveurs »** (permission `clients.move`). La popup propose le serveur de la
prod (serveurs « Production » qui répondent), celui du staging (« Préproduction »), et
montre en lecture seule le serveur de secours, réglé sur la fiche du serveur. Le slug du
client est retapé si la prod change. Le job `MoveClient` (table `client_moves`) enchaîne,
chaque étape relançable sans refaire ce qui est fait :

1. **`key`** : la clé du client autorisée sur les nouveaux serveurs (« Autoriser une clé »
   du core, **approbation de David**). Sautée si leur ligne est déjà dans
   `DEPLOY_KNOWN_HOSTS`. Un client fait à la main (sans clé connue) reçoit une nouvelle
   clé, autorisée sur tous ses serveurs ; elle ne remplace `DEPLOY_SSH_KEY` qu'après
   l'approbation, ses déploiements ne sont jamais coupés en attendant.
2. **`known_hosts`** : leurs clés d'hôte ajoutées à `DEPLOY_KNOWN_HOSTS`.
3. **`production`** puis **`staging`** : « Déménager » (`move.yml` du devkit v0.42) sur
   `main`, suivi jusqu'au bout, puis `DEPLOY_HOST` de l'environnement écrit (jamais
   avant la réussite) et l'instantané du client relu.

Un échec montre son message et le lien GitHub. « Relancer » n'est proposé que si rien n'a
changé pour le client (lu dans les étapes du job GitHub : avant la bascule de l'adresse
pour une prod, avant la suppression de l'ancien staging) ; sinon « À reprendre par un
administrateur », avec la documentation du devkit. Après une prod déménagée, la fiche
rappelle les commandes à lancer sur l'ancien serveur (`server.sh retire`, puis
`standby@forget`), jusqu'à « C'est fait ». Une seule action à la fois par client.

**« Abandonner »** (permission `clients.abandon`, administrateurs seulement) clôt un
déménagement en échec : clé en attente effacée, autres actions de nouveau possibles, rien
d'autre de changé sur les serveurs ni dans GitHub ; la fiche liste ce qui a pu rester à faire à la main,
selon l'étape (`ClientMove::leftovers()`). Chaque nuit, `clients:erase-pending-keys` efface
aussi les clés en attente (`clients` et `client_moves`) auxquelles rien n'a touché depuis
7 jours ; « Relancer » crée alors une nouvelle paire. Dans les deux cas, `SettlePendingKey`
relit d'abord « Autoriser une clé » dans GitHub : réussie, la clé est écrite dans
`DEPLOY_SSH_KEY` avant d'être effacée (sauf si un déménagement plus récent en a posé une
autre) ; pas terminée, illisible, ou écriture en échec : rien n'est effacé, et c'est dit.

## Retirer un client (24 décembre 2026)

« Retirer le client » (permission `clients.retire`, administrateurs seulement), sur la fiche
d'un client, y compris ceux faits avant le Suite Manager et une création arrêtée : une
fenêtre liste ce qui sera effacé, deux cases (sauvegardes, dépôt supprimé ou archivé), le
slug retapé. Le job `RetireClient` (table `client_retirements`) enchaîne, chaque étape
relançable : `retire.yml` du client (devkit 0.44, approbation de la prod ; sauté si rien n'a
jamais été déployé), la clé retirée de tous les serveurs (« Autoriser une clé » en
`revoke`), l'image (sans objet s'il n'y en a pas ; sinon l'App ne peut pas la supprimer : « à faire à la main », avec le lien), le dépôt, puis
les lignes du client ici. La ligne du retrait reste comme trace, listée sous les clients.
« Abandonner » n'est proposé que si « Retirer le client » n'a jamais été lancé : dès son
lancement, le staging part sans approbation, et seul « Relancer » mène à un état connu.

## Scans de failles des clients (23 décembre 2026)

Chaque semaine, l'image de la prod de chaque client est scannée **dans la version déployée**
(instantané du client), pas dans la dernière publiée. `clients:scan` passe chaque heure, en
production seulement : chaque client a son heure de la semaine (UTC), tirée du nom de son
dépôt (`ScanSlot`) ; il est scanné si aucun scan n'a été lancé depuis son dernier créneau, ce
qui rattrape un créneau manqué. 3 lancements par passage, le plus en retard d'abord.

- **Lancer et suivre** : `StartClientScan` lance `scan.yml` du client depuis `main`, puis
  `FollowClientScan` le suit (toutes les 15 s, 1 h au plus). Table `client_scans`, à part de
  `client_runs` : un scan ne bloque ni n'attend aucune action. Refusé : jamais déployé, une
  branche en prod, retrait en cours, scan déjà en cours.
- **Lire le rapport** : `ReadScanReport` télécharge l'artefact `scan-report` (1 Mo au plus,
  lu en mémoire, sans envoyer le jeton GitHub au domaine de téléchargement) et vérifie sa
  structure, le dépôt et la version. Le rapport décide, pas l'exécution GitHub, qui échoue
  exprès sur une faille critique.
- **Verdicts** : aucune faille critique corrigeable, faille critique, scan en échec (pas de
  rapport, rapport invalide, ou « critical » sans aucune faille : l'outil est tombé en panne),
  suivi perdu (annulé, ou jamais terminé). Seules les failles du système comptent ; celles des
  bibliothèques (SuiteCRM) sont affichées à part.
- **Gardés** : les 10 derniers scans par client, et toujours le dernier résultat valable.
  Effacés avec le client (`EraseClientTraces`).
- **Notification push** aux administrateurs actifs abonnés, pour une faille critique absente
  du résultat valable précédent (`NotifyNewVulnerabilities`).
- **Affichage** : colonne « Sécurité » de la liste, onglet « Sécurité » de la fiche, bouton
  « Scanner maintenant » (permission `clients.scan`).

Le scan du lundi de chaque dépôt client reste en place pour l'instant.

## Installer en local (21 décembre 2026)

« Installer en local », sur la fiche d'un client et d'une démo prête (permission `local-install`) : une fenêtre avec les prérequis, la commande Git Bash à copier (`App\Support\LocalInstall`, dans `~/projects`, ou dans le dossier de la variable `SUITECRM_PROJECTS` du PC) et un rappel. Pour un client : clone par `gh`, version déployée en prod, `make app@install DATA=prod` ; pour une démo : le core, `make app@install DATA=demo DEMO=… DEMO_HOST=… DEMO_HOST_KEY=…` (devkit v0.43.0). Rien n'est lancé ni suivi par le Suite Manager : la copie est un workflow GitHub, tracé dans Actions.

## Le menu (17 décembre 2026)

Menu de gauche en groupes repliables (treeview d'AdminLTE). Le groupe de la page en cours
s'ouvre et sa page est en surbrillance ; une entrée n'apparaît qu'avec sa permission, un
groupe sans entrée visible est caché. La version de l'application est dans le pied de page,
à droite.

La cible complète. Les entrées *en italique* ne sont pas encore développées et n'apparaissent
pas : on les ajoutera avec leur écran.

- **Accueil**
- **Projets**
  - Clients
  - Démos
  - Extensions
  - Configuration : onglets « Dépôts GitHub » et « Fusions automatiques »
    (`/configuration/repositories`, `/configuration/auto-merge` ; les anciennes adresses
    `/repositories` et `/auto-merge` y redirigent), et « Compte commercial des démos »
    (`/configuration/sales-account`, 21 décembre 2026 : les variables `SALES_*` et le secret
    `SALES_PASSWORD_HASH` du core se règlent ici, plus à la main dans GitHub)
- **Hébergement**
  - Serveurs
  - Hébergeurs
  - Configuration (24 décembre 2026, voir « Les serveurs de secours »)
  - Surveillance (23 décembre 2026, voir plus bas)
- **Administration**
  - Utilisateurs

## Les droits (24 décembre 2026)

Quatre rôles aux droits fixes, écrits en toutes lettres dans `RoleName::permissions()`. Pas de
groupes d'utilisateurs ni d'écran de réglage : changer un droit, c'est changer cette liste (et
les tests), puis mettre à jour l'application.

| Droit | Administrateur | Support | Commercial | Consultant |
|---|---|---|---|---|
| Voir toutes les démos | oui | oui | oui | oui |
| Démos : créer, mettre à jour, extensions, nouveau mot de passe du prospect, supprimer | oui | oui | oui | non |
| Voir le mot de passe de la boîte aux lettres d'une démo | oui | oui | oui | non |
| Ouvrir la base d'une démo (phpMyAdmin) | oui | oui | non | non |
| Passer une démo en prod, relancer une étape en échec | oui | oui | oui | non |
| Clients : liste et fiches | oui | oui | oui | oui |
| Clients : déployer, staging, extensions, e-mails, copie de secours, déménager, scanner | oui | oui | non | non |
| Retirer un client, abandonner une opération | oui | non | non | non |
| Installer en local | oui | oui | non | non |
| Surveillance et sauvegardes, en lecture | oui | oui | non | oui |
| Configuration : serveurs, hébergeurs, extensions, dépôts GitHub, fusions automatiques, compte commercial, utilisateurs | oui | non | non | non |
| Notifications push des alertes et des failles | oui | non | non | non |

- Une permission ajoutée plus tard va aux **administrateurs seulement**, tant qu'on n'a pas
  choisi : `RolePermissionsTest` compare chaque rôle à sa liste.
- `RouteAccessTest` essaie **chaque adresse avec chaque rôle** ; une adresse nouvelle sans ligne
  dans sa liste fait échouer le test. `RoleDataTest` vérifie ce que les pages envoient : une
  donnée qu'un rôle ne voit pas ne quitte pas le serveur.
- « Actualiser » (clients, surveillance) est une lecture : il suit le droit de voir la page.
- Une notification ne part qu'à une personne qui peut ouvrir la page vers laquelle elle mène.
- Un commercial suit jusqu'au bout le client qu'il passe en prod, sans le droit de déployer.
- `make app@update` remet les droits des comptes existants en accord avec le code
  (`RolesAndPermissionsSeeder`), en local comme en production.

## Surveillance (23 décembre 2026)

**Hébergement › Surveillance** (permission `monitoring.view`) :
l'état des serveurs et des prods, et les alertes en cours. Grafana tourne à part, installé
par le dépôt `server` (`docs/surveillance.md` là-bas) ; le Suite Manager le lit par son
adresse publique, avec un jeton en lecture seule.

- **Lecture** : `php artisan monitoring:refresh`, chaque minute en production seulement ;
  « Actualiser » dans la page, partout. Deux requêtes, enregistrées dans `monitored_servers`,
  `monitored_sites` et `monitoring_alerts` : les pages ne lisent jamais Grafana.
- **Quatre états**, toujours avec une icône et un texte : tout va bien, attention, problème,
  inconnu. Dernière lecture en échec, ou données de plus de 5 minutes : tout est « inconnu ».
- Un serveur est reconnu par son **adresse** (`Server.host`, l'adresse complète et non l'IP),
  un client par son **slug**. Ce que Grafana seul connaît est affiché sans lien.
- Le même voyant est sur la fiche d'un serveur et sur celle d'un client.
- **Notifications** : Grafana appelle `POST /webhooks/grafana` (secret dans l'en-tête
  `Authorization`, 60 appels par minute au plus, traité dans la file d'attente). Les
  administrateurs actifs et abonnés reçoivent une notification push au début d'une alerte
  **critique** et une à la fin, jamais deux fois la même.

### Sauvegardes, en consultation seule

Les serveurs publient l'état de leurs sauvegardes et de leurs copies de secours avec les
mesures de la surveillance (dépôt `server`, `docs/surveillance.md`, « Les sauvegardes »).
Aucun bouton ne lance, ne restaure ni n'efface une sauvegarde.

- **Lecture** : une requête de plus, toutes les 5 minutes, par la même tâche
  `monitoring:refresh`, et par « Actualiser ». Tables `backup_snapshots`, `backup_repositories`,
  `backup_attempts` et `standby_plans`. Un serveur devenu muet garde ses dernières dates 30 jours.
- **Où** : onglet « Sauvegardes » de la fiche d'un client et de celle d'un serveur, colonne
  « Sauvegarde » de la page Surveillance (le voyant le plus grave des deux). Même permission,
  `monitoring.view`. Heures de Paris.
- **Voyants** : à jour ; à venir (prod arrivée depuis moins de 26 heures) ; en retard (nuit :
  plus de 26 heures ; copie : plus de deux fois sa fréquence et 30 minutes) ; absente ; pas de
  copie (`STANDBY=off`, ou prod arrêtée) ; inconnu.
- **Inconnu** : surveillance non configurée, Grafana muet, serveur muet, liste relevée il y a
  plus de 26 heures, ou sauvegarde réussie depuis le relevé de la liste.
- Après un déménagement, les voyants suivent le nouveau serveur ; la liste montre les deux.

### La copie de secours réglable par client (23 décembre 2026)

Dans le même onglet, la carte « Réglage de la copie de secours » (nouvelle permission
`clients.standby`, mêmes rôles que `clients.mail`) :

- **Choisi** : la variable `STANDBY_SETTING` de l'environnement GitHub `production`
  (`StandbySetting`), appliquée par `deploy.yml` du devkit v0.48.0. Lue après l'affichage de la
  page. « Réglage du serveur » écrit `default` : la date de la variable sert de repère.
- **Appliqué** : ce que publie le serveur (`StandbyPlan`), « inconnu » selon les règles des voyants.
- **Entre les deux** (`StandbyChange`) : en attente du prochain déploiement, déployé il y a peu,
  écart, ou serveur qui ne peut pas copier.
- Refusé pendant une action sur la prod, un déménagement ou un retrait. Ne déploie rien.
- Le serveur de secours lui-même se choisit par serveur : voir la section suivante.

## Les serveurs de secours (24 décembre 2026)

**Hébergement › Configuration** (permission `servers.manage`) : quel serveur sert de secours à
quel autre. Une ligne par serveur qui héberge des prods (usage « Production », prod connue, ou
secours déjà choisi).

- **Choisi** : `servers.standby_server_id`, réglé sur cette page seulement ; la fiche d'un serveur
  l'affiche, avec un lien. **Utilisé** : ce que le serveur publie pour ses prods
  (`StandbyPlan::kept_on`, lu par `BackupBoard::standbyUse()`).
- **États** (`StandbyLinkState`) : en place (identiques, et une copie existe) ; à faire sur le
  serveur (ils diffèrent, ou rien n'est encore copié) ; aucun secours ; inconnu (surveillance
  absente ou muette, ou serveur qui ne publie rien).
- Le serveur ne publie pas son `STANDBY_HOST`, mais celui de chaque prod. Celui du serveur est donc
  le secours choisi si une prod y est copiée, sinon le plus utilisé. Les prods copiées ailleurs
  sont les **exceptions**, avec un lien vers leur fiche.
- **Le Suite Manager n'a pas accès aux serveurs** : changer le choix ne fait que l'enregistrer.
  `StandbySetup` remplit les commandes de `docs/secours.md` (dépôt `server`), à lancer à la main.
  Le mot de passe des copies n'y passe jamais.
- Un serveur n'est pas son propre secours ; deux serveurs peuvent se secourir l'un l'autre. Un
  serveur choisi, ou vraiment utilisé, comme secours d'un autre ne peut pas être supprimé.
- La page ne lit que la base, et reste utilisable sans surveillance.

## Hébergeurs et serveurs (17 décembre 2026)

Listes sans onglets. Un serveur n'est plus « retiré » : il est **supprimé**, seulement si rien
n'y est installé (démo, préproduction ou production d'un client, lue dans GitHub ; tant que
GitHub ne répond pas, aucun ne l'est) et s'il n'est le secours d'aucun autre, et sa fiche a un onglet « Installations ».

## Les extensions (18 décembre 2026)

Elles ne sont plus une enum (`DemoExtension`, supprimée) mais la table `extensions`, lue
dans GitHub par `php artisan extensions:sync` : chaque nuit en production (4 h 47), ou
« Synchroniser maintenant » dans **Projets › Extensions** (permission `extensions.manage`).

- Dépôts `suitecrm-ext-*` de l'installation de la GitHub App (sans
  `suitecrm-extension-template`). Pour chacun : `composer.json` (paquet, description, et
  les `…/suitecrm-ext-*` de son `require` comme dépendances), titre du README (nom affiché
  tant qu'il n'a pas été changé ici) et dernière release.
- « Fournie par le core » : `extra.suitecrm.required-extensions` du `composer.json` de
  `suitecrm-core`. Toujours installée, jamais proposée.
- Le nom changé ici, « par défaut » et « active » ne sont jamais écrasés. Une extension qui
  disparaît de GitHub est désactivée et gardée ; si elle revient, on la réactive à la main.
- **Un seul choix d'extensions (21 décembre 2026)** : création d'une démo, « Ajouter des extensions », staging et « Installer des extensions » d'un client passent par `ExtensionPicker.vue`, `ExtensionOptionResource::offered()`, la règle `OfferedExtension` et `Extension::withRequirements()` ; plus de saisie libre pour un client.
- Formulaire de démo : extensions actives, celles « par défaut » cochées d'office. Les
  dépendances sont ajoutées avant l'extension qui en a besoin (démo, « Installer des
  extensions », préproduction).
- Les démos gardent leurs extensions : la migration remplit `demo_extension` depuis
  l'ancienne colonne `demos.extensions`. Les noms de l'enum sont repris (et gardés).
