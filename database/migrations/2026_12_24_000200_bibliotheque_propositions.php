<?php

use App\Support\CataloguePermissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 24/12/2026 : bibliothèque, étape 3. Le responsable de structure propose un document ; la RH le publie ou le refuse
 * avec un motif. Nouveaux statuts « proposee » et « refusee » (colonne texte existante).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ressources', function (Blueprint $t) {
            $t->foreignId('propose_par')->nullable()->after('cree_par')->constrained('users')->nullOnDelete();
            $t->text('motif_refus')->nullable()->after('propose_par');
            $t->timestamp('refusee_le')->nullable()->after('motif_refus');
            $t->foreignId('refusee_par')->nullable()->after('refusee_le')->constrained('users')->nullOnDelete();
        });

        $maintenant = now();
        [$module, $libelle, $sensible] = CataloguePermissions::PERMISSIONS['bibliotheque.proposer'];
        DB::table('permissions')->updateOrInsert(['code' => 'bibliotheque.proposer'], ['module' => $module, 'libelle' => $libelle, 'sensible' => $sensible, 'created_at' => $maintenant, 'updated_at' => $maintenant]);
        $pid = DB::table('permissions')->where('code', 'bibliotheque.proposer')->value('id');
        foreach (DB::table('roles')->whereIn('code', ['dsi', 'chef_service'])->pluck('id') as $rid) {
            DB::table('permission_role')->insertOrIgnore(['role_id' => $rid, 'permission_id' => $pid]);
        }
        Cache::forget('personnalisations');
    }

    public function down(): void
    {
        Schema::table('ressources', function (Blueprint $t) {
            $t->dropConstrainedForeignId('propose_par');
            $t->dropConstrainedForeignId('refusee_par');
            $t->dropColumn(['motif_refus', 'refusee_le']);
        });
        $pid = DB::table('permissions')->where('code', 'bibliotheque.proposer')->value('id');
        if ($pid) {
            DB::table('permission_role')->where('permission_id', $pid)->delete();
            DB::table('permissions')->where('id', $pid)->delete();
        }
    }
};
