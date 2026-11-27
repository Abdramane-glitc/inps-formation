<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Immersion des agents de l'INPS (décision de l'utilisateur du 27/11/2026) : un nouveau type de stage, « immersion »,
 * dont le stagiaire est un agent du personnel. La colonne agent_id relie l'immersion à la fiche de l'agent ;
 * elle reste vide pour les stages des personnes extérieures. Aucune donnée existante ne change.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('stages', 'agent_id')) {
            Schema::table('stages', function (Blueprint $t) {
                $t->foreignId('agent_id')->nullable()->after('type')->constrained('agents')->restrictOnDelete();
                $t->index(['agent_id', 'date_debut']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('stages', 'agent_id')) {
            Schema::table('stages', function (Blueprint $t) {
                $t->dropForeign(['agent_id']);
                $t->dropIndex(['agent_id', 'date_debut']);
                $t->dropColumn('agent_id');
            });
        }
    }
};
