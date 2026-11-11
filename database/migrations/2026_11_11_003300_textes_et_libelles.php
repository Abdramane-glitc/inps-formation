<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Textes et libellés modifiables (11/11/2026) : textes des documents, libellés du menu et des listes de choix.
 * Une ligne absente = texte d'origine (défini dans App\Support\Personnalisation).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('personnalisations')) {
            Schema::create('personnalisations', function (Blueprint $t) {
                $t->id();
                $t->string('cle', 150)->unique();
                $t->text('valeur')->nullable();
                $t->foreignId('modifie_par')->nullable()->constrained('users')->nullOnDelete();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('personnalisations');
    }
};
