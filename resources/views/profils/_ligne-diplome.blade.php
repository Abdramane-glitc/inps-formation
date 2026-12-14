@php use App\Models\FicheProfil as F; $k = 'diplomes['.$i.']'; @endphp
<div class="grid gap-3 md:grid-cols-[2fr_1fr_0.7fr_1.2fr] rounded-md border border-filet p-3">
    <x-champ :nom="$k.'[intitule]'" libelle="Intitulé du diplôme" :valeur="$d['intitule'] ?? null" />
    <x-champ :nom="$k.'[niveau]'" libelle="Niveau" type="select" :valeur="$d['niveau'] ?? null" :options="F::NIVEAUX_DIPLOME" vide="—" />
    <x-champ :nom="$k.'[annee]'" libelle="Année" :valeur="$d['annee'] ?? null" :attrs="['inputmode' => 'numeric', 'maxlength' => 4]" />
    <x-champ :nom="$k.'[reconnaissance]'" libelle="Reconnu par l'INPS ?" type="select" :valeur="$d['reconnaissance'] ?? null" :options="F::RECONNAISSANCES" vide="—" />
</div>
