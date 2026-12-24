# Base de données

MySQL 8.0, moteur InnoDB, jeu de caractères `utf8mb4_unicode_ci`. Schéma créé exclusivement par les migrations versionnées
(`database/migrations`). 58 tables (version 2.8.0) dont 6 techniques Laravel (`migrations`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`).

## Diagramme des principales relations

```mermaid
erDiagram
    directions ||--o{ services : comprend
    services ||--o{ agents : rattache
    directions ||--o{ agents : rattache
    agents |o--o| users : "compte (facultatif)"
    users }o--o{ roles : role_user
    roles }o--o{ permissions : permission_role

    services ||--o{ besoins_formation : declare
    users ||--o{ besoins_formation : auteur
    besoins_formation }o--o{ agents : besoin_agent

    besoins_formation |o--o| actions_formation : "formation organisee (besoin_id)"
    organismes |o--o{ actions_formation : prestataire
    actions_formation ||--|| sessions_formation : "periode (une par formation)"
    formateurs }o--o{ sessions_formation : "anime (session_formateur, 1.8.0)"
    sessions_formation ||--o{ seances : seances
    sessions_formation ||--o{ session_changements : historique
    sessions_formation ||--o{ inscriptions : participants
    agents ||--o{ inscriptions : suit
    inscriptions ||--o{ inscription_evenements : historique
    seances ||--o{ presences : releve
    inscriptions ||--o{ presences : releve
    inscriptions ||--o| evaluations_acquis : acquis
    inscriptions ||--o{ evaluations_impact : impact
    inscriptions ||--o| attestations : attestation
    organismes ||--o{ contacts_organisme : contacts
    organismes ||--o{ conventions : conventions
    organismes ||--o{ appreciations_prestataires : evaluations
    plans_triennaux ||--o{ plan_triennal_actions : actions
    plans_annuels ||--o{ plan_annuel_lignes : lignes
    plan_triennal_actions |o--o{ plan_annuel_lignes : "declinee par annee"
    stages ||--o{ stage_affectations : "structures d'accueil"
    stages ||--o| stage_evaluations : evaluation
    agents |o--o{ stages : "immersion (agent_id)"
    agents ||--o{ formations_diplomantes : diplomantes
```

Les tables polymorphes `decisions` (besoins), `documents` (besoin, action, session, organisme),
`notifications` (utilisateurs) et `audit_logs` (tout objet) utilisent des **alias stables** (`besoin`, `action`, `session`…)
définis dans `AppServiceProvider` (`Relation::enforceMorphMap`), indépendants des noms de classes PHP.

## Tables par domaine

### Organisation et paramétrage
| Table | Rôle | Contraintes notables |
|---|---|---|
| `directions` | Directions / structures | `code` unique |
| `services` | Services, rattachés à une direction | `code` unique ; FK `direction_id` (RESTRICT) |
| `domaines` | Domaines de compétence | `code` unique |
| `nomenclatures` | Listes paramétrables : statuts professionnels, catégories de documents (les listes priorités, types, axes et catégories de dépenses sont conservées sans usage depuis 1.4.0) | unique (`type`, `code`) |
| `annees_reference` | Années ouvertes/clôturées au recensement, dates limites | `annee` unique |
| `parametres` | Paramètres institutionnels clé/valeur typés ; indicateur « à valider par l'INPS » | `cle` unique |

### Personnel, comptes et droits
| Table | Rôle |
|---|---|
| `agents` | Référentiel : matricule **unique**, nom, prénom, direction, service, fonction, statut, coordonnées pro facultatives, `actif`, motif/date de désactivation, `source` et `reference_externe` (futur SIRH). Jamais supprimés. |
| `users` | Comptes : e-mail unique, mot de passe haché (bcrypt), `actif`, `doit_changer_mot_de_passe`, service/direction de rattachement (cloisonnement), lien facultatif et unique vers un agent |
| `roles`, `permissions`, `permission_role`, `role_user` | Contrôle d'accès ; `role_user` conserve date et auteur de l'attribution |
| `sessions`, `password_reset_tokens` | Sessions chiffrées en base ; jetons de réinitialisation (hachés, durée limitée) |

### Besoins
| Table | Rôle |
|---|---|
| `besoins_formation` | Demandes : référence `BES-AAAA-NNNN` unique, année (automatique), service, intitulé, raison (`contexte`), nombre de participants, période souhaitée, statut, auteur, date d'envoi ; colonnes priorité, type, domaine, objectifs, durée, coût conservées pour les demandes antérieures à 1.4.0 ; suppression logique **uniquement des brouillons** |
| `besoin_agent` | Agents nommément concernés |
| `decisions` | Historique **non modifiable** des décisions (auteur, date, statut avant/après, étape, commentaire) |

Statuts d'une demande (1.5.0) : envoyée (`soumise`), à compléter, refusée (`rejetee`), **formation programmée** (`organisee`, atteint par « Accepter et programmer » : décisions `acceptation` puis `organisation` dans la même transaction) ; `acceptee` et `brouillon` ne concernent que des demandes antérieures. `nb_participants` = nombre d'agents de `besoin_agent`.

### Formations (actions + session unique), participation
| Table | Rôle |
|---|---|
| `organismes`, `contacts_organisme`, `conventions`, `formateurs`, `appreciations_prestataires` | Prestataires, contacts, contrats (accès restreint), formateurs internes/externes, évaluations des prestataires |
| `actions_formation` | Contenu d'une formation : référence `ACT-AAAA-NNNN` (ou `HIS-` pour l'historique importé), année (date de début), type, modalité, statut (aligné sur la session), motif, demande d'origine `besoin_id` (unique, facultative) |
| `sessions_formation` | Période d'une formation (**une par action** depuis 1.3.0) : dates, horaires, durée, lieu, places (= nombre de participants depuis 1.5.0), formateur, statut (`planifiee` « Programmée », `terminee`, `annulee`), date et auteur de « Formation terminée » (`presences_validees_le/_par`) ; liste d'attente et bilan sans usage depuis 1.5.0 |
| `session_changements` | Historique des reports, changements de dates, annulations, changements de statut (rien n'est effacé) |
| `seances` | Journées de la formation (présences jour par jour sans usage depuis 1.5.0) |
| `inscriptions` | Participants : unique (`session_id`, `agent_id`) ; statut (inscrit, retiré = `desiste`, annulé), date et motif du retrait, **résultat** (`achevee` = a suivi la formation, `non_achevee` = ne l'a pas suivie) ; colonnes d'attente, de convocation et de remplacement conservées pour l'historique |
| `inscription_evenements` | Historique des inscriptions |
| `presences` | **Sans usage depuis 1.5.0** ; données antérieures conservées (`presence_corrections` supprimée en 2.7.0) |
| `evaluations_acquis`, `evaluations_impact` | Évaluations « ont-ils compris ? » (à chaud) et « appliquent-ils ? » (3 à 6 mois), voir 2.2.0 (`evaluations_satisfaction` supprimée en 2.7.0) |
| `attestations` | Référence `ATT-AAAA-NNNN` unique, code de vérification aléatoire unique, émission, annulation motivée |

### Documents, traçabilité
| Table | Rôle |
|---|---|
| `documents` | Pièces jointes polymorphes : chemin aléatoire unique, type MIME réel, taille, SHA-256, confidentialité ; retrait logique |
| `notifications` | Notifications internes (Laravel) |
| `rappels_envoyes` | Clés des rappels automatiques déjà émis (anti-doublon) |
| `envois_email` | Résultat réel de chaque tentative d'envoi (envoyé / échec / non remis faute de SMTP) |
| `audit_logs` | Journal d'audit en ajout seul : acteur, action, type et identifiant d'objet, description, contexte JSON nettoyé, IP, date. **Déclencheurs MySQL** interdisant UPDATE/DELETE |
| `imports`, `import_lignes` | Analyses et rapports d'import (données de travail ligne à ligne) |

## Règles d'intégrité

- Suppressions en cascade limitées aux données strictement dépendantes (séances d'une session, lignes d'une version…).
  Les référentiels et les données historisées sont protégés par `RESTRICT` (impossible de supprimer un service utilisé, un agent inscrit…).
- Statuts : codes stables (`app/Enums`), transitions contrôlées par les services métier (pas de mise à jour libre du statut).
- Montants : `DECIMAL(15,2)` ; dates : `DATE` ; horodatages dans le fuseau `Africa/Bamako`.
- Références lisibles générées sous verrou (`SELECT … FOR UPDATE`) et garanties par des index uniques.
- Index sur les recherches fréquentes : nom/prénom, service/actif, année/statut, objet audité, date d'audit.
- JSON uniquement pour des contextes non structurés (journal d'audit, lignes brutes d'import).

## Données de démonstration

`DemoSeeder` crée des données **fictives** (codes préfixés `DEMO`, e-mails `@exemple.invalid`). Interdit en production.

## Tables conservées sans usage (version 1.3.0)

Le plan annuel a été retiré de l'application le 21/10/2026. Pour ne perdre aucune donnée, la migration
`2026_10_21_000900_formations_sans_plan_annuel` **ne supprime pas** les tables `plans_formation`, `plan_versions`, `plan_actions`,
`circuits_validation`, `etapes_validation` ni les colonnes `actions_formation.plan_id` et `plan_action_code` : elles restent en base,
lisibles par requête SQL, mais l'application ne les lit ni ne les écrit plus. Cette migration :

1. rattache chaque formation issue d'une ligne de plan à la demande d'origine de cette ligne (`besoin_id`) ;
2. passe les demandes « intégrées au plan » à « formation organisée » si une formation y répond, sinon à « acceptée » (à organiser) ;
3. sépare en plusieurs formations une action qui avait plusieurs sessions (`ACT-…-G2`, `-G3`…) ; dépenses et documents restent sur la première ;
4. aligne le statut de chaque action sur celui de sa session ;
5. retire les permissions `plans.*` et le paramètre `plans.interdire_auto_validation` ; désactive les circuits ;
6. inscrit un résumé chiffré dans le journal d'audit (`migration.formations_sans_plan`).

## Version 1.4.0 : demandes simplifiées, sans finances

La migration `2026_10_22_001000_demandes_simplifiees_sans_finances` ne supprime aucune donnée : elle remet les demandes
« en examen » au statut « envoyée », retire les paramètres d'activation des étapes, les permissions `finances.*` et le rôle
« Gestionnaire financier » (s'il n'est attribué à personne), et inscrit un résumé dans le journal d'audit (`migration.demandes_simplifiees`).
Les tables et colonnes financières (`depenses`, `cout_previsionnel`, `conventions.montant`) restent en base, sans usage.

## Version 1.5.0 : formation en trois étapes

La migration `2026_10_22_001100_formation_en_trois_etapes` ne supprime aucune donnée : les formations « confirmées », « en cours »
ou « reportées » (sessions et actions) reviennent au statut technique `planifiee` (« Programmée ») ; les formations terminées
ou annulées ne changent pas ; les permissions `presences.*` et `evaluations.*`, les paramètres `regles.*` et les délais de convocation
et d'évaluation d'impact sont retirés ; un résumé est inscrit dans le journal d'audit (`migration.formation_trois_etapes`).
Les tables `presences`, `presence_corrections`, `evaluations_*` et les colonnes de convocation, d'attente et de remplacement
restent en base, sans usage.

## Version 1.6.0 : profils fixes et corbeille

- `2026_10_22_001200_profils_fixes_et_libelles` : réécrit le module et le libellé des permissions existantes à partir du catalogue
  (codes, rôles et attributions inchangés).
- `2026_10_22_001300_corbeille_des_formations` : `actions_formation.deleted_at` (suppression logique) et `besoin_id_origine`
  (demande d'origine mémorisée quand une formation est mise à la corbeille, `besoin_id` étant unique). `besoins_formation.deleted_at`
  existait déjà. Agents et comptes : suppression définitive autorisée seulement s'ils ne sont référencés nulle part (les contraintes
  `RESTRICT` de la base protègent en dernier recours).

## Version 1.7.0 : plan annuel simple

| Table | Rôle |
|---|---|
| `plans_annuels` | Un plan par année (`annee` unique) ; validation : `valide_le`, `valide_par`, `commentaire_validation` |
| `plan_annuel_lignes` | Formations prévues : intitulé, période (`annee`, `T1`–`T4`, `M01`–`M12`), service, nombre d'agents, type, organisme, observations, demande d'origine (`besoin_id` unique), auteur ; retrait logique (`deleted_at`) |
| `actions_formation.ligne_plan_id` | Ligne du plan que la formation réalise ; l'état de la ligne (prévue, programmée, terminée, annulée) se déduit de cette formation |

Nouveau statut de demande `au_plan` (« Inscrite au plan ») ; décisions `inscription_plan` et `retrait_plan`.
Ces tables sont distinctes de celles du plan retiré en 1.3.0 (`plans_formation`, `plan_versions`, `plan_actions`), conservées sans usage.

## Version 1.8.0 : analyse du besoin et formateurs multiples

- `besoins_formation` : trois colonnes facultatives — `causes` (JSON : codes de `BesoinFormation::CAUSES`),
  `justification_formation` et `resultat_attendu` (textes). `contexte` contient désormais le problème constaté.
  Obligatoires dans le formulaire, vides pour les demandes antérieures.
- `session_formateur` (nouvelle) : `session_id` → `sessions_formation` (suppression en cascade), `formateur_id` → `formateurs`
  (suppression refusée), unique sur le couple. Le `formateur_id` de chaque session y a été recopié ; la colonne
  `sessions_formation.formateur_id` est conservée en lecture seule.
- `actions_formation.type` accepte aussi `mixte` (formateurs internes et externes).

## Version 1.9.0 : après la formation

- `sessions_formation` : `evaluation_froid_mois` (3 à 6 ; vide = 6), `rapport_deroulement`, `rapport_difficultes`,
  `rapport_recommandations`, `rapport_redige_le`, `rapport_redige_par` → `users`.
- `evaluations_satisfaction` (existante, de nouveau utilisée) : une fiche à chaud par inscription, notes 1 à 5.
- `evaluations_impact` (existante, de nouveau utilisée) : + `resultat_atteint` (`oui` | `partiel` | `non`) ; une seule
  évaluation par inscription (mise à jour en cas de correction).
- `attestations_intervenants` (nouvelle) : `reference` unique (ATI-AAAA-NNNN), `session_id`, `formateur_id`
  (unique sur le couple ; suppression refusée), `emise_le`, `emise_par`.
- Permissions `evaluations.gerer` (rôle responsable_drh) et `evaluations.froid` (rôle chef_service).

## Version 2.0.0 : droits personnalisés

- `permission_user` (nouvelle) : `user_id`, `permission_id` (clé primaire sur le couple, suppression en cascade),
  `accorde` (vrai : droit ajouté au profil ; faux : droit du profil retiré), `attribue_par` → `users`.
  Droits effectifs d'un compte = droits des rôles de son profil + droits ajoutés − droits retirés.

## Version 2.1.0 : diagnostic du besoin

- `besoins_formation` : `diag_savoir` (`non` | `partiel` | `oui`), `diag_moyens` et `diag_temps` (`oui` | `non`),
  `gravite` (`legere` | `reguliere` | `risque`), `situation_actuelle`, `objectif_vise` (500 caractères), `solutions_essayees`
  (JSON). Facultatives en base, obligatoires dans le formulaire. `causes` (1.8.0) est conservée pour les demandes existantes.

## Version 2.2.0 : évaluations simplifiées

- `evaluations_acquis` (de nouveau utilisée, à chaud) : + `resultat` (`oui` | `partiel` | `non`) ; `score` / `score_max`
  (sur 20) facultatifs ; `reussi` = résultat « oui ». Une par inscription.
- `evaluations_impact` (à froid) : la réponse est `resultat_atteint` (`oui` | `partiel` | `non`) ;
  `niveau_mise_en_pratique` devient facultatif (réponses 1.9.0 conservées et converties).
- `evaluations_satisfaction` n'est plus alimentée (fiches existantes conservées).

## Version 2.3.0 : accès des agents et convocations

- `users.email` devient facultatif (compte d'agent sans e-mail ; identifiant = matricule via `users.agent_id`).
- `sessions_formation` : `convoquee_le` (dernière convocation), `convocation_details` (JSON : dates, horaires, lieu au
  moment de la convocation — une différence signale une convocation rectificative à envoyer).
- `inscriptions.convoque_le` et le statut `convoque` sont de nouveau utilisés ; événements `convocation` et
  `convocation_rectificative` dans `inscription_evenements`.

## Version 2.4.0 : codes d'activation des agents

- `users` : `code_activation` (chiffré avec APP_KEY), `code_activation_expire_le`, `code_activation_essais` (5 au plus),
  `active_le` (date d'activation par l'agent).

## Version 2.5.0 : formations diplômantes

- Table `formations_diplomantes` : `reference` (DIP-AAAA-NNNN, unique), `agent_id` (suppression de l'agent interdite),
  `niveau`, `intitule`, `etablissement`, `ville`, `pays`, `annee_debut` (année académique), `duree_annees`, `mode`,
  `prise_en_charge`, `situation`, `date_obtention`, `observations`, `cree_par`, `modifie_par`, horodatage.
  **Aucune colonne de montant.** Pièces jointes dans `documents` (type `diplomante`).
- Permission `diplomantes.gerer` (rôle `responsable_drh`). `roles.nom` du rôle `chef_service` : « Responsable de structure ».

## Version 2.6.x (10 et 11/11/2026) : rôles simplifiés, plan sur 3 ans, stages

- `agents.civilite` (M | Mme, facultative) pour les attestations au modèle de l'INPS.
- `besoins_formation` : `heure_debut_souhaitee`, `heure_fin_souhaitee`, `date_debut_souhaitee`, `date_fin_souhaitee`.
- Rôles simplifiés : **un seul rôle par compte** ; les droits personnalisés ont été repris dans des rôles et la table
  `permission_user` est vidée (conservée, sans usage). Rôle Administrateur (code `dsi`).
- Plan de formation sur 3 ans : `plans_triennaux` (période, validation) et `plan_triennal_actions` (intitulé, objectif,
  direction/service, type, organisme, mode de budget `par_agent` | `forfait`, coût par agent en FCFA) ;
  `plans_annuels.plan_triennal_id`, `plan_annuel_lignes.plan_action_id`, `lieu` et `montant` (FCFA).
- `personnalisations` : textes, libellés du menu et listes modifiables par l'administrateur (`cle` unique).
- Stages : `stages` (référence STG-AAAA-NNNN, statut `recue` | `acceptee` | `refusee` | `annulee`, stagiaire, dates,
  rapport, attestation unique), `stage_affectations` (structures d'accueil successives, encadreur ; suppression en cascade),
  `stage_evaluations` (une par stage, notes par critère en JSON). Permission `stages.gerer`.

## Version 2.7.0 (26 au 29/11/2026)

- Rôle `dsi` affiché « Administrateur » (le code technique ne change pas).
- `besoins_formation.direction_id` (RESTRICT) ; `service_id` devient facultatif : une demande peut viser toute une direction.
  Un compte rattaché à une direction sans service (`users.direction_id`, `service_id` vide) voit toute la direction.
- Immersion des agents : `stages.agent_id` (RESTRICT) et type `immersion` (référence IMM-AAAA-NNNN, attestation de fin d’immersion AFI-AAAA-NNNN, ATI avant le 29/11/2026).
- `formations_diplomantes` : `domaine`, `date_debut`, `date_fin_prevue`, `cout_total`, `prise_en_charge_inps` (FCFA),
  `progression`, `mention`, `autorisation_reference`, `autorisation_date` ; `prise_en_charge` devient facultative.
- **Tables retirées** (`2026_11_29_003900_retrait_des_tables_inutilisees`) : `plans_formation`, `plan_versions`, `plan_actions`,
  `circuits_validation`, `etapes_validation`, `depenses`, `evaluations_satisfaction`, `presence_corrections`, ainsi que les
  colonnes `actions_formation.plan_id` et `plan_action_code`. Le contenu des tables non vides est d'abord **archivé en JSON**
  dans `storage/app/private/archives/tables-retirees-AAAAMMJJ/` (inclus dans les sauvegardes). Retour arrière impossible :
  restaurer une sauvegarde antérieure si nécessaire. Les paragraphes 1.3.0 à 1.5.0 ci-dessus décrivent l'état d'avant.
- Paramètre `notifications.date_rentree_diplomantes` (MM-JJ, défaut 10-01) pour le rappel annuel des formations diplômantes.

## Version 2.8.0 (14/12/2026) : fiche de profil professionnel

- `fiches_profil` : une fiche par agent (`agent_id` unique, suppression en cascade avec l'agent), `statut`
  (`brouillon` | `envoyee` | `a_corriger` | `verifiee`), identification déclarée (`localite`, `service_division`,
  `categorie_grade`, `contact`, `date_entree_inps`, `date_prise_fonction`), listes en JSON (`diplomes` avec `rubrique`
  reconnu/autre, `situation` et `avis` de la RH ; `experiences` ; `formations` ; `competences` avec `niveau` ; `besoins`),
  `envoyee_le`, `commentaire_rh`, `verifiee_le`, `verifiee_par` (users, NULL à la suppression).
- Permission `profils.gerer` donnée aux rôles Administrateur et RH.
- Simplification du même jour (`2026_12_14_000200`) : colonne `parcours` (texte libre) ; diplômes réduits à `intitule`,
  `niveau` (bac, bts_dut, licence, master, doctorat, autre), `annee`, `reconnaissance` (oui, non, en_cours), déduits des
  anciennes données ; `competences` : `competence`, `niveau` ; `besoins` : trois formations souhaitées. Les colonnes de la
  première version restent en base sans être saisies.

## Version 2.9.0 (24/12/2026) : bibliothèque numérique

- `ressources` : un document de la bibliothèque. `titre`, `auteur` (auteur ou service), `annee`, `type_id` (nomenclature
  `type_ressource`), `domaine_id` (domaines de formation), `resume`, `mots_cles`, `statut` (`brouillon` | `publiee` |
  `archivee`), `document_id` (version actuelle du fichier, table `documents`), `publiee_le`, `publiee_par`, `cree_par`,
  horodatage et suppression logique (`deleted_at`, restauration possible).
- Les fichiers sont des lignes de `documents` rattachées à la ressource (`documentable_type` = `ressource`) ; une nouvelle
  version retire logiquement l'ancienne, qui reste en base.
- Nomenclature `type_ressource` (8 valeurs de départ), paramètre `bibliotheque.taille_max_mo` (groupe `bibliotheque`,
  50 par défaut), permissions `bibliotheque.consulter` (quatre rôles) et `bibliotheque.gerer` (Administrateur, RH).
- Étape 3 (`2026_12_24_000200`) : statuts `proposee` et `refusee` ; colonnes `propose_par` (users), `motif_refus`,
  `refusee_le`, `refusee_par` (users) ; permission `bibliotheque.proposer` (Administrateur, responsable de structure).
- Étapes 4 et 5 (`2026_12_24_000300`) : table `action_ressource` (supports d'une formation : `action_id`, `ressource_id`,
  `ajoute_par`, unique par couple, suppression en cascade) ; table `ressource_favoris` (`user_id`, `ressource_id`, unique) ;
  colonne `ressources.consultations` (lectures et téléchargements).
