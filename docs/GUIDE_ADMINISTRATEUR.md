# Guide administrateur

## 1. Premier démarrage

### Organisation retenue : droits → rôles → utilisateurs (11/11/2026)

Les **droits** se donnent aux **rôles**, et chaque **compte a un seul rôle**. Rôles de départ :

| Rôle | Ce qu'il fait |
|---|---|
| **Administrateur** (ancien nom : DSI) | A tous les droits. **Seul** à créer et gérer les comptes et à créer et modifier les rôles ; supervise le journal et les sauvegardes. Ne se modifie pas |
| **RH** | Reçoit et décide des demandes, programme les formations, gère les participants, les convocations, les attestations, le personnel, les rapports et les paramètres. **Ne gère pas les comptes** |
| **Responsable de structure** | Déclare et suit les demandes de formation de son service (service obligatoire) |
| **Agent** | « Mon espace » des agents ; attribué depuis Personnel › Accès des agents. Ne se modifie pas |

L'administrateur crée d'autres rôles au besoin (Administration → Rôles et droits). Le premier compte Administrateur se crée en console :
`php artisan inps:creer-admin`. L'administrateur peut donner le rôle Administrateur à un autre compte ; le dernier compte Administrateur actif ne peut être
ni désactivé ni privé de son rôle. « Gérer les comptes utilisateurs » et « Gérer les rôles et décider des droits de chacun »
sont réservés au rôle Administrateur : ils ne se cochent dans aucun autre rôle.
(Historique : jusqu'au 11/11/2026, des « profils » regroupaient plusieurs rôles et des droits pouvaient être personnalisés
compte par compte ; la mise à jour a converti ces cas en rôles, sans rien changer aux droits de chacun. Les anciens rôles
non attribués — administrateur technique, administrateur fonctionnel, autorité de validation, auditeur — ont été supprimés.)

### Étapes

1. `php artisan migrate --seed --force` : crée les tables, les permissions, les rôles de départ, les nomenclatures et paramètres par défaut.
   Aucun compte n'est créé.
2. `php artisan inps:creer-admin` : crée le **compte Administrateur** (e-mail, nom, mot de passe saisi deux fois de façon masquée et
   contrôlé par la politique).
3. Se connecter avec ce compte : identité institutionnelle, référentiels (directions, services, années), import du personnel.
4. Créer les comptes (*Administration › Utilisateurs*) : la RH avec le rôle « RH » ; les responsables de structure avec le
   rôle « Responsable de structure » **et leur service**.
## 2. Comptes utilisateurs (permission « Gérer les comptes »)

Administration → Utilisateurs.

- **Créer** : nom, e-mail, **rôle** (un seul), direction puis service (deux listes : la direction choisie limite les services
  proposés ; au moins la direction est obligatoire si le rôle contient un droit « de son service », comme Responsable de structure).
  Un **mot de passe provisoire de 6 chiffres** est affiché (et reste visible sur la fiche tant qu'il n'a pas servi) ; à sa
  première connexion, la personne choisit son propre mot de passe.
- **Compte de direction** (26/11/2026) : choisir la direction et laisser « — Toute la direction — » dans Service (par exemple
  pour un directeur). Le compte voit alors les agents, les demandes et les formations de **tous les services de la direction**,
  fait des demandes pour toute la direction ou pour l'un de ses services, et reçoit les convocations des agents de la direction.
  Un compte rattaché à un service garde la règle habituelle (son service seulement).
- **Demande de toute une direction** (26/11/2026) : dans « Nouvelle demande », la RH choisit la direction puis laisse
  « — Toute la direction — » ; un compte de direction fait de même pour sa direction. Un responsable de service ne demande
  que pour son service.
- **Changer de rôle** : choisir un autre rôle dans la fiche ; l'ancien est remplacé (toujours un seul rôle).
- **Nouveau mot de passe provisoire** : en cas d'oubli lorsque la messagerie n'est pas configurée. L'ancien mot de passe ne
  fonctionne plus et les sessions de l'utilisateur sont fermées.
- **Désactiver** : l'utilisateur est déconnecté immédiatement ; son historique est conservé.
- **Supprimer le compte** : seulement pour un compte créé par erreur et **jamais utilisé** (aucune connexion, aucune demande) ;
  la suppression est définitive et journalisée. Sinon, désactiver.
- Garde-fous : on ne modifie pas son propre rôle ; on ne désactive ni ne supprime son propre compte ; le dernier compte Administrateur
  actif est protégé ; le rôle Administrateur ne s'attribue ou ne se retire que par un administrateur.
