<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plan triennal (décision de l'utilisateur du 11/11/2026, d'après le plan 2025-2027 de l'INPS) :
 *  - un plan couvre 3 ans et se valide une seule fois ;
 *  - il contient des actions de formation (partie A : formateurs internes ; B : cabinets privés) avec objectif, durée,
 *    direction concernée et budget (coût par agent × effectif, ou montant fixe par année) ;
 *  - pour chaque année, l'action a une ligne dans le plan de l'année (plan_annuel_lignes) : effectif, période, lieu,
 *    montant. Les lignes gardent tout ce qui existait (programmation, demande liée, état).
 * Reprise : chaque plan annuel existant est rangé dans le plan triennal qui contient son année ; chaque ligne devient une
 * action (partie A si interne, sinon B), budget à compléter. Les validations annuelles ne sont pas reprises : le plan
 * triennal se valide une fois, quand toutes les actions ont un budget.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('plans_triennaux', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('annee_debut')->unique();
            $t->unsignedSmallInteger('annee_fin');
            $t->timestamp('valide_le')->nullable();
            $t->foreignId('valide_par')->nullable()->constrained('users')->nullOnDelete();
            $t->string('commentaire_validation', 1000)->nullable();
            $t->timestamps();
        });
        Schema::create('plan_triennal_actions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('plan_id')->constrained('plans_triennaux')->restrictOnDelete();
            $t->char('partie', 1)->default('B'); // A : formateurs internes ; B : cabinets privés
            $t->string('numero', 10)->nullable();
            $t->string('intitule', 500);
            $t->text('objectif')->nullable();
            $t->unsignedSmallInteger('duree_jours')->nullable();
            $t->foreignId('direction_id')->nullable()->constrained('directions')->nullOnDelete();
            $t->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
            $t->string('type', 20)->nullable();
            $t->foreignId('organisme_id')->nullable()->constrained('organismes')->nullOnDelete();
            $t->string('mode_budget', 10)->default('par_agent'); // par_agent | forfait
            $t->unsignedBigInteger('cout_par_agent')->nullable(); // FCFA
            $t->text('observations')->nullable();
            $t->foreignId('cree_par')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->softDeletes();
            $t->index(['plan_id', 'partie']);
        });
        Schema::table('plans_annuels', function (Blueprint $t) {
            $t->foreignId('plan_triennal_id')->nullable()->after('annee')->constrained('plans_triennaux')->nullOnDelete();
        });
        Schema::table('plan_annuel_lignes', function (Blueprint $t) {
            $t->foreignId('plan_action_id')->nullable()->after('plan_id')->constrained('plan_triennal_actions')->nullOnDelete();
            $t->string('lieu', 100)->nullable()->after('periode');
            $t->unsignedBigInteger('montant')->nullable()->after('nb_agents'); // FCFA, budget fixe de l'année
            $t->string('intitule', 500)->change();
        });

        // Reprise des plans annuels existants
        $maintenant = now();
        $repris = 0;
        foreach (DB::table('plans_annuels')->orderBy('annee')->get() as $p) {
            $debut = 2025 + 3 * (int) floor(($p->annee - 2025) / 3);
            $tri = DB::table('plans_triennaux')->where('annee_debut', '<=', $p->annee)->where('annee_fin', '>=', $p->annee)->value('id')
                ?? DB::table('plans_triennaux')->insertGetId(['annee_debut' => $debut, 'annee_fin' => $debut + 2, 'created_at' => $maintenant, 'updated_at' => $maintenant]);
            DB::table('plans_annuels')->where('id', $p->id)->update(['plan_triennal_id' => $tri]);
            foreach (DB::table('plan_annuel_lignes')->where('plan_id', $p->id)->whereNull('deleted_at')->get() as $l) {
                $action = DB::table('plan_triennal_actions')->insertGetId(['plan_id' => $tri, 'partie' => $l->type === 'interne' ? 'A' : 'B',
                    'intitule' => $l->intitule, 'service_id' => $l->service_id, 'type' => $l->type, 'organisme_id' => $l->organisme_id,
                    'mode_budget' => 'forfait', 'observations' => $l->observations, 'cree_par' => $l->cree_par,
                    'created_at' => $l->created_at ?? $maintenant, 'updated_at' => $maintenant]);
                DB::table('plan_annuel_lignes')->where('id', $l->id)->update(['plan_action_id' => $action]);
                $repris++;
            }
        }
        DB::table('audit_logs')->insert(['action' => 'migration.plan_triennal', 'created_at' => $maintenant,
            'description' => "Plan triennal : {$repris} formation(s) du plan annuel reprise(s) comme actions (budget à compléter avant la validation du plan triennal)."]);
    }

    public function down(): void
    {
        Schema::table('plan_annuel_lignes', function (Blueprint $t) {
            $t->dropConstrainedForeignId('plan_action_id');
            $t->dropColumn(['lieu', 'montant']);
        });
        Schema::table('plans_annuels', fn (Blueprint $t) => $t->dropConstrainedForeignId('plan_triennal_id'));
        Schema::dropIfExists('plan_triennal_actions');
        Schema::dropIfExists('plans_triennaux');
    }
};
