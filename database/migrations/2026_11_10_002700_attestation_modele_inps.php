<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Attestation au modèle de l'INPS (10/11/2026), d'après les attestations de stage fournies par l'utilisateur :
 *  - civilité de l'agent (Monsieur / Madame), facultative : la liste du personnel n'en contient pas ;
 *  - réglages du bloc de signature (« P/LE DIRECTEUR GENERAL P/O », titre et nom du signataire) et ville.
 * Les valeurs déjà saisies ne sont jamais écrasées.
 */
return new class extends Migration
{
    /** [clé, valeur par défaut, libellé, aide] — groupe « institution », type texte. */
    public const PARAMETRES = [
        ['institution.signataire_formule', 'P/LE DIRECTEUR GENERAL P/O', 'Formule de délégation au-dessus de la signature',
            'Imprimée sur les attestations au-dessus du titre du signataire. Exemple : « P/LE DIRECTEUR GENERAL P/O ».'],
        ['institution.signataire_nom', null, 'Nom du signataire des attestations',
            'Imprimé sous le titre du signataire. Exemple : « MADAME … » ou « M. … ». Laisser vide pour signer à la main.'],
        ['institution.ville', 'Bamako', 'Ville (« Fait à … »)', 'Imprimée en haut à droite des attestations : « Bamako, le … ».'],
    ];

    public const AIDE_TITRE = ['Exemple : « Le Directeur des Ressources humaines ». Imprimé sur les convocations et les attestations.',
        'Titre du signataire, imprimé sur les convocations et les attestations. Exemple : « LA DIRECTRICE DES RESSOURCES HUMAINES ».'];

    public function up(): void
    {
        if (! Schema::hasColumn('agents', 'civilite')) {
            Schema::table('agents', function (Blueprint $t) {
                $t->string('civilite', 10)->nullable()->after('prenom'); // M | Mme
            });
        }
        foreach (self::PARAMETRES as [$cle, $valeur, $libelle, $aide]) {
            DB::table('parametres')->insertOrIgnore(['cle' => $cle, 'valeur' => $valeur, 'type' => 'string', 'groupe' => 'institution',
                'libelle' => $libelle, 'aide' => $aide, 'a_valider_inps' => false, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('parametres')->where('cle', 'institution.signataire_attestation')->where('aide', self::AIDE_TITRE[0])
            ->update(['aide' => self::AIDE_TITRE[1], 'libelle' => 'Titre du signataire des attestations']);
        Cache::forget('parametres.tous');
    }

    public function down(): void
    {
        if (Schema::hasColumn('agents', 'civilite')) {
            Schema::table('agents', fn (Blueprint $t) => $t->dropColumn('civilite'));
        }
        DB::table('parametres')->whereIn('cle', array_column(self::PARAMETRES, 0))->delete();
        DB::table('parametres')->where('cle', 'institution.signataire_attestation')->where('aide', self::AIDE_TITRE[1])
            ->update(['aide' => self::AIDE_TITRE[0], 'libelle' => 'Qualité du signataire des attestations']);
        Cache::forget('parametres.tous');
    }
};
