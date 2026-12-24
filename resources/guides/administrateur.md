Ce guide s'adresse à l'**Administrateur** de l'application (service informatique).

L'Administrateur a **tous les droits** de la RH, et il est **le seul** à pouvoir :

- créer et gérer les **comptes** des utilisateurs ;
- donner les **mots de passe provisoires**, aux agents comme aux autres comptes ;
- créer et modifier les **rôles** et décider des droits de chacun ;
- consulter le **journal d'audit** et gérer les **sauvegardes**.

Pour le travail sur les formations (demandes, formations, plan, attestations…), suivez le **guide de la RH** : il est disponible dans **Aide**.

> **Règle de l'INPS** : la RH ne donne plus les accès aux agents. Les mots de passe provisoires sont donnés par le **service informatique**.

## 1. Comment les droits sont organisés

Les **droits** se donnent aux **rôles**, et **chaque compte a un seul rôle**.

| Rôle | Ce qu'il fait |
|---|---|
| **Administrateur** | Tous les droits ; seul à gérer les comptes, les rôles, le journal et les sauvegardes. |
| **RH** | Décide des demandes, gère les formations, les participants, les attestations, le personnel, les rapports et les réglages. Ne gère pas les comptes. |
| **Responsable de structure** | Demande des formations pour sa structure et suit ses agents. |
| **Agent** | Seulement « Mon espace » et sa fiche de profil. |

Un responsable de structure est rattaché à un **service**, ou à **toute une direction** (par exemple un directeur) : il voit alors tous les services de sa direction.

## 2. Créer un compte (RH, responsable de structure…)

Menu **Administration** › **Utilisateurs** › **« Nouveau compte »**.

1. Saisissez le **nom complet** et l'**adresse e-mail** (c'est l'identifiant de connexion).
2. Choisissez le **rôle** (un seul).
3. Choisissez la **direction**, puis le **service**. Pour un directeur, laissez **« — Toute la direction — »** dans Service.
4. Enregistrez. Un **mot de passe provisoire de 6 chiffres** s'affiche : remettez-le à la personne avec son adresse e-mail.

![Comptes utilisateurs](images/aide/administrateur/utilisateurs.png)

À sa première connexion, la personne saisit son e-mail et ces 6 chiffres, puis choisit son propre mot de passe. Le mot de passe provisoire sert **une seule fois**, reste valable **15 jours** et est annulé après **5 essais erronés**. Il reste visible sur la fiche du compte tant qu'il n'a pas servi.

Sur la fiche d'un compte :

- **changer de rôle** : choisissez un autre rôle ; l'ancien est remplacé ;
- **« Nouveau mot de passe provisoire »** : en cas d'oubli. L'ancien ne fonctionne plus et la personne est déconnectée ;
- **« Désactiver le compte »** : la personne est déconnectée aussitôt, son historique est gardé ; **« Réactiver »** pour revenir en arrière ;
- **« Supprimer le compte »** : seulement pour un compte créé par erreur et **jamais utilisé**. Sinon, désactivez-le.

**Garde-fous** : vous ne pouvez ni changer votre propre rôle, ni désactiver votre propre compte. Le **dernier Administrateur actif** est protégé. Pensez à avoir **au moins deux comptes Administrateur**, pour ne jamais être bloqué.

## 3. Donner l'accès aux agents

Menu **Personnel** › bouton **« Accès des agents »**.