- **Un besoin particulier** (par exemple une assistante RH) : créer un rôle sur mesure dans Rôles et droits, puis l'attribuer.
- **Formations diplômantes (2.5.0)** : droit « Enregistrer et suivre les formations diplômantes des agents »
  (`diplomantes.gerer`), donné au rôle RH ; il peut être coché dans un autre rôle.
- **Nom du rôle (2.5.0)** : « Chef de service » devient « Responsable de structure » (même code technique `chef_service`).
- **Années (Référentiels, 2.5.0)** : seulement l'année et « Demandes ouvertes » (case décochée = l'année n'est plus
  proposée dans les demandes).
- **Sauvegardes** : laisser `BACKUP_PATH` vide (ou supprimer la ligne) range les sauvegardes dans
  `storage/app/sauvegardes`. Après toute modification du `.env`, lancer `php artisan optimize`.
- **Première connexion, pour tous (29/11/2026)** : une seule méthode, le **mot de passe provisoire de 6 chiffres**
  (exemple : 482 913). La personne le saisit **sur la page de connexion habituelle** avec son identifiant (matricule pour un
  agent, e-mail pour les autres comptes) ; l'application lui fait aussitôt choisir son mot de passe, sans demander l'ancien.
  Un mot de passe provisoire sert une fois, reste valable 15 jours et est annulé après 5 essais erronés. Il est chiffré en base,
  n'apparaît jamais dans le journal, et reste affiché à l'administrateur tant qu'il n'a pas servi. La page « Activer mon compte »
  de la version 2.4.0 n'existe plus (son ancienne adresse renvoie à la connexion) ; les codes déjà distribués restent valables
  et se saisissent maintenant comme mot de passe.
- **Comptes des agents** : **Personnel › Accès des agents** (droit « Gérer les comptes »). Cocher les agents, puis **« Donner
  un mot de passe provisoire aux agents cochés »** : il s'affiche dans la colonne « Mot de passe provisoire ». Recliquer ne le
  change pas. « Imprimer la liste » donne une ligne par agent selon les filtres. Mot de passe oublié ou provisoire perdu :
  **« Nouveau mot de passe provisoire »** (sur la ligne de l'agent ou sa fiche) ; le mot de passe actuel reste valable jusqu'à
  l'utilisation du nouveau. Désactiver un agent désactive son accès. Dépannage depuis le serveur :
  `php artisan inps:code-agent MATRICULE` affiche un nouveau mot de passe provisoire.
- Toutes les opérations sont journalisées.

## 3. Rôles et droits (11/11/2026, réservé à l'administrateur)

Administration → Rôles et droits.

- La liste des rôles : description, nombre de droits, nombre de comptes actifs (cliquer pour voir les comptes).
- **Nouveau rôle** : un nom, une description, puis cocher les droits, rangés par thème. Le rôle est ensuite proposé dans la
  fiche des comptes.
- **Modifier** : cocher ou décocher des droits ; **tous les comptes qui ont ce rôle reçoivent aussitôt les nouveaux droits**.
- **Supprimer** : seulement si plus aucun compte n'a ce rôle (changer d'abord le rôle de ces comptes).
- Les rôles **Administrateur** (tous les droits) et **Agent** ne se modifient ni ne se suppriment.
- Le tableau « Qui peut faire quoi » montre, droit par droit, les rôles qui l'ont.
- Toute création, modification ou suppression de rôle est enregistrée dans le journal.
Les codes techniques des permissions (`besoins.instruire`, `actions.gerer`…) sont inchangés.

## 4. Paramètres (permission « Gérer les référentiels et paramètres »)

Administration → Paramètres. Les paramètres marqués **« À valider par l'INPS »** ont des valeurs provisoires.

