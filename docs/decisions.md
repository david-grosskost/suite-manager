# Les décisions

Pourquoi la plateforme est faite ainsi. Une entrée par décision : ce qui est choisi, pourquoi, et ce
qui est écarté quand une autre solution a été envisagée.

## La plateforme

### Le Suite Manager pilote GitHub et n'a pas accès aux serveurs

Il lance les workflows qui existent déjà : il les pilote, il ne les remplace pas. Il n'a pas les clés
des serveurs, et tout reste faisable à la main dans GitHub.

### Une personne approuve ce qui touche une prod

Déployer, déménager ou retirer une prod, autoriser une clé : chacun attend une approbation dans
GitHub. Le Suite Manager attend, il n'approuve jamais.

### Une GitHub App, pas un jeton personnel

Ses jetons durent une heure, et les pull requests qu'elle ouvre ou fusionne lancent la CI. Écarté : le
jeton personnel, utilisé au début puis retiré. Une seule chose en demande encore un : supprimer une
image de GHCR, ce que l'App ne peut pas faire.

### Des fusions sans relecture, dans deux cas seulement

Les correctifs de Dependabot (seul le dernier chiffre monte) et les deux premières pull requests d'un
client en création, une fois tous leurs contrôles verts. C'est une exception à la règle « une personne
relit chaque pull request ». Écarté : fusionner aussi les versions mineures et majeures.

### Aucune dérogation à la règle de `main`

Dans les dépôts SuiteCRM, une pull request rouge ne peut pas être fusionnée, même par l'App ou un
administrateur.

### Les dépôts des clients sont publics

Sur un compte GitHub gratuit, un dépôt privé n'a pas de règles de branche. Écarté : des dépôts privés.

### Une clé de déploiement par client, écrite après son autorisation

Elle n'arrive dans le secret `DEPLOY_SSH_KEY` qu'une fois acceptée par les serveurs : le secret les
ouvre toujours, et les déploiements ne sont pas coupés en attendant l'approbation.

### Un client commence en 1.0.0

Sa première version est sa livraison.

### Le serveur de secours se choisit par serveur et se règle à la main

Le Suite Manager enregistre le choix et affiche les commandes, puisqu'il n'a pas accès aux serveurs. Le
mot de passe des copies n'y passe jamais.

## Le Suite Manager

### Des instantanés en base plutôt que lire GitHub à chaque page

La liste et les fiches des clients s'ouvrent vite. Même choix pour Grafana. Écarté : la lecture en
direct, gardée 5 minutes, de la première version.

### Des rôles fixes, écrits dans le code

Changer un droit, c'est changer une liste et ses tests. Écarté : des groupes d'utilisateurs et un écran
de réglage.

### Un workflow à part pour ajouter des extensions à une démo

`add-demo-extensions.yml` ne reçoit que les extensions. Écarté : un mode de la reconfiguration, qui
redonnerait un mot de passe au prospect si une entrée manquait.

### Les extensions en base, lues dans GitHub

Une nouvelle extension apparaît sans modifier le Suite Manager. Écarté : une liste dans le code.

### Le rapport décide du résultat d'un scan

L'exécution GitHub échoue exprès sur une faille critique. Écarté : se fier à sa réussite, qui ne dit pas
si l'outil est tombé en panne ou s'il a trouvé une faille.

### Le logo d'une démo en production seulement

GitHub le télécharge depuis le Suite Manager, et ne peut pas joindre un PC. Écarté : un dépôt
`suite-manager-assets` fait pour les logos.

### Un serveur est vérifié sans s'y connecter

Le Suite Manager ouvre une connexion vers le port 22, sans clé. Limite acceptée : il ne voit pas un
serveur joignable d'ici mais pas depuis GitHub.

### L'image se construit sur le VPS et n'est pas publiée

Il n'y a qu'une installation. Le scan hebdomadaire reconstruit donc l'image avant de la lire.

### MariaDB

La sauvegarde de nuit du dépôt `server` exporte déjà tout conteneur `mariadb`.

### Des tests sur SQLite en mémoire

Pest n'a besoin d'aucun service. Un test d'architecture vérifie que chaque action est `final` avec une
seule méthode, `handle()`.

### Un rafraîchissement régulier des pages, pas de temps réel

Inertia relit la page pendant une action (`usePoll`). Écarté : Reverb.

### FrankenPHP sans Octane

Un seul conteneur sert l'application. Écarté : Octane.

### Une CI à lui

Le Suite Manager recopie du devkit ce qui lui sert : hooks Git, gitleaks, shellcheck, messages de
commit, Dependabot. Écarté : dépendre du devkit.

### Les textes de Vue dans `lang/fr`

laravel-vue-i18n lit les mêmes fichiers que PHP : un texte n'existe qu'une fois.

### Les dépendances dans des volumes Docker en local

`vendor/` et `node_modules/` lus depuis le disque Windows rendaient chaque page lente (6 à 13 s).
