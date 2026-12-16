# La plateforme SuiteCRM autour du suite-manager

État au 8 décembre 2026 (fin du chantier 6). Détail complet : Notion, « VPS pour les nuls ».

## Les dépôts (GitHub, david-grosskost/…)

| Dépôt | Rôle |
|---|---|
| `suitecrm-core` | image SuiteCRM de base (français, scripts) ; ses workflows créent et suppriment les démos ; démo permanente `demo-core` |
| `suitecrm-devkit` | workflows réutilisables (deploy, promote, staging…), commandes make, fichiers d'instance |
| `suitecrm-ext-*` | les extensions (paquets Composer installés par le Chargeur de module) |
| `suitecrm-client-template` | modèle des dépôts clients (`make client@init`) |
| `suitecrm-client-<client>` | la prod d'un client (Cyclo Simon, LudoGeek) : image, extensions, workflows Deploy, Passer en prod, Staging, Copie pour le support |
| `server` | administration des serveurs : sauvegardes, copies de secours, bascule |
| `reverse-proxy` | Traefik et CrowdSec, commun au local et aux serveurs |

## Les serveurs

| Serveur | Adresse | Accueille aujourd'hui |
|---|---|---|
| vps-ovh | `vps-ovh.david-grosskost.fr` | suite-manager, démos (`demo-core`…), prod LudoGeek, stagings ; secours de Hostinger ; l'adresse générique `*` du domaine pointe ici |
| vps-hostinger | `vps-hostinger.david-grosskost.fr` | prod Cyclo Simon ; secours d'OVH |

Une démo sur un autre serveur qu'OVH a besoin de son entrée DNS : le déploiement la crée
par l'API OVH si les secrets `OVH_*` sont présents (à ajouter au core avant la première démo hors d'OVH).

## Créer une démo aujourd'hui

`suitecrm-core`, workflow `.github/workflows/create-demo.yml` (« Créer une démo »),
lancé à la main (`workflow_dispatch`, sur `main` = dernière version, ou sur un tag) :

| Entrée | Contenu |
|---|---|
| `client` | nom du client, ex. « Cyclo Simon » → `demo-cyclo-simon.david-grosskost.fr` |
| `extensions` | noms séparés par des espaces (`custom-theme pwa`), vide : aucune de plus |
| `prospect_first_name`, `prospect_last_name`, `prospect_email` | le prospect |
| `logo_url` | adresse https du logo (PNG, JPEG ou GIF, 2 Mo au plus), vide : aucun |
| `demo_data` | charger les données de démo (booléen) |
| `count` | comptes générés en plus, de 0 à 1500 |

Il déploie la démo (environnement GitHub `demo`), installe les extensions, crée le compte
du commercial (secret `SALES_PASSWORD_HASH`, variables `SALES_*`) et celui du prospect
avec un mot de passe à usage unique, pose le logo, charge les données. Relancé pour le
même client, il ne casse rien. Le suite-manager envoie aussi le serveur
choisi et l'empreinte du mot de passe du prospect (entrées `server_host`, `server_host_key` et
`prospect_password_hash`, core 0.32.0) : lui seul affiche ce mot de passe, une fois.

`delete-demo.yml` (« Supprimer une démo ») : entrées `client` et `confirm` (le nom de la
démo, `demo-…`, pour confirmer). Refuse `demo-core` et toute prod.

## Les extensions proposées au commercial

Toujours installées (pas de case) : `upstream-fixes` (correctifs de SuiteCRM),
`french-locale` (traduction et réglages français).

| Paquet | Libellé proposé |
|---|---|
| `custom-theme` | Thème du client (menu vertical, couleurs, logo) |
| `french-company-fields` | Entreprise française (SIRET, NAF, forme juridique) |
| `french-company-validation` | Contrôle SIRET et NAF (dépend de la précédente) |
| `opportunity-reminders` | Relance des affaires |
| `french-currency-format` | Montants à la française |
| `pwa` | Application mobile |
| `login-background` | Fond de connexion |

## Rôles et règles de la plateforme

- Les commerciaux n'ont pas de compte GitHub : tout passe par le suite-manager.
- Une prod de client n'est jamais déployée, restaurée ou supprimée sans l'accord explicite
  de David ; les déploiements en prod gardent l'approbation d'une personne dans GitHub.
- Le suite-manager agit sur GitHub par sa GitHub App (`suite-manager-david-grosskost`,
  installée sur le compte david-grosskost, tous les dépôts) : Actions, Administration,
  Contents, Deployments, Environments, Pull requests, Secrets, Variables et Workflows en
  écriture ; Checks et Metadata en lecture. Plus de jeton personnel.
- Le workflow de version des dépôts SuiteCRM (`release.yml`, devkit 0.39) agit aussi par
  l'App : il lit dans chaque dépôt la variable `SUITE_MANAGER_APP_CLIENT_ID` et le secret
  `SUITE_MANAGER_APP_PRIVATE_KEY`, que le suite-manager pose lui-même chaque nuit dans tous
  les dépôts `suitecrm-*` (voir `docs/production.md`).
- Les correctifs de Dependabot (devkit ou extension, seul le dernier chiffre de la version
  monte) sont fusionnés par le suite-manager, au nom de l'App, dès que tous leurs contrôles
  sont passés ; les autres montées attendent une relecture. La règle de `main` n'a pas de
  dérogation : une PR rouge ne peut pas être fusionnée.
- Le phpMyAdmin d'une démo (`https://db-<adresse>`) s'ouvre depuis le suite-manager
  (bouton « Ouvrir la base », administrateurs et support) par un lien signé : le
  suite-manager garde la clé privée, chaque instance reçoit la clé publique
  (`SUITE_MANAGER_PUBLIC_KEY` → `PHPMYADMIN_SIGNON_KEY`) à son déploiement. Les identifiants
  de la base ne quittent pas le serveur de la démo.
- La boîte des e-mails d'une démo (Mailpit, `https://mail-<adresse>`, identifiant `demo`)
  reçoit tous les e-mails de SuiteCRM. Le suite-manager choisit son mot de passe, le garde
  chiffré et n'envoie au workflow que son empreinte bcrypt (`mailpit_password_hash`) ; la
  fiche de la démo le redonne au commercial et au prospect. Les e-mails eux-mêmes ne sont
  lus que dans Mailpit.
- Plus tard (chantier 9) : rôles par client, « Passer en
  prod », « Mes clients », sauvegardes, supervision, catalogue d'extensions avec Satis,
  tickets dans Wrike.