| Groupe | Exemples |
|---|---|
| Identité | Nom, sigle, intitulé de la direction, adresse, téléphone, couleur de l'interface, logo officiel (PNG/JPG, déposé par l'INPS), qualité du signataire des attestations |
| Notifications | E-mail activé/désactivé, délai du rappel des formations à venir, dates du rappel de bilan annuel et du rappel des formations diplômantes |
| Exports | Mention de pied de page, taille maximale des documents |
| Conservation | Durées de conservation **à fixer** (aucune purge automatique n'est réalisée) |

Aucun logo officiel n'est fourni : tant qu'aucun logo n'est déposé, un pictogramme textuel (sigle) est affiché ; hors production,
les documents portent la mention « document non officiel ».

### Logo et photographie de la page de connexion

Deux moyens, au choix :

1. **Depuis l'application** — Paramètres → Identité : « Logo officiel » (PNG/JPG, 1 Mo max.) et « Photographie du siège »
   (JPG/PNG/WebP, au moins 1200 × 700 px, 6 Mo max.). Les fichiers sont conservés dans le stockage privé et inclus dans les sauvegardes.
2. **Par le serveur** — copier les fichiers dans `public/images/institution/` sous les noms `logo.svg` (ou `logo.png`, `logo.jpg`)
   et `siege.jpg` (ou `siege.webp`, `siege.png`). Voir `public/images/institution/LISEZMOI.txt`.

Le fichier déposé dans l'application est prioritaire. N'utiliser que des fichiers officiels fournis ou validés par la Direction
de la communication de l'INPS : pas de logo redessiné, pas de photographie d'un autre bâtiment. Recommandations pour la photographie :
format paysage, 1600 px de large ou plus, façade lisible, sans personne identifiable. Sans photographie, la page de connexion affiche
un aplat bleu institutionnel et une trame architecturale abstraite.

La couleur de l'interface (par défaut #003B73) se modifie dans le même groupe ; une valeur invalide est ignorée.

## 4 b. Textes et libellés (11/11/2026, permission « Gérer les référentiels et paramètres »)

Administration › Textes et libellés permet de changer des textes **sans toucher au code** :

- **Textes des documents** (attestation, convocation) : titres, texte principal, phrase de fin. Les mots entre accolades
  sont des repères remplacés par les vraies informations (`{agent}`, `{formation}`, `{periode}`…). Ce qui est entre
  crochets `[ ]` n'apparaît que si l'information existe : `[ à {lieu}]` donne « à Bamako » ou disparaît.
- **Menu** : nom de l'application, rubriques et entrées du menu de gauche (les titres dans les pages ne changent pas).
- **Listes de choix** : texte de chaque choix (parties A/B du plan, gravité, solutions essayées, modalité, niveau, mode et
  prise en charge des formations diplômantes). Le nombre de choix et leurs codes ne changent pas : les règles restent valables.

Un champ vidé revient au texte d'origine. Chaque enregistrement est inscrit au journal (« Textes et libellés modifiés »).
Les règles de fonctionnement (validations, calculs, droits) restent dans le code, volontairement.

## 4 c. Aide : guides d'utilisation (14/12/2026)

L'entrée **Aide** (en bas du menu, et sous le nom de l'utilisateur) affiche le guide de son profil : agent, responsable
de structure, RH, administrateur. La RH et l'administrateur voient tous les guides. Chaque guide peut être imprimé
(bouton « Imprimer / PDF »).

- Chaque guide est un **fichier texte** au format Markdown : `resources/guides/agent.md`, `responsable.md`, `rh.md`,
  `administrateur.md`. Pour corriger une phrase, on modifie ce fichier : aucun code à changer.
- Les captures d'écran sont dans `public/images/aide/<guide>/` et s'insèrent par `![texte](images/aide/agent/connexion.png)`.
- Un guide dont le fichier n'existe pas n'est pas proposé. Les quatre guides sont écrits (14/12/2026).
- Le libellé « Aide » se change dans **Textes et libellés** › Menu.

## 5. Référentiels

**Structure de l'INPS (1.6.1).** Les directions et services peuvent être créés en une fois : Personnel › Importations ›
« Structure de l'INPS (directions et services) », avec un fichier dont la feuille ouverte contient les colonnes
`direction_code`, `direction_nom`, `service_code`, `service_nom` (une ligne par service ; les divisions sont des services,
nommées « Service … › Division … »). Après l'aperçu, « Confirmer » crée ce qui manque ; une direction ou un service déjà présent
(même code) n'est ni renommé ni modifié. Le fichier « structure-inps-organisee.xlsx » remis le 22/10/2026 suit ce format :
vérifier d'abord les lignes en jaune (codes proposés, divisions déduites des fonctions).


Administration → Référentiels : directions, services (rattachés à une direction), domaines, années de référence (ouverte/clôturée,
date limite de recensement, date de clôture), statuts professionnels et catégories de documents.
Les éléments ne se suppriment pas : décocher « Actif » pour les retirer des listes sans altérer l'historique.

Une année doit être **ouverte** pour que les services puissent y déclarer des besoins ; une année clôturée refuse les nouvelles soumissions.

