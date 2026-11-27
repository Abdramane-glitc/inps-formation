<?php

namespace App\Services;

use App\Enums\StatutBesoin;
use App\Exceptions\RegleMetierException;
use App\Models\ActionFormation;
use App\Models\BesoinFormation;
use App\Models\PlanAction;
use App\Models\PlanAnnuel;
use App\Models\PlanLigne;
use App\Models\PlanTriennal;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Plan de formation triennal (11/11/2026 ; plan annuel simple depuis la 1.7.0) :
 *  - la RH saisit des actions de formation pour 3 ans (partie A/B, objectif, durée, effectif, lieu et budget par année)
 *    ou y inscrit une demande acceptée ;
 *  - chaque année prévue d'une action est une ligne du plan de l'année : « Programmer » fixe les dates et crée la formation ;
 *  - le plan triennal se valide une fois, quand chaque action a au moins une année et un budget pour chacune.
 */
class PlanService
{
    public function __construct(private BesoinService $besoins, private ActionService $actions, private InscriptionService $inscriptions) {}

    public function plan(int $annee): PlanAnnuel
    {
        $p = PlanAnnuel::firstOrCreate(['annee' => $annee]);
        if (! $p->plan_triennal_id) {
            $p->plan_triennal_id = PlanTriennal::pourAnnee($annee)->id;
            $p->save();
        }

        return $p;
    }

    /**
     * Crée ou modifie une action et ses années. $d['annees'][année] = [effectif, periode, lieu, montant] ; une année sans
     * effectif n'est pas prévue (sa ligne est retirée si elle existe et n'est pas programmée).
     * $budgetObligatoire faux : import d'un fichier où un budget manque (la validation du plan le signalera).
     */
    public function enregistrerAction(PlanTriennal $plan, array $d, User $u, ?PlanAction $a = null, bool $budgetObligatoire = true): PlanAction
    {
        $annees = collect($d['annees'] ?? [])->filter(fn ($x, $an) => in_array((int) $an, $plan->annees(), true) && ! empty($x['effectif']));
        if ($annees->isEmpty()) {
            throw new RegleMetierException('Indiquez l\'effectif d\'au moins une année du plan.');
        }
        $mode = $d['mode_budget'] ?? 'par_agent';
        if ($budgetObligatoire && $mode === 'par_agent' && empty($d['cout_par_agent'])) {
            throw new RegleMetierException('Indiquez le coût par agent (en FCFA) : il sert à calculer le budget de chaque année.');
        }
        if ($budgetObligatoire && $mode === 'forfait' && ($sans = $annees->filter(fn ($x) => empty($x['montant']))->keys()->all())) {
            throw new RegleMetierException('Indiquez le montant du budget pour '.implode(', ', $sans).'.');
        }

        return DB::transaction(function () use ($plan, $d, $u, $a, $annees, $mode) {
            $nouvelle = ! $a;
            $a ??= new PlanAction;
            $a->fill(array_intersect_key($d, array_flip($a->getFillable())));
            $a->mode_budget = $mode;
            $a->cout_par_agent = $mode === 'par_agent' && ! empty($d['cout_par_agent']) ? (int) $d['cout_par_agent'] : null;
            $a->plan_id = $plan->id;
            $a->cree_par ??= $u->id;
            $a->save();
            $a->load('lignes.plan');

            foreach ($plan->annees() as $an) {
                $ligne = $a->ligne($an);
                $x = $annees->get($an) ?? $annees->get((string) $an);
                if (! $x) {
                    if ($ligne) {
                        $this->retirerLigne($ligne, $u, null, false);
                    }

                    continue;
                }
                $ligne ??= new PlanLigne;
                $ligne->fill(['intitule' => $a->intitule, 'periode' => $x['periode'] ?? 'annee', 'lieu' => $x['lieu'] ?? null,
                    'nb_agents' => (int) $x['effectif'], 'montant' => $mode === 'forfait' && ! empty($x['montant']) ? (int) $x['montant'] : null,
                    'service_id' => $a->service_id, 'type' => $a->type ?? ($a->partie === 'A' ? 'interne' : 'externe'), 'organisme_id' => $a->organisme_id,
                    'observations' => $a->objectif]);
                $ligne->plan_id ??= $this->plan($an)->id;
                $ligne->plan_action_id = $a->id;
                $ligne->cree_par ??= $u->id;
                $ligne->save();
            }
            Audit::enregistrer($nouvelle ? 'plan.ajout' : 'plan.modification', 'plan', "Plan {$plan->libelle()} : « {$a->intitule} » ".($nouvelle ? 'ajoutée' : 'modifiée'),
                ['action' => $a->id, 'annees' => $annees->keys()->all(), 'apres_validation' => $plan->estValide()]);

            return $a->fresh(['lignes.plan']);
        });
    }

