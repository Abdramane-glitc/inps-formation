@php use App\Models\FicheProfil as F; $k = 'competences['.$i.']'; @endphp
<div class="grid gap-3 grid-cols-[2fr_1fr] rounded-md border border-filet p-3">
    <x-champ :nom="$k.'[competence]'" libelle="Compétence" :valeur="$c['competence'] ?? null" />
    <x-champ :nom="$k.'[niveau]'" libelle="Niveau" type="select" :valeur="$c['niveau'] ?? null" :options="F::NIVEAUX_COMPETENCE" vide="—" />
</div>
