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

Deux conséquences, valables aussi en prod :

- **Le logo** : GitHub ne peut pas le télécharger depuis le PC. Le suite-manager le dépose
  dans un dépôt GitHub (API « contents », ex. un dépôt `suite-manager-assets` ou une
  branche dédiée) et passe au workflow son adresse `raw.githubusercontent.com`. Ne pas
  passer par une image publiée dans un commentaire GitHub : elle est ré-encodée en JPEG
  et refusée par SuiteCRM.
- **Vérifier un serveur** : par un petit workflow GitHub (connexion SSH avec la clé de
  déploiement), pas depuis le suite-manager, qui n'a pas les clés.

## Les étapes

1. **Cadrage et maquettes (fait)** : menu toujours à gauche ; tableaux d'AdminLTE pour
   les listes (DataTables seulement si un écran le demande) ; onglets possibles, à voir
   pendant l'implémentation.
2. **Le projet en local (4 à 6 h)** : Laravel 13, Inertia et Vue, AdminLTE 4 en Vue,
   Laratrust, Saloon, Wayfinder, Boost et les fichiers de `.ai/` ; Docker et commandes
   make ; base de données ; contrôles de qualité (lint, analyse statique, tests).
3. **Connexion, rôles et utilisateurs (4 à 6 h)** : pas d'inscription libre ; rôles
   administrateur, développeur, consultant, commercial ; écran de gestion des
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

## À trancher au démarrage

- Base de données : SQLite (le plus simple pour une petite application, une seule
  personne écrit à la fois) ou MariaDB (comme SuiteCRM, déjà sauvegardée par le dépôt
  server).
- Tests : PHPUnit (comme le devkit) ou Pest (skill Boost disponible).
- Style du code : Pint (standard Laravel) ou PHP-CS-Fixer (comme le devkit).
- Analyse statique : Larastan, à quel niveau (le devkit est au niveau max).
- Suivi en direct : rafraîchissement périodique Inertia (le plus simple) ou Laravel Reverb
  (temps réel, un service de plus).
- Où vit le suite-manager sur le VPS (`/srv/suite-manager` ?) et comment le dépôt server
  le sauvegarde et le copie sur Hostinger (aujourd'hui seules les instances SuiteCRM de
  prod le sont).
- CI : ses propres workflows (le devkit est taillé pour SuiteCRM), en gardant les mêmes
  règles (Conventional Commits, gitleaks, release-please, Trivy, règles de protection de
  `main`).
