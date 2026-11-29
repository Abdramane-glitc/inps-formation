<?php

namespace App\Services;

use App\Models\Agent;
use App\Models\Service;
use App\Models\Stage;
use App\Models\StageEvaluation as E;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Règles métier des stages et des immersions (extraites du contrôleur le 29/11/2026, sans changement de fonctionnement).
 *
 * Stage : demande reçue → acceptée (programme de stage) ou refusée → stage par structure → rapport déposé → évaluation
 * (fiche papier reportée par la RH) → attestation de stage. Règle de l'INPS : l'attestation n'est délivrée qu'une fois le
 * rapport déposé.
 * Immersion (27/11/2026) : une immersion par agent, directement « acceptée » (programmée) ; rapport et évaluation
 * facultatifs ; attestation de fin d'immersion dès la fin. Références IMM-AAAA-NNNN et AFI-AAAA-NNNN (ATI avant le 29/11/2026).
 *
 * Une règle non respectée lève une erreur de validation sur le champ « stage » (message affiché en haut de la fiche).
 */
class StageService
{
    public function __construct(private DocumentService $documents) {}

    /** Demande de stage d'une personne extérieure : enregistrée « Demande reçue ». */
    public function creer(array $donnees, array $lignes, User $u): Stage
    {
        $s = DB::transaction(function () use ($donnees, $lignes, $u) {
            $s = new Stage($donnees);
            $s->reference = GenerateurReference::suivante('stages', 'reference', 'STG', (int) $s->date_demande->format('Y'));
            $s->statut = 'recue';
            $s->cree_par = $u->id;
            $s->save();
            $this->enregistrerLignes($s, $lignes);

            return $s;
        });
        Audit::enregistrer('stage.creation', $s, "Demande de stage {$s->reference} : {$s->nom_complet}");

        return $s;
    }

    public function modifier(Stage $stage, array $donnees, array $lignes, User $u): void
    {
        if ($stage->statut === 'acceptee' && ! $lignes) {
            throw ValidationException::withMessages(['affectations' => 'Un stage accepté doit garder au moins une structure d\'accueil avec ses dates.']);
        }
        DB::transaction(function () use ($stage, $donnees, $lignes, $u) {
            $stage->fill($donnees);
            $stage->modifie_par = $u->id;
            $stage->save();
            $this->enregistrerLignes($stage, $lignes);
        });
        Audit::enregistrer('stage.modification', $stage, "Stage {$stage->reference} modifié ({$stage->nom_complet})");
    }

    /**
     * Une immersion par agent, avec la même rotation, directement programmée.
     *
     * @param  list<int>  $agentIds
     * @return Collection<int, Stage>
     */
    public function creerImmersions(array $agentIds, string $dateProgramme, ?string $observations, array $lignes, User $u): Collection
    {
        $agents = Agent::whereIn('id', array_unique($agentIds))->orderBy('nom')->orderBy('prenom')->get();

        return DB::transaction(function () use ($agents, $dateProgramme, $observations, $lignes, $u) {
            $creees = collect();
            foreach ($agents as $agent) {
                $s = new Stage(['type' => Stage::IMMERSION, 'civilite' => $agent->civilite, 'nom' => $agent->nom, 'prenom' => $agent->prenom,
                    'telephone' => $agent->telephone_pro, 'email' => $agent->email_pro, 'date_demande' => today(), 'observations' => $observations]);
                $s->agent_id = $agent->id;
                $s->reference = GenerateurReference::suivante('stages', 'reference', 'IMM', (int) substr((string) min(array_column($lignes, 'date_debut')), 0, 4));
                $s->statut = 'acceptee';
                $s->date_programme = $dateProgramme;
                $s->decide_le = now();
                $s->decide_par = $u->id;
                $s->cree_par = $u->id;
                $s->save();
                $this->enregistrerLignes($s, $lignes);
                Audit::enregistrer('stage.creation', $s, "Immersion {$s->reference} programmée : {$s->nom_complet} (matricule {$agent->matricule}), {$s->periodeLisible(false)}");
                $creees->push($s);
            }

            return $creees;
        });
    }

    public function modifierImmersion(Stage $stage, string $dateProgramme, ?string $observations, array $lignes, User $u): void
    {
        $this->exiger(! $stage->attestation_reference && $stage->statut !== 'annulee', 'Cette immersion ne peut plus être modifiée.');
        DB::transaction(function () use ($stage, $dateProgramme, $observations, $lignes, $u) {
            $stage->observations = $observations;
            $stage->date_programme = $dateProgramme;
            $stage->modifie_par = $u->id;
            $stage->save();
            $this->enregistrerLignes($stage, $lignes);
        });
        Audit::enregistrer('stage.modification', $stage, "Immersion {$stage->reference} modifiée ({$stage->nom_complet})");
    }