    /** Retire une action (toutes ses années) ; refusé si une année est déjà programmée ou vient d'une demande. */
    public function retirerAction(PlanAction $a, User $u): void
    {
        $a->load('lignes.plan');
        if ($a->lignes->contains(fn ($l) => $l->formation()->exists() || $l->besoin_id)) {
            throw new RegleMetierException('Une année de cette action est déjà programmée ou vient d\'une demande : retirez-la depuis le plan de l\'année.');
        }
        DB::transaction(function () use ($a, $u) {
            foreach ($a->lignes as $l) {
                $this->retirerLigne($l, $u, null, false);
            }
            $a->delete();
            Audit::enregistrer('plan.retrait', 'plan', "Plan {$a->plan->libelle()} : « {$a->intitule} » retirée");
            $this->annulerValidationSiVide($a->plan);
        });
    }

    /** Retire une année d'une action (ligne sans formation) ; une demande liée redevient « Envoyée » (motif obligatoire). */
    public function retirerLigne(PlanLigne $l, User $u, ?string $motif, bool $journal = true): void
    {
        if ($l->formation()->exists()) {
            throw new RegleMetierException("« {$l->intitule} » ({$l->plan->annee}) est déjà programmée : annulez ou supprimez d'abord la formation.");
        }
        DB::transaction(function () use ($l, $u, $motif, $journal) {
            if ($l->besoin && $l->besoin->statut === StatutBesoin::AuPlan) {
                $this->besoins->transition($l->besoin, 'retrait_plan', $u, $motif ?: null);
            }
            $l->besoin_id = null; // libère la demande (clé unique)
            $l->save();
            $l->delete();
            if ($journal) {
                Audit::enregistrer('plan.retrait', 'plan', "Plan {$l->plan->annee} : « {$l->intitule} » retirée", ['ligne' => $l->id, 'motif' => $motif]);
                // Une action qui n'a plus aucune année disparaît du plan triennal
                if ($l->action && $l->action->lignes()->doesntExist()) {
                    $l->action->delete();
                }
                $this->annulerValidationSiVide($l->plan->triennal ?? PlanTriennal::pourAnnee($l->plan->annee));
            }
        });
    }

    /** La RH accepte une demande en l'inscrivant au plan : une action d'une année, avec son budget (dates fixées plus tard). */
    public function inscrireDemande(BesoinFormation $b, int $annee, array $d, User $u): PlanLigne
    {
        return DB::transaction(function () use ($b, $annee, $d, $u) {
            $libelle = PlanLigne::PERIODES[$d['periode']] ?? $d['periode'];
            $this->besoins->transition($b, 'inscription_plan', $u, trim("Plan {$annee}, période prévue : {$libelle}. ".($d['commentaire'] ?? '')));
            $plan = $this->plan($annee)->triennal;
            $effectif = $b->agents()->count() ?: ($b->nb_participants ?: 1);
            $a = $this->enregistrerAction($plan, ['partie' => $d['partie'] ?? 'B', 'intitule' => $b->intitule, 'objectif' => $b->contexte,
                'service_id' => $b->service_id, 'direction_id' => $b->direction_id ?? $b->service?->direction_id, 'mode_budget' => $d['mode_budget'],
                'cout_par_agent' => $d['cout_par_agent'] ?? null,
                'annees' => [$annee => ['effectif' => $effectif, 'periode' => $d['periode'], 'montant' => $d['montant'] ?? null]]], $u);
            $l = $a->ligne($annee);
            $l->besoin_id = $b->id;
            $l->save();

            return $l;
        });
    }

