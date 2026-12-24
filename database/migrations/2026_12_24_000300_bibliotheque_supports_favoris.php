<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 24/12/2026 : bibliothèque, étapes 4 et 5.
 *  - supports de formation : documents de la bibliothèque rattachés à une formation (visibles par ses participants) ;
 *  - favoris de chaque utilisateur ; compteur de consultations (lectures et téléchargements).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('action_ressource', function (Blueprint $t) {
            $t->id();
            $t->foreignId('action_id')->constrained('actions_formation')->cascadeOnDelete();
            $t->foreignId('ressource_id')->constrained('ressources')->cascadeOnDelete();
            $t->foreignId('ajoute_par')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->unique(['action_id', 'ressource_id']);
        });

        Schema::create('ressource_favoris', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('ressource_id')->constrained('ressources')->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['user_id', 'ressource_id']);
        });

        Schema::table('ressources', function (Blueprint $t) {
            $t->unsignedInteger('consultations')->default(0)->after('document_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('action_ressource');
        Schema::dropIfExists('ressource_favoris');
        Schema::table('ressources', fn (Blueprint $t) => $t->dropColumn('consultations'));
    }
};