**Supprimer un élément (2.1.0)** : le bouton « Supprimer » n'apparaît que pour un élément utilisé nulle part (créé par
erreur, doublon). Sinon, la ligne indique où il est utilisé (« Utilisé : 12 agent(s), 3 demande(s) ») et il se désactive
en décochant « Actif ». Les utilisations sont lues dans la structure de la base (toutes les tables qui y font référence) ;
pour une année, ce sont les demandes, formations et plans de cette année. Chaque suppression est journalisée.

## 6. Plan de formation (triennal, 11/11/2026)

Le plan de formation couvre **toujours 3 ans** (2025-2027, 2028-2030…), comme le fichier Excel de l'INPS. Menu « Plan de
formation », géré avec la permission « Créer, modifier, terminer et annuler les formations ».

- **Vue 3 ans** : les actions en deux parties (A — formateurs internes, B — cabinets privés), avec pour chaque année l'effectif,
  la période, le lieu et le budget ; totaux par partie, par année et total général.
- **Budget obligatoire** : soit « coût par agent × effectif » (ex. 600 000 FCFA par agent), soit un montant fixe par année.
  Une action sans budget est signalée « À compléter ».
- **Validation une seule fois pour les 3 ans** : bouton « Valider le plan », refusé tant qu'une action n'a pas de budget.
  Une action ajoutée après validation est signalée « Ajoutée après validation ».
