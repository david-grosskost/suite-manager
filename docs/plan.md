# Plan du chantier 7 : le demo builder

Décidé le 8 décembre 2026. Estimation : 35 à 50 h. Suivi : Notion, « Avancement ».
Maquettes : https://claude.ai/artifact/1qTiS6RUnN1yVqzAQRaHaC

## Le but

Un commercial se connecte, remplit un formulaire (client, logo, prospect, serveur,
extensions) et obtient en une à deux minutes l'adresse de la démo et les identifiants à
transmettre au prospect. Il ne passe jamais par GitHub. Derrière, le suite-manager lance
les workflows GitHub qui existent déjà (voir `docs/contexte.md`) : il les pilote, il ne
les remplace pas.

## D'abord en local

Le suite-manager ne parle qu'à l'API de GitHub : ce sont les workflows qui agissent sur
les serveurs. Il tourne donc entièrement sur le PC de développement, avec le jeton GitHub
dans le `.env` local, et pilote les vraies démos. Le déploiement sur le VPS ne vient
qu'à la fin (étape 8), quand d'autres personnes doivent s'en servir.

Deux conséquences :

- **Le logo** : le workflow le télécharge depuis le suite-manager, à une adresse publique au
  nom aléatoire. GitHub ne peut pas joindre le PC : le logo ne s'ajoute donc qu'en prod
  (décidé le 14 décembre 2026, à la place d'un dépôt `suite-manager-assets`). Il est effacé
  avec la démo.
- **Vérifier un serveur** : par un petit workflow GitHub (connexion SSH avec la clé de
  déploiement), pas depuis le suite-manager, qui n'a pas les clés.

## Les étapes

1. **Cadrage et maquettes (fait)** : menu toujours à gauche ; DataTables pour les
   listes (décidé à l'étape 3 : tri, recherche et pages dans le navigateur) ; onglets possibles, à voir
   pendant l'implémentation.
2. **Le projet en local (4 à 6 h)** : Laravel 13, Inertia et Vue, AdminLTE 4 en Vue,
   Laratrust, Saloon, Wayfinder, Boost et les fichiers de `.ai/` ; Docker et commandes
   make ; base de données ; contrôles de qualité (lint, analyse statique, tests).
3. **Connexion, rôles et utilisateurs (4 à 6 h)** : pas d'inscription libre ; rôles
   administrateur, commercial, consultant, support (tous les droits pour l'instant) ; écran de gestion des
   utilisateurs (liste, création, rôle, désactivation).
4. **Serveurs (3 à 5 h)** : nom, adresse, hébergeur, empreinte SSH, cases démos / staging
   / prods ; le formulaire du commercial ne propose que les serveurs « démos » ; ajouter
   un serveur ne l'installe pas (guide Notion).
5. **Le lien avec GitHub (4 à 6 h)** : lancer un workflow, retrouver son exécution, la
   suivre, lire son résumé ; jeton limité aux dépôts de la plateforme, prêt pour la GitHub
   App de l'entreprise.
6. **Créer une démo (9 à 13 h)** : formulaire, adresse calculée en direct, logo envoyé et
   contrôlé (PNG, JPEG ou GIF, 2 Mo au plus), mot de passe du prospect créé par le
   suite-manager et affiché une seule fois (le workflow ne reçoit que son empreinte),
   suivi en direct. Côté core et devkit (préparé dans le chat ou ici) : nouvelles entrées
   du workflow « Créer une démo » (empreinte du mot de passe du prospect, serveur choisi),
   secrets `OVH_*` dans le core (collés par David).
7. **Suivre et supprimer les démos (3 à 5 h)** : liste, ouvrir, nouveau mot de passe pour
   le prospect, supprimer (nom tapé pour confirmer), démo supprimée ailleurs détectée.
8. **Mise en ligne, essai réel et documentation (6 à 9 h)** : image Docker, CI (contrôles,
   versions avec release-please, scan Trivy), déploiement sur le VPS OVH derrière le
   reverse proxy (`suite-manager.david-grosskost.fr`), sauvegardes et copie de secours
   comme une prod ; essai de bout en bout avec un compte commercial ; page Notion et
   documentation du dépôt.

Si le temps le permet avant la présentation aux collègues (morceau du chantier 9) :
« Passer en prod » depuis le suite-manager (4 à 6 h), puis « Mes clients » en lecture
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
  La copie sur Hostinger se décide à l'étape 8.
- **CI** : ses propres workflows, sans dépendre du devkit ; on en recopie ce qui sert
  (hooks Git, gitleaks, shellcheck, contrôle des messages de commit, Dependabot).
  release-please et Trivy à l'étape 8.
- **Serveur web** : FrankenPHP (sans Octane), derrière le reverse-proxy (Traefik), sans
  port publié. En local : https://suite-manager.dev.localhost, Vite (rechargement à chaud)
  sur https://vite-suite-manager.dev.localhost, Mailpit sur
  https://mail-suite-manager.dev.localhost.
- **Textes dans Vue** : laravel-vue-i18n, qui lit `lang/fr/*.php`.

## GitHub App (16 décembre 2026)

Le suite-manager parle à GitHub au nom de la GitHub App `suite-manager-david-grosskost`
(installée sur le compte david-grosskost, tous les dépôts) au lieu du jeton personnel :
JWT RS256 signé avec la clé de l'App (`firebase/php-jwt`), échangé contre un jeton
d'installation gardé en cache, chiffré, jusqu'à 5 minutes avant son expiration. Il choisit
l'App quand `GITHUB_APP_ID` est renseigné, sinon le jeton personnel. Une fois l'App
vérifiée en prod, une pull request suivante retire le jeton personnel. Pose de la clé sur
le VPS : `docs/production.md`.
