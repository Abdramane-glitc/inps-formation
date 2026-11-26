<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Le rôle « DSI » s'appelle « Administrateur » (décision de l'utilisateur du 26/11/2026).
 * Seuls le nom et la description affichés changent : le code technique « dsi », les droits et les comptes restent les mêmes.
 * Par prudence, rien n'est fait si le rôle a déjà un autre nom ou si un autre rôle s'appelle déjà « Administrateur ».
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('roles')->where('nom', 'Administrateur')->where('code', '!=', 'dsi')->exists()) {
            return;
        }
        DB::table('roles')->where('code', 'dsi')->where('nom', 'DSI')->update([
            'nom' => 'Administrateur',
            'description' => 'Tous les droits ; seul à gérer les comptes et les rôles.',
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('roles')->where('code', 'dsi')->where('nom', 'Administrateur')->update([
            'nom' => 'DSI',
            'description' => 'Direction des systèmes d\'information : tous les droits ; seule à gérer les comptes et les rôles.',
            'updated_at' => now(),
        ]);
    }
};
