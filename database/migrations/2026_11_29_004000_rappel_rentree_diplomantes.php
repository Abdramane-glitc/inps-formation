<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** 29/11/2026 : date du rappel annuel « formations diplômantes à mettre à jour » (rentrée universitaire). */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('parametres')->insertOrIgnore(['cle' => 'notifications.date_rentree_diplomantes', 'valeur' => '10-01', 'type' => 'string',
            'groupe' => 'notifications', 'libelle' => 'Date du rappel « formations diplômantes à mettre à jour » (MM-JJ)',
            'aide' => 'Rentrée universitaire : le rappel part une fois par an à partir de cette date.', 'a_valider_inps' => false,
            'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('parametres.tous');
    }

    public function down(): void
    {
        DB::table('parametres')->where('cle', 'notifications.date_rentree_diplomantes')->delete();
        Cache::forget('parametres.tous');
    }
};