    /**
     * Programme une ligne : crée la formation aux dates et heures indiquées ; si la ligne vient d'une demande, la demande passe
     * « Formation programmée » et ses agents sont inscrits. Renvoie la formation et les agents non inscrits.
     *
     * @return array{0: ActionFormation, 1: list<string>}
     */
    public function programmer(PlanLigne $l, array $d, User $u): array
    {
        if ($l->formation()->whereHas('session', fn ($q) => $q->where('statut', '!=', 'annulee'))->exists()) {
            throw new RegleMetierException('Cette ligne du plan est déjà programmée.');
        }

        return DB::transaction(function () use ($l, $d, $u) {
            $b = $l->besoin;
            $avecDemande = $b && in_array($b->statut, [StatutBesoin::AuPlan, StatutBesoin::Acceptee], true);
            $organisme = $d['organisme_id'] ?? $l->organisme_id;
            $a = $this->actions->creerFormation([
                'intitule' => $l->intitule, 'description' => $l->observations,
                'type' => $organisme ? 'externe' : ($l->type ?: 'interne'), 'organisme_id' => $organisme,
                'date_debut' => $d['date_debut'], 'date_fin' => $d['date_fin'], 'heure_debut' => $d['heure_debut'] ?? null, 'heure_fin' => $d['heure_fin'] ?? null,
                'lieu' => $d['lieu'] ?? $l->lieu,
                'places' => max(1, $b?->agents()->count() ?? 0, (int) $l->nb_agents), 'ligne_plan_id' => $l->id,
            ], $u, $avecDemande ? $b : null);
            $refus = [];
            if ($avecDemande && $b->agents()->exists()) {
                $refus = $this->inscriptions->inscrire($a->session()->firstOrFail(), $b->agents()->pluck('agents.id')->all(), $u)['refus'];
            }
            Audit::enregistrer('plan.programmation', 'plan', "Plan {$l->plan->annee} : « {$l->intitule} » programmée ({$a->reference})", ['ligne' => $l->id]);

            return [$a, $refus];
        });
    }

    /** Un plan validé dont on a retiré toutes les actions n'est plus validé (2.5.1). */
    public function annulerValidationSiVide(PlanTriennal $p): void
    {
        if (! $p->estValide() || $p->actions()->exists()) {
            return;
        }
        $avant = $p->valide_le->format('d/m/Y');
        $p->forceFill(['valide_le' => null, 'valide_par' => null, 'commentaire_validation' => null])->save();
        Audit::enregistrer('plan.validation_annulee', 'plan', "Plan {$p->libelle()} : validation du {$avant} effacée (plus aucune action au plan)");
    }

    /** Une seule validation pour les 3 ans : chaque action doit avoir au moins une année et un budget pour chacune. */
    public function valider(PlanTriennal $p, User $u, ?string $commentaire): PlanTriennal
    {
        $actions = $p->actions()->with('lignes.plan', 'lignes.action')->get();
        if ($actions->isEmpty()) {
            throw new RegleMetierException('Le plan est vide : ajoutez au moins une action avant de le valider.');
        }
        $incompletes = $actions->filter(fn (PlanAction $a) => $a->manques());
        if ($incompletes->isNotEmpty()) {
            throw new RegleMetierException($incompletes->count().' action(s) sans budget complet, à compléter avant la validation : '
                .$incompletes->take(5)->map(fn ($a) => '« '.mb_strimwidth($a->intitule, 0, 60, '…').' » ('.implode(', ', $a->manques()).')')->implode(' ; ')
                .($incompletes->count() > 5 ? ' ; …' : '').'.');
        }
        $p->valide_le = now();
        $p->valide_par = $u->id;
        $p->commentaire_validation = $commentaire ? mb_substr($commentaire, 0, 1000) : null;
        $p->save();
        Audit::enregistrer('plan.validation', 'plan', "Plan triennal {$p->libelle()} validé", ['actions' => $actions->count(), 'budget' => $actions->sum(fn ($a) => $a->budgetTotal())]);

        return $p;
    }

    /**
     * Totaux par partie et par année : effectif et budget prévus ; formations terminées et agents formés.
     *
     * @return array<string, array<int|string, array{effectif:int, budget:int, actions:int, terminees:int, formes:int}>>
     */
    public function totaux(PlanTriennal $p, $actions): array
    {
        $vide = fn () => ['effectif' => 0, 'budget' => 0, 'actions' => 0, 'terminees' => 0, 'formes' => 0];
        $t = [];
        foreach ([...array_keys(PlanAction::PARTIES), 'total'] as $partie) {
            foreach ([...$p->annees(), 'total'] as $an) {
                $t[$partie][$an] = $vide();
            }
        }
        foreach ($actions as $a) {
            foreach ($a->lignes as $l) {
                $an = $l->plan?->annee;
                if (! in_array($an, $p->annees(), true)) {
                    continue;
                }
                $termine = $l->etat() === 'terminee';
                $formes = $termine ? $l->formation->session->inscriptions()->where('resultat', 'achevee')->count() : 0;
                foreach ([$a->partie, 'total'] as $partie) {
                    foreach ([$an, 'total'] as $col) {
                        $t[$partie][$col]['effectif'] += (int) $l->nb_agents;
                        $t[$partie][$col]['budget'] += (int) $l->budget();
                        $t[$partie][$col]['actions']++;
                        $t[$partie][$col]['terminees'] += $termine ? 1 : 0;
                        $t[$partie][$col]['formes'] += $formes;
                    }
                }
            }
        }

        return $t;
    }
}