- **Vue d'une année** (onglets 2025, 2026…) : « Programmer » fixe dates et heures et crée la formation.
- **Import du fichier INPS** : Vue 3 ans → « Importer le plan depuis Excel » → aperçu (rien n'est enregistré) → « Importer ».
  Les formules du fichier ne sont jamais exécutées : `=E6*600000` est lu comme « 600 000 par agent ». Les thèmes sans
  effectif ni budget sont importés « budget à compléter ».
- **Export** : Excel dans la présentation INPS (budgets en formules, totaux en SOMME) et PDF.
- Une demande acceptée s'inscrit au plan depuis sa fiche : « Accepter et inscrire au plan » (partie, année, budget).

Reprise : la migration `2026_11_11_003100_plan_triennal` rattache chaque ancien plan annuel à son cycle de 3 ans ; chaque
ancienne ligne devient une action (A si interne, sinon B) avec un budget à compléter.

Historique : décision INPS du 21/10/2026 : pour simplifier, le plan annuel et ses circuits de validation ont été retirés. Une demande acceptée
est directement organisée en formation par la RH. Les menus « Plans annuels » et « Circuits de validation » n'existent plus.
Les tables de cet ancien plan (`plans_formation`, `plan_versions`, `plan_actions`, `circuits_validation`, `etapes_validation`),
conservées sans usage jusque-là, sont supprimées en version 2.7.0 après archivage de leur contenu ; voir `docs/BASE_DE_DONNEES.md`.

## 6 b. Évaluations (1.9.0)

Deux droits : **« evaluations.gerer »** (profil RH : indiquer en fin de formation qui a compris, suivre toutes les
évaluations) et **« evaluations.froid »** (profil Responsable de structure : indiquer 3 à 6 mois après si ses agents appliquent
ce qu'ils ont appris). Les deux évaluations suivent le même modèle depuis la 2.2.0 : Oui / En partie / Non.
Le rappel « Évaluation de la mise en pratique » est émis par la tâche quotidienne `php artisan inps:echeances`
(une fois par formation et par service) ; un service sans responsable de structure actif renvoie le rappel à la RH.
Le délai par défaut (6 mois) est à confirmer (`DECISIONS_A_VALIDER.md`, ligne 10 b).

## 6 c. Stages (11/11/2026, permission « Gérer les stages »)

Menu « Stages » (service SFPPS de la DRH). Un stagiaire n'est pas un agent : ses informations sont sur la fiche du stage.

1. **Nouvelle demande de stage** : stagiaire (nom, téléphone, niveau, filière, école), type de stage, date de la demande.
   Les structures d'accueil (direction, service ou autre structure, dates, encadreur) peuvent être ajoutées tout de suite ou plus tard.
2. **Accepter** (il faut au moins une structure d'accueil) ou **Refuser** (avec un motif). Un stage accepté peut être
   **annulé** (désistement) tant que l'attestation n'est pas délivrée ; une demande refusée ou un stage annulé peut être **rouvert**.
3. **Programme de stage (PDF)** au modèle de la DRH : durée, structures, répartition, deux signataires, ampliations, note sur le rapport.
4. **Rapport déposé** : date de dépôt. Le rapport est attendu au plus tard N jours après la fin (Paramètres › Stages, 30 par défaut) ;
   au-delà, le stage passe en « Rapport en retard ». Le rapport lui-même peut être joint dans « Documents ».
5. **Évaluation** : la RH reporte la fiche papier de l'encadreur (12 critères notés sur 5, par demi-point). Sous-totaux sur 20 et
   total sur 60 calculés ; appréciation proposée d'après le total (48 et plus : Très satisfaisant ; 36 : Satisfaisant ; 30 : Passable ;
   moins : Insuffisant), modifiable. **Fiche d'évaluation (PDF)** : vierge pour l'encadreur, ou remplie.
6. **Attestation de stage** : délivrée seulement quand le rapport est déposé (référence ATS-AAAA-NNNN), imprimée au modèle INPS.

Réglages : Paramètres › Stages (nom du service, contacts en bas des documents, délai du rapport, titres et noms des deux signataires,
ampliations) ; Textes et libellés (note « NB » du programme, texte de l'attestation de stage, types de stage, appréciations).
La liste se filtre par étape (demande reçue, à venir, en cours, rapport attendu, en retard, déposé, attestation délivrée) et s'exporte en Excel.

### Immersion des agents (27/11/2026)

L'immersion fait découvrir l'Institut à un agent de l'INPS (par exemple une nouvelle recrue), par une rotation dans plusieurs
structures. Elle se gère dans le menu « Stages », bouton **« Nouvelle immersion »**.

1. Cocher **un ou plusieurs agents** (les recrues d'une même promotion peuvent être programmées ensemble), puis indiquer **une
   seule fois** la rotation : structures, dates, encadreurs. Une immersion est créée **pour chaque agent** (référence
   IMM-AAAA-NNNN), directement **programmée** : il n'y a ni demande à accepter ni refus. Nom, téléphone et e-mail sont repris
   de la fiche de l'agent. Chaque immersion se modifie ensuite séparément (l'agent, lui, ne change pas).
2. **Programme d'immersion (PDF)**, avec les mêmes signataires et ampliations que les stages.
3. Le **rapport** et l'**évaluation** (fiche sur 60) sont **facultatifs**. Après la date de fin, l'immersion passe en
   « Immersion terminée » ; elle n'est jamais « en retard ».
4. **Attestation de fin d'immersion** (référence AFI-AAAA-NNNN ; ATI pour celles délivrées avant le 29/11/2026) : délivrable dès la fin de l'immersion, sans rapport.
5. L'immersion apparaît sur la **fiche de l'agent** (section « Immersions ») et dans **« Mon espace »** de l'agent (dates,
   structures, encadreurs ; l'évaluation n'y est pas affichée).
6. Une immersion annulée peut être **reprogrammée** ; une immersion saisie par erreur se supprime tant qu'aucun rapport,
   évaluation ou attestation n'est enregistré.

Textes modifiables dans *Textes et libellés* : titre et note du programme d'immersion, titre, texte et phrase de fin de
l'attestation de fin d'immersion.

## 7. Journal d'audit (permission « Consulter le journal d'audit »)

Administration → Journal d'audit. Chaque ligne indique **la date, qui, et ce qui s'est passé** en français (par exemple
« Demande acceptée — BES-2026-0003 : Envoyée → Acceptée »), avec un lien « Voir » vers l'élément s'il existe encore.
Filtres : **type** (connexions, demandes, formations, attestations, personnel, comptes, administration), **personne**, **période**
et recherche dans le texte. Le code technique, l'adresse IP et le contexte sont dans « Détails », replié. Export Excel (lui-même journalisé).
Le journal ne contient ni mot de passe ni jeton ; les échecs de connexion enregistrent une empreinte de l'identifiant, pas l'e-mail.
Il reste protégé contre la modification et la suppression (application et déclencheurs MySQL).

## 8. Sauvegardes (permission « Superviser l'état technique »)

Administration → Sauvegardes :
- bouton **« Faire une sauvegarde »** (base complète + documents déposés) ;
- voyant **« Tout va bien / À vérifier »** : sauvegarde de moins de 2 jours, sauvegardes protégées par mot de passe (`BACKUP_PASSWORD`),
  journal protégé, rappels automatiques actifs (tâche planifiée), et en production mode débogage désactivé ;
- **liste des sauvegardes** avec « Télécharger » (seuls les fichiers de la liste sont téléchargeables ; chaque téléchargement est journalisé) ;
- « Informations techniques (pour l'informaticien) », replié : environnement, sessions, e-mail, versions, derniers envois d'e-mails.
La **restauration** reste une opération de l'informaticien (`php artisan inps:restaurer`, voir `docs/SAUVEGARDE_RESTAURATION.md`).
Sur Laragon, si la sauvegarde échoue faute de `mysqldump`, renseigner `MYSQLDUMP_PATH` dans `.env` (chemin complet de `mysqldump.exe`).
En ligne de commande : `php artisan inps:sante`.

## 8 b. Suppression des erreurs de saisie et corbeille

| Élément | Supprimable quand | Sinon | Après suppression |
|---|---|---|---|
| Demande | Par son auteur tant que la RH n'a pas décidé ; par la RH tant qu'aucune formation n'est programmée | — | Corbeille (restaurable) |
| Formation | Non terminée et sans attestation (ni issue de l'import de l'historique) | Annuler la formation | Corbeille ; participants retirés ; la demande d'origine redevient « Envoyée » |
| Agent | Jamais inscrit, cité dans aucune demande, sans compte ni rôle de formateur | Désactiver | Définitive |
| Compte | Jamais utilisé | Désactiver | Définitive |

Dans les listes Demandes, Formations et Personnel, des **cases à cocher** et « Supprimer la sélection » traitent plusieurs lignes ;
celles qui ne peuvent pas être supprimées sont listées avec la raison. **Corbeille** (menu Administration, RH) : formations et demandes supprimées,
avec la date et l'auteur ; « Restaurer » remet la formation (et réinscrit ses participants, sauf conflit de dates signalé) ou la demande.
Une formation restaurée retrouve sa demande si celle-ci attend toujours une décision. Toute suppression et restauration est journalisée.

## 9. Messagerie

Par défaut `MAIL_MAILER=log` : **aucun e-mail n'est envoyé** (les notifications internes fonctionnent). Pour activer l'envoi :
renseigner `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` dans `.env`,
exécuter `php artisan optimize:clear`, puis activer « Envoyer aussi les notifications par e-mail ». Chaque tentative est tracée avec son résultat réel.

Exemple de réglage (valeurs à obtenir auprès du service informatique de l'INPS) :

```
MAIL_MAILER=smtp
MAIL_HOST=smtp.inps.ml        # serveur de messagerie de l'INPS
MAIL_PORT=587                 # 587 (STARTTLS) ou 465 (SSL, avec MAIL_SCHEME=smtps)
MAIL_USERNAME=formation@inps.ml
MAIL_PASSWORD=…               # mot de passe du compte d'envoi
MAIL_FROM_ADDRESS=formation@inps.ml
MAIL_FROM_NAME="INPS - Formation"
```

**Vérifier avant d'activer** (29/11/2026) : Sauvegardes › « Informations techniques » › **Messagerie** › « Envoyer un e-mail
d'essai ». L'essai part même si l'envoi des notifications par e-mail est désactivé ; en cas d'échec, la raison s'affiche
(serveur introuvable, identifiants refusés…) et l'essai apparaît dans « Derniers envois d'e-mails ».

### Rappels automatiques

La tâche planifiée `php artisan schedule:run` (chaque minute) lance chaque jour à 6 h 30 `php artisan inps:echeances`.
Chaque rappel n'est émis qu'une fois (table `rappels_envoyes`) :

| Rappel | Destinataires |
|---|---|
| Formation à venir (délai paramétrable) ; formation passée non marquée terminée | RH (« Gérer les formations ») |
| Évaluation de la mise en pratique (3 à 6 mois après) | Responsable de structure des agents, à défaut la RH |
| Demande « à compléter » depuis plus de 7 jours | Auteur de la demande |
| Date limite de recensement, clôture de l'exercice, bilan annuel | Selon le droit concerné |
| **Immersion terminée** sans attestation (29/11/2026) | « Gérer les stages » |
| **Rapport de stage en retard** (29/11/2026) | « Gérer les stages » |
| **Formations diplômantes à mettre à jour** à la rentrée universitaire, une fois par an à partir de la date du paramètre « Date du rappel formations diplômantes » (1er octobre par défaut) (29/11/2026) | « Gérer les formations diplômantes » |

## 10. Données de démonstration

Uniquement hors production : `DEMO_PASSWORD='…' php artisan db:seed --class=DemoSeeder`. Pour une base opérationnelle, partir d'une installation propre
(`migrate --seed`), jamais d'une base de démonstration.
