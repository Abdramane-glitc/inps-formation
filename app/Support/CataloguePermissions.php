<?php

namespace App\Support;

/**
 * Catalogue des permissions (droits) et rôles de départ.
 *
 * Organisation simplifiée (11/11/2026) : les droits sont donnés aux rôles, les rôles aux utilisateurs, un seul rôle
 * par personne. L'administrateur crée et modifie les rôles dans Administration › Rôles et droits ; elle seule gère les comptes
 * et les rôles (droits RESERVES_DSI). Rôles de départ : Administrateur (code dsi), RH, Responsable de structure, Agent.
 * (Avant : profils composés de plusieurs rôles et droits personnalisés compte par compte.)
 *
 * Depuis la version 1.5.0, une formation se déroule en trois étapes (formation, participants, attestations) :
 * plus de présences jour par jour (permissions « presences.* » retirées). Les évaluations reviennent en 1.9.0 sous une
 * forme simple : « evaluations.gerer » (RH) et « evaluations.froid » (responsable de structure).
 * Depuis la version 1.4.0, l'application ne traite plus de budget ni de dépenses (permissions « finances.* » et rôle
 * « Gestionnaire financier » retirés).
 * Depuis la version 1.3.0, il n'y a plus de plan annuel : une demande acceptée est organisée directement
 * en formation. Les permissions techniques « actions.* » couvrent les formations (action + session).
 */
final class CataloguePermissions
{
    /** code => [module, libellé, sensible] */
    public const PERMISSIONS = [
        'tableau_bord.voir' => ['Tableau de bord', 'Consulter le tableau de bord institutionnel', false],

        'agents.voir_tous' => ['Personnel', 'Voir tous les agents', false],
        'agents.voir_service' => ['Personnel', 'Voir les agents de son service', false],
        'agents.gerer' => ['Personnel', 'Créer, modifier et désactiver des agents', true],
        'agents.importer' => ['Personnel', 'Importer des agents et des historiques', true],
        'agents.exporter' => ['Personnel', 'Exporter le référentiel du personnel', true],

        'besoins.voir_tous' => ['Demandes', 'Voir les demandes de tous les services', false],
        'besoins.voir_service' => ['Demandes', 'Voir les demandes de son service', false],
        'besoins.creer' => ['Demandes', 'Faire une demande de formation', false],
        'besoins.creer_tous_services' => ['Demandes', 'Faire une demande pour n\'importe quel service', false],
        'besoins.instruire' => ['Demandes', 'Décider des demandes (accepter et programmer, demander des précisions, refuser)', true],

        'actions.voir' => ['Formations', 'Voir les formations', false],
        'actions.gerer' => ['Formations', 'Créer, modifier, terminer et annuler les formations', true],

        'organismes.voir' => ['Organismes', 'Consulter les organismes et formateurs', false],
        'organismes.gerer' => ['Organismes', 'Gérer les organismes, contacts et formateurs', false],
        'organismes.contrats' => ['Organismes', 'Consulter et gérer les conventions et données contractuelles', true],

        'inscriptions.gerer' => ['Formations', 'Ajouter et retirer les participants', true],

        'attestations.emettre' => ['Formations', 'Émettre et annuler les attestations', true],
        'diplomantes.gerer' => ['Formations', 'Enregistrer et suivre les formations diplômantes des agents (licence, master, doctorat…)', false],
        // 11/11/2026 : gestion des stages (service SFPPS)
        'stages.gerer' => ['Stages', 'Gérer les stages : demandes, programmes, rapports, évaluations et attestations de stage', false],
        // 14/12/2026 : fiche individuelle de profil professionnel (remplie par l'agent, vérifiée par la RH)
        'profils.gerer' => ['Personnel', 'Consulter toutes les fiches de profil professionnel, vérifier les diplômes et les exporter', true],

        // 1.9.0 : évaluations à chaud (RH, depuis les fiches papier) et à 3–6 mois (responsable de structure)
        'evaluations.gerer' => ['Évaluations', 'Vérifier en fin de formation que les participants ont compris, et suivre les évaluations à 3–6 mois', false],
        'evaluations.froid' => ['Évaluations', 'Indiquer, 3 à 6 mois après, si les agents de son service appliquent ce qu\'ils ont appris', false],

        'documents.confidentiels' => ['Documents', 'Accéder aux documents confidentiels', true],
        // 24/12/2026 : bibliothèque numérique (documents de l'INPS consultables par tout le personnel)
        'bibliotheque.consulter' => ['Bibliothèque', 'Consulter et télécharger les documents publiés dans la bibliothèque', false],
        'bibliotheque.gerer' => ['Bibliothèque', 'Ajouter, modifier, publier, archiver et supprimer les documents de la bibliothèque', false],
        'bibliotheque.proposer' => ['Bibliothèque', 'Proposer un document à la RH pour la bibliothèque (la RH le publie ou le refuse)', false],

        'rapports.voir' => ['Rapports', 'Consulter et exporter les rapports statistiques', false],

        'espace.personnel' => ['Espace agent', 'Consulter ses propres formations et attestations', false],

        'parametres.gerer' => ['Paramétrage', 'Gérer les référentiels et paramètres métier', true],
        'utilisateurs.gerer' => ['Administration', 'Gérer les comptes utilisateurs', true],
        'roles.gerer' => ['Administration', 'Gérer les rôles et décider des droits de chacun', true],
        'audit.voir' => ['Administration', 'Consulter le journal d\'audit', true],
        'audit.exporter' => ['Administration', 'Exporter le journal d\'audit', true],
        'systeme.superviser' => ['Administration', 'Superviser l\'état technique (santé, sauvegardes)', true],
    ];