1. Filtrez si besoin (service, ou situation **« Pas encore d'accès »**).
2. Cochez les agents.
3. Cliquez sur **« Donner un mot de passe provisoire aux agents cochés »**. Les 6 chiffres s'affichent dans la colonne **« Mot de passe provisoire »**.
4. Remettez à chaque agent **son matricule et ses 6 chiffres** (de vive voix, par message, ou avec **« Imprimer la liste »**).

![Accès des agents : mots de passe provisoires](images/aide/administrateur/acces-agents.png)

L'agent se connecte avec son **matricule** et ces 6 chiffres, puis choisit son mot de passe. La colonne **Situation** montre où en est chacun : pas d'accès, mot de passe provisoire non utilisé, compte activé.

**Un agent a oublié son mot de passe** : sur sa ligne, cliquez sur **« Nouveau mot de passe provisoire »** et remettez-lui les nouveaux chiffres.

Désactiver un agent (dans Personnel) désactive aussi son accès.

## 4. Rôles et droits

Menu **Administration** › **Rôles et droits**.

- La liste montre chaque rôle, son nombre de droits et le nombre de comptes qui l'ont.
- **« Nouveau rôle »** : un nom, une description, puis cochez les droits, rangés par thème. Exemple : un rôle « Assistante RH » qui gère les participants mais ne décide pas des demandes.
- **Modifier** un rôle change **aussitôt** les droits de **tous les comptes** qui l'ont. Vérifiez bien avant d'enregistrer.
- **Supprimer** un rôle : seulement si plus aucun compte ne l'a.
- Les rôles **Administrateur** et **Agent** ne se modifient pas.
- Le tableau **« Qui peut faire quoi »** montre, droit par droit, les rôles qui l'ont.

## 5. Sauvegardes et état technique

Menu **Administration** › **Sauvegardes**.

![Sauvegardes et vérifications](images/aide/administrateur/sauvegardes.png)

- **« Faire une sauvegarde »** : sauvegarde toute la base et les documents déposés. Les 14 dernières sont gardées ; **« Télécharger »** pour en garder une copie **hors du serveur**, régulièrement.
- La liste **« À vérifier »** signale ce qui doit être réglé sur le serveur : sauvegarde récente, mot de passe des sauvegardes, rappels automatiques… Chaque ligne dit quoi faire.
- Les sauvegardes et les rappels automatiques (formations à venir, évaluations…) ne se font **chaque nuit** que si la **tâche planifiée** est installée sur le serveur (`php artisan schedule:run`).

## 6. Journal d'audit

Menu **Administration** › **Journal d'audit** : toutes les actions importantes (connexions, décisions, modifications, suppressions, changements de droits…), avec leur auteur, leur date et leur adresse. Le journal ne peut pas être modifié. Utilisez les filtres pour retrouver une action.

## 7. Réglages de l'application

Ces réglages sont aussi ouverts à la RH :

- **Paramètres** : identité de l'institution (nom, sigle, logo, couleur), règles des attestations, notifications, durées de conservation, stages.
- **Textes et libellés** : textes des documents (attestation, convocation), nom de l'application et noms du menu, libellés des listes de choix. Un champ vidé revient au texte d'origine.
- **Référentiels** : directions, services, domaines, années (une année doit être **ouverte** pour recevoir des demandes). Un élément utilisé ne se supprime pas : décochez **« Actif »**.

**Bibliothèque** : la RH l'alimente (voir le guide de la RH). Trois droits : `bibliotheque.consulter` (tous les rôles), `bibliotheque.gerer` (RH et Administrateur) et `bibliotheque.proposer` (responsable de structure : il propose, la RH publie ou refuse). La taille maximale d'un document se règle dans **Paramètres › Bibliothèque** (50 Mo par défaut) ; pour de gros fichiers, augmentez aussi `upload_max_filesize` et `post_max_size` dans la configuration PHP du serveur. Les fichiers sont dans le dossier privé (`storage/app/private/documents`) et sont inclus dans les sauvegardes : surveillez l'espace disque.

## 8. Mettre à jour l'application sur le serveur

Après une nouvelle version (dans le dossier de l'application, sur le serveur) :

1. faites une **sauvegarde** (partie 5) ;
2. récupérez la nouvelle version (`git pull`) ;
3. `composer install --no-dev` si de nouveaux paquets PHP sont annoncés, `npm install` si de nouveaux outils sont annoncés ;
4. `php artisan migrate --force` ;
5. `npm run build` ;
6. `php artisan optimize:clear`.

Après toute modification du fichier `.env` (par exemple `PASSWORD_MIN_LENGTH=8`), lancez `php artisan optimize:clear`.

## 9. Modifier les guides de l'Aide

Chaque guide est un simple fichier texte, dans le dossier `resources/guides` : `agent.md`, `responsable.md`, `rh.md`, `administrateur.md`. Pour corriger une phrase, modifiez le fichier : aucun code à changer. Les captures d'écran sont dans `public/images/aide`.

## 10. En cas de problème

| Problème | Que faire |
|---|---|
| Une personne ne peut pas se connecter | Vérifiez que son compte est **actif**, puis donnez-lui un **nouveau mot de passe provisoire**. |
| « Trop de tentatives » | Attendre une minute. Après 5 erreurs, le mot de passe provisoire est annulé : en donner un nouveau. |
| Le dernier Administrateur ne peut pas être désactivé | C'est voulu : créez d'abord un autre compte Administrateur. |
| Les e-mails ne partent pas | La messagerie n'est pas configurée dans le `.env` du serveur. Les notifications dans l'application fonctionnent quand même. |
| Les rappels automatiques ne sont pas envoyés | La tâche planifiée n'est pas installée sur le serveur : voir **Sauvegardes** › « À vérifier ». |
| Une page sans mise en forme sur un vieil appareil | Navigateur trop ancien : le mettre à jour, ou utiliser un autre appareil. |
