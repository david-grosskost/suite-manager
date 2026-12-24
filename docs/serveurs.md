# Les serveurs

Les serveurs où vivent les démos, les stagings et les prods. Le Suite Manager les connaît, mais n'y
a pas accès : il ne peut ni les installer ni les régler. Ces pages sont réservées aux
[administrateurs](utilisateurs.md#les-droits).

## Ajouter un serveur

1. **Le préparer** : système, SSH, Docker, reverse-proxy, dépôt `server`
   ([server, Reconstruire le serveur](https://github.com/david-grosskost/server/blob/main/docs/reconstruire-le-serveur.md),
   étapes 1 à 8).
2. **L'hébergeur**, s'il est nouveau : **Hébergement › Hébergeurs**.
3. **L'enregistrer** dans **Hébergement › Serveurs** :

   | Champ | À savoir |
   |---|---|
   | Adresse | son nom complet, pas son IP : c'est aussi son nom dans la [surveillance](surveillance.md#relier-un-serveur) |
   | Clé SSH du serveur | la ligne donnée par `ssh-keyscan -t ed25519 <adresse>`, à comparer avec celle du serveur ; les workflows refusent un serveur qui en présente une autre |
   | Usages | démos, préproduction (stagings), production : le serveur n'est proposé que pour ceux cochés |

4. **Choisir son secours**, s'il accueille des prods : [plus bas](#les-serveurs-de-secours).

Rien n'y va tout seul : on y crée des démos, ou on y [déménage un client](clients.md#déménager-un-client).

## Un serveur répond-il ?

Toutes les 5 minutes, le Suite Manager ouvre une connexion vers le port 22 de chaque serveur, sans
s'y connecter, 5 secondes au plus. « Vérifier maintenant », sur la fiche, fait la même mesure.

Un serveur qui ne répond pas ne peut pas recevoir de nouvelle démo, de nouveau client ni de
déménagement. Un serveur jamais mesuré est proposé normalement.

La mesure part du VPS OVH, pas de GitHub : un serveur peut répondre ici et rester injoignable pour
les workflows. Pour un diagnostic, sur le VPS :

```bash
docker exec suite-manager-scheduler php artisan servers:check-reachability
```

Si aucun serveur ne répond, même un serveur allumé, les conteneurs ne sortent plus vers le port 22 :
regarder le [pare-feu](https://github.com/david-grosskost/server/blob/main/docs/pare-feu.md).

## Ce qui est installé, et supprimer un serveur

L'onglet « Installations » d'une fiche liste les démos, les stagings et les prods du serveur. Un
serveur ne se supprime que s'il n'a rien d'installé et n'est le secours d'aucun autre. Tant qu'un
client n'a pas pu être lu dans GitHub, aucun serveur ne se supprime. Supprimer un serveur ici ne
touche pas à la machine.

## Les serveurs de secours

Chaque prod est copiée régulièrement sur un autre serveur, prêt à la reprendre. **Hébergement ›
Configuration** montre, pour chaque serveur qui accueille des prods, le secours **choisi** ici et
celui qu'il **utilise** vraiment, d'après la surveillance.

Choisir **ne change rien sur les serveurs** : il faut lancer à la main les commandes que la page
affiche, sur le serveur indiqué à chaque étape. Elles viennent de
[server, Mise en place](https://github.com/david-grosskost/server/blob/main/docs/secours.md#mise-en-place).

| État | Que faire |
|---|---|
| En place | rien |
| À faire sur le serveur | suivre les étapes affichées. Sans secours choisi, choisir d'abord celui que le serveur utilise déjà |
| Aucun secours | en choisir un : une panne de ce serveur ferait perdre ses prods |
| Inconnu | la surveillance n'est pas installée sur ce serveur, ou ne répond plus ([Surveillance](surveillance.md#dépannage)) |

L'état passe à « En place » après la première copie, au relevé suivant (deux fois par jour). Pour ne
pas attendre : `cd /srv/server && make monitoring@backups FORCE=1` sur le serveur, puis « Actualiser »
dans Surveillance.

Deux serveurs peuvent se secourir l'un l'autre. Un client peut avoir son propre secours
(`STANDBY_HOST` dans le `.env` de son dépôt) : la page le liste comme une exception. Après un
changement, les anciennes copies restent sur l'ancien secours.

**En cas de panne**, la bascule se fait à la main :
[server, Basculer](https://github.com/david-grosskost/server/blob/main/docs/secours.md#basculer).