    /** Droits réservés au rôle Administrateur : ils ne s'accordent pas un par un à un autre compte (10/11/2026). */
    public const RESERVES_DSI = ['utilisateurs.gerer', 'roles.gerer'];

    /**
     * Droits propres à un rôle de terrain, laissés hors du rôle « dsi » : l'espace personnel de l'agent, et les droits
     * « de son service » du responsable de structure (ils déclenchent les notifications destinées aux responsables ;
     * l'administrateur voit déjà tout avec les droits « tous les services »).
     */
    public const HORS_DSI = ['espace.personnel', 'agents.voir_service', 'besoins.voir_service', 'evaluations.froid'];

    /** Droits du rôle « dsi » : tout le catalogue, sauf HORS_DSI. @return list<string> */
    public static function tousLesDroits(): array
    {
        return array_values(array_diff(array_keys(self::PERMISSIONS), self::HORS_DSI));
    }

    /**
     * Rôles de départ (11/11/2026 : droits → rôles → utilisateurs, un seul rôle par personne). Ils sont créés une fois ;
     * ensuite l'administrateur les modifie dans Administration › Rôles et droits et peut en créer d'autres.
     * « dsi » reçoit toujours tous les droits (voir tousLesDroits) ; « dsi » et « agent » ne se modifient ni ne se suppriment.
     * code => [nom, description, permissions]
     */
    public const ROLES = [
        'dsi' => ['Administrateur', 'Tous les droits ; seul à gérer les comptes et les rôles.', []], // nom « DSI » jusqu'au 26/11/2026 (code technique inchangé)
        'responsable_drh' => ['RH', 'Gère les formations : demandes, formations, participants, convocations, attestations, personnel, rapports et paramètres.', [
            'tableau_bord.voir', 'agents.voir_tous', 'agents.gerer', 'agents.importer', 'agents.exporter',
            'besoins.voir_tous', 'besoins.creer', 'besoins.creer_tous_services', 'besoins.instruire',
            'actions.voir', 'actions.gerer',
            'organismes.voir', 'organismes.gerer', 'organismes.contrats', 'inscriptions.gerer',
            'attestations.emettre', 'documents.confidentiels', 'rapports.voir',
            'parametres.gerer', 'evaluations.gerer', 'diplomantes.gerer', 'stages.gerer', 'profils.gerer',
            'bibliotheque.consulter', 'bibliotheque.gerer',
        ]],
        'chef_service' => ['Responsable de structure', 'Fait les demandes de formation de son service et suit les formations de ses agents.', [
            'agents.voir_service', 'besoins.voir_service', 'besoins.creer', 'actions.voir', 'evaluations.froid',
            'bibliotheque.consulter', 'bibliotheque.proposer',
        ]],
        'agent' => ['Agent', 'Consulte ses formations et ses convocations, et voit si son attestation est délivrée.', [
            'espace.personnel', 'bibliotheque.consulter',
        ]],
    ];

    /** Rôles qui ne se modifient ni ne se suppriment depuis l'application. */
    public const VERROUILLES = ['dsi', 'agent'];

    /** Droits qui obligent à indiquer le service de la personne (ils portent sur « son service »). */
    public const DROITS_DE_SERVICE = ['agents.voir_service', 'besoins.voir_service', 'evaluations.froid'];

    /**
     * Anciens rôles (avant le 11/11/2026), supprimés de la base s'ils ne sont plus attribués. Gardés ici pour mémoire
     * et pour les tests qui les utilisent encore. code => [nom, description, permissions]
     */
    public const ANCIENS_ROLES = [
        'admin_technique' => ['Administrateur technique', 'Configuration technique, comptes, permissions et supervision.', [
            'utilisateurs.gerer', 'roles.gerer', 'audit.voir', 'audit.exporter', 'systeme.superviser', 'tableau_bord.voir',
        ]],
        'admin_fonctionnel' => ['Administrateur fonctionnel', 'Référentiels, paramètres métier et organisation.', [
            'parametres.gerer', 'tableau_bord.voir', 'agents.voir_tous', 'agents.gerer', 'agents.importer', 'organismes.voir', 'organismes.gerer',
        ]],
        'autorite_validation' => ['Autorité de validation', 'Consultation des demandes, des formations et des rapports.', [
            'tableau_bord.voir', 'besoins.voir_tous', 'actions.voir', 'rapports.voir',
        ]],
        'auditeur' => ['Auditeur / contrôleur', 'Consultation des éléments autorisés, sans modification métier.', [
            'tableau_bord.voir', 'agents.voir_tous', 'besoins.voir_tous', 'actions.voir', 'organismes.voir',
            'rapports.voir', 'audit.voir', 'audit.exporter',
        ]],
    ];

    /**
     * Droits que l'administrateur peut cocher dans un rôle, groupés par thème : tout le catalogue, sauf l'espace personnel
     * des agents et les droits réservés à l'administrateur. @return array<string, array<string, string>> module => [code => libellé]
     */
    public static function droitsAttribuables(): array
    {
        $groupes = [];
        foreach (self::PERMISSIONS as $code => [$module, $libelle]) {
            if ($code !== 'espace.personnel' && ! in_array($code, self::RESERVES_DSI, true)) {
                $groupes[$module][$code] = $libelle;
            }
        }

        return $groupes;
    }
}