    public function accepter(Stage $stage, string $dateProgramme, User $u): void
    {
        $this->exiger($stage->statut === 'recue' && ! $stage->estImmersion(), 'Seule une demande reçue peut être acceptée.');
        $this->exiger($stage->affectations()->exists(), 'Indiquez d\'abord au moins une structure d\'accueil avec ses dates (bouton « Modifier »).');
        $stage->forceFill(['statut' => 'acceptee', 'date_programme' => $dateProgramme, 'motif' => null, 'decide_le' => now(), 'decide_par' => $u->id])->save();
        Audit::enregistrer('stage.acceptation', $stage, "Stage {$stage->reference} accepté : {$stage->nom_complet}, {$stage->periodeLisible(false)}");
    }

    public function refuser(Stage $stage, string $motif, User $u): void
    {
        $this->exiger($stage->statut === 'recue' && ! $stage->estImmersion(), 'Seule une demande reçue peut être refusée.');
        $stage->forceFill(['statut' => 'refusee', 'motif' => $motif, 'decide_le' => now(), 'decide_par' => $u->id])->save();
        Audit::enregistrer('stage.refus', $stage, "Demande de stage {$stage->reference} refusée : {$motif}");
    }

    public function annuler(Stage $stage, string $motif, User $u): void
    {
        $this->exiger($stage->statut === 'acceptee' && ! $stage->attestation_reference, 'Ce stage ne peut plus être annulé.');
        $stage->forceFill(['statut' => 'annulee', 'motif' => $motif, 'decide_le' => now(), 'decide_par' => $u->id])->save();
        Audit::enregistrer('stage.annulation', $stage, "Stage {$stage->reference} annulé : {$motif}");
    }

    /** Demande refusée ou stage annulé → « Demande reçue » ; immersion annulée → de nouveau programmée (elle n'a pas de demande). */
    public function rouvrir(Stage $stage, User $u): void
    {
        $this->exiger(in_array($stage->statut, ['refusee', 'annulee'], true), 'Seule une demande refusée ou un stage annulé peut être rouvert.');
        if ($stage->estImmersion()) {
            $stage->forceFill(['statut' => 'acceptee', 'motif' => null, 'decide_le' => now(), 'decide_par' => $u->id])->save();
            Audit::enregistrer('stage.modification', $stage, "Immersion {$stage->reference} rouverte (de nouveau programmée)");

            return;
        }
        $stage->forceFill(['statut' => 'recue', 'decide_le' => now(), 'decide_par' => $u->id])->save();
        Audit::enregistrer('stage.modification', $stage, "Stage {$stage->reference} rouvert (remis en « Demande reçue »)");
    }

    /** Date de dépôt du rapport (vide = dépôt retiré). */
    public function deposerRapport(Stage $stage, ?string $date, User $u): void
    {
        $this->exiger($stage->statut === 'acceptee' && ! $stage->attestation_reference, 'Le rapport ne peut être enregistré que pour un stage accepté, avant l\'attestation.');
        $stage->forceFill(['rapport_depose_le' => $date, 'modifie_par' => $u->id])->save();
        Audit::enregistrer('stage.rapport', $stage, $stage->rapport_depose_le
            ? "Rapport du stage {$stage->reference} déposé le {$stage->rapport_depose_le->format('d/m/Y')}"
            : "Dépôt du rapport du stage {$stage->reference} retiré");
    }

    /**
     * Évaluation reportée de la fiche papier de l'encadreur. Appréciation : celle choisie, sinon celle proposée d'après le total.
     *
     * @param  array<string, array{note: float, appreciation: ?string}>  $notes
     */
    public function enregistrerEvaluation(Stage $stage, array $champs, array $notes, ?string $appreciation, User $u): E
    {
        $this->exiger($stage->statut === 'acceptee', 'L\'évaluation se saisit pour un stage accepté.');
        $e = $stage->evaluation ?? new E;
        $e->fill($champs + ['notes' => $notes]);
        $e->appreciation = $appreciation ?? E::appreciationProposee($e->total());
        $e->stage_id = $stage->id;
        $e->saisie_par = $u->id;
        $e->save();
        Audit::enregistrer('stage.evaluation', $stage, "Évaluation du stage {$stage->reference} : ".E::format($e->total()).'/60, '.E::APPRECIATIONS[$e->appreciation]);

        return $e;
    }

