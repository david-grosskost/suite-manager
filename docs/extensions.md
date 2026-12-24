# Les extensions

**Projets › Extensions** (administrateurs) est le catalogue proposé pour les démos et les clients. Il
se lit dans GitHub : on n'y ajoute rien à la main.

## D'où vient le catalogue

Le Suite Manager lit tous les dépôts `suitecrm-ext-*`, sauf le modèle, chaque nuit à 4 h 47 et par
« Synchroniser maintenant ».

| Information | D'où elle vient |
|---|---|
| Nom affiché | le titre du README, tant qu'on ne l'a pas changé ici |
| Description, extensions dont elle a besoin | son `composer.json` |
| Version | sa dernière release |
| Fournie par le core | `extra.suitecrm.required-extensions` du `composer.json` de `suitecrm-core` : toujours installée, jamais proposée |

## Ce qui se règle ici

- **Le nom affiché.**
- **Par défaut** : déjà cochée dans le formulaire d'une nouvelle démo.
- **Active** : proposée, ou non.

La synchronisation n'écrase jamais ces trois réglages. Une extension disparue de GitHub est
désactivée et gardée ; si elle revient, la réactiver à la main.

## Rendre une nouvelle extension disponible

1. La créer et publier sa première version
   ([devkit, Extensions](https://github.com/david-grosskost/suitecrm-devkit/blob/main/docs/extensions.md)).
2. L'ajouter à l'image du core, puis publier une version du core
   ([suitecrm-core, Extensions](https://github.com/david-grosskost/suitecrm-core#extensions)). **Sans
   cela, l'installer échoue** : une démo ne contient que les extensions de son image.
3. « Synchroniser maintenant », puis vérifier son nom et « Par défaut ».

Les démos déjà créées la reçoivent après une [mise à jour](demos.md#mettre-une-démo-à-jour).

Choisir une extension coche aussi celles dont elle a besoin.