    public function delivrerAttestation(Stage $stage, User $u): void
    {
        $this->exiger($stage->statut === 'acceptee', 'L\'attestation se délivre pour un stage accepté.');
        $this->exiger(! $stage->attestation_reference, 'L\'attestation de ce stage est déjà délivrée.');
        $this->exiger($stage->attestationPossible(), $stage->estImmersion()
            ? 'L\'attestation de fin d\'immersion se délivre à la fin de l\'immersion.'
            : 'Le rapport de stage doit être déposé avant de délivrer l\'attestation.');
        DB::transaction(function () use ($stage, $u) {
            $stage->forceFill([
                'attestation_reference' => GenerateurReference::suivante('stages', 'attestation_reference', $stage->estImmersion() ? 'AFI' : 'ATS', (int) ($stage->date_fin ?? today())->format('Y')),
                'attestation_le' => today(), 'attestation_par' => $u->id,
            ])->save();
        });
        Audit::enregistrer('stage.attestation', $stage, ($stage->estImmersion() ? 'Attestation de fin d\'immersion' : 'Attestation de stage')." {$stage->attestation_reference} délivrée à {$stage->nom_complet}");
    }

    /** Suppression d'une erreur de saisie : demande reçue ou refusée, ou immersion sans rapport, évaluation ni attestation. */
    public function supprimer(Stage $stage): void
    {
        $this->exiger(in_array($stage->statut, ['recue', 'refusee'], true)
            || ($stage->estImmersion() && ! $stage->attestation_reference && ! $stage->rapport_depose_le && ! $stage->evaluation()->exists()),
            'Seule une demande reçue ou refusée peut être supprimée ; un stage accepté s\'annule.');
        DB::transaction(function () use ($stage) {
            foreach ($stage->documents as $doc) {
                $this->documents->retirer($doc);
            }
            $stage->delete();
        });
        Audit::enregistrer('stage.modification', 'stage', "Suppression de la demande de stage {$stage->reference} ({$stage->nom_complet})");
    }

    /**
     * Lignes « structure d'accueil » saisies, contrôlées et mises en forme (lignes vides ignorées).
     *
     * @return list<array>
     */
    public function lignesAccueil(array $saisies): array
    {
        $lignes = [];
        $erreurs = [];
        ksort($saisies); // la validation peut changer l'ordre des lignes : on garde celui du formulaire
        foreach ($saisies as $i => $a) {
            $i = (int) $i;
            $a = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $a)
                + array_fill_keys(['direction_id', 'service_id', 'structure', 'date_debut', 'date_fin', 'encadreur'], null);
            if (! array_filter($a, fn ($v) => $v !== null && $v !== '')) {
                continue; // ligne vide
            }
            $n = $i + 1;
            if (empty($a['direction_id']) && empty($a['service_id']) && empty($a['structure'])) {
                $erreurs["affectations.$i.structure"] = "Ligne $n : choisissez une direction, un service, ou écrivez la structure.";
            }
            if (empty($a['date_debut']) || empty($a['date_fin'])) {
                $erreurs["affectations.$i.date_debut"] = "Ligne $n : indiquez les dates de début et de fin.";
            } elseif ($a['date_fin'] < $a['date_debut']) {
                $erreurs["affectations.$i.date_fin"] = "Ligne $n : la date de fin est avant la date de début.";
            }
            if (! empty($a['service_id'])) {
                $dirService = Service::whereKey($a['service_id'])->value('direction_id');
                if (! empty($a['direction_id']) && (int) $a['direction_id'] !== (int) $dirService) {
                    $erreurs["affectations.$i.service_id"] = "Ligne $n : ce service n'appartient pas à la direction choisie.";
                }
                $a['direction_id'] = $a['direction_id'] ?: $dirService;
            }
            $lignes[] = ['ordre' => count($lignes) + 1, 'direction_id' => $a['direction_id'] ?: null, 'service_id' => $a['service_id'] ?: null,
                'structure' => ($a['structure'] ?? '') ?: null, 'date_debut' => $a['date_debut'] ?? null, 'date_fin' => $a['date_fin'] ?? null,
                'encadreur' => ($a['encadreur'] ?? '') ?: null];
        }
        if ($erreurs) {
            throw ValidationException::withMessages($erreurs);
        }

        return $lignes;
    }

    private function enregistrerLignes(Stage $s, array $lignes): void
    {
        $s->affectations()->delete();
        foreach ($lignes as $l) {
            $s->affectations()->create($l);
        }
        $s->recalculerPeriode();
        $s->save();
    }

    private function exiger(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['stage' => $message]);
        }
    }
}
