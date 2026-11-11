{{-- Administration › Textes et libellés (11/11/2026) : modifier les textes sans toucher au code. --}}
@php
    use App\Support\Personnalisation as P;
    $nom = fn ($cle) => 'v['.str_replace('.', '__', $cle).']';
    $val = fn ($cle, $defaut) => $valeurs[$cle] ?? $defaut;
@endphp
<x-layout titre="Textes et libellés">
    <x-entete titre="Textes et libellés"
              sous-titre="Modifiez les textes des documents, les noms du menu et les choix des listes. Pour revenir au texte d'origine, videz le champ puis enregistrez." />

    <nav class="flex flex-wrap gap-2 mb-5 no-print" aria-label="Parties de la page">
        <a class="btn btn-secondaire btn-petit" href="#documents">Textes des documents</a>
        <a class="btn btn-secondaire btn-petit" href="#menu">Menu</a>
        <a class="btn btn-secondaire btn-petit" href="#listes">Listes de choix</a>
    </nav>

    <form method="POST" action="{{ route('admin.textes.update') }}" class="space-y-5">
        @csrf @method('PUT')

        <x-carte titre="Textes des documents (attestation et convocation)" id="documents">
            <div class="space-y-3 text-sm text-encre-2 max-w-3xl mb-5">
                <p>Les mots entre accolades sont des <strong>repères</strong> : l'application les remplace par les vraies informations
                    (exemple : <code>{agent}</code> devient « Monsieur Oumar DIARRA »). Ne changez pas l'orthographe d'un repère.</p>
                <p>Ce qui est entre <strong>crochets [ ]</strong> n'apparaît que si l'information existe. Exemple : <code>[ à {lieu}]</code>
                    s'écrit « à Bamako », ou disparaît si le lieu n'est pas connu.</p>
            </div>
            <div class="space-y-6 max-w-3xl">
                @foreach (P::TEXTES as $cle => [$libelle, $defaut, $reperes])
                    <div>
                        <x-champ :nom="$nom('texte.'.$cle)" :libelle="$libelle" :type="mb_strlen($defaut) > 60 ? 'textarea' : 'text'" :valeur="$val('texte.'.$cle, $defaut)" :attrs="['rows' => 4, 'maxlength' => 3000]" />
                        @if ($reperes)
                            <p class="aide">Repères : @foreach ($reperes as $r)<code title="{{ P::REPERES[$r] ?? '' }}">{{ '{'.$r.'}' }}</code> <span class="text-encre-3">({{ P::REPERES[$r] ?? '' }})</span>@if (! $loop->last), @endif @endforeach</p>
                        @endif
                        @if (isset($valeurs['texte.'.$cle]))
                            <details class="mt-1 text-sm"><summary class="cursor-pointer text-encre-3">Texte d'origine</summary><p class="mt-1 text-encre-2">{{ $defaut }}</p></details>
                        @endif
                    </div>
                @endforeach
            </div>
        </x-carte>

        <x-carte titre="Menu" id="menu">
            <p class="text-sm text-encre-2 mb-4 max-w-3xl">Le nom de l'application et les noms du menu de gauche. Les titres à l'intérieur des pages ne changent pas.</p>
            <div class="grille-form">
                <x-champ :nom="$nom('menu.application')" libelle="Nom de l'application" :valeur="$val('menu.application', \App\Models\Parametre::valeur('institution.sigle', 'INPS').' Formation')" :attrs="['maxlength' => 60]" />
            </div>
            <h3 class="font-semibold mt-5 mb-2">Rubriques</h3>
            <div class="grille-form">
                @foreach (P::SECTIONS as $cle => $defaut)
                    <x-champ :nom="$nom('section.'.$cle)" :libelle="'Rubrique « '.$defaut.' »'" :valeur="$val('section.'.$cle, $defaut)" :attrs="['maxlength' => 60]" />
                @endforeach
            </div>
            <h3 class="font-semibold mt-5 mb-2">Entrées du menu</h3>
            <div class="grille-form">
                @foreach (P::MENU as $cle => $defaut)
                    @continue($cle === 'application')
                    <x-champ :nom="$nom('menu.'.$cle)" :libelle="'« '.$defaut.' »'" :valeur="$val('menu.'.$cle, $defaut)" :attrs="['maxlength' => 60]" />
                @endforeach
            </div>
        </x-carte>

        <x-carte titre="Listes de choix" id="listes">
            <p class="text-sm text-encre-2 mb-4 max-w-3xl">Vous pouvez changer le texte de chaque choix. Le nombre de choix ne change pas, car l'application s'en sert pour ses règles.
                Les listes « Statuts professionnels » et « Catégories de documents », elles, se complètent dans <a href="{{ route('admin.referentiels.index', 'statut_professionnel') }}">Référentiels</a>.</p>
            <div class="space-y-5">
                @foreach ($listes as $nomListe => [$titre, $liste])
                    <fieldset>
                        <legend class="font-semibold mb-2">{{ $titre }}</legend>
                        <div class="grille-form">
                            @foreach ($liste as $code => $defaut)
                                <x-champ :nom="$nom('liste.'.$nomListe.'.'.$code)" :libelle="'Choix '.$loop->iteration.($nomListe === 'plan_parties' ? ' (partie '.$code.')' : '')" :valeur="$val('liste.'.$nomListe.'.'.$code, $defaut)" :attrs="['maxlength' => 150]" />
                            @endforeach
                        </div>
                    </fieldset>
                @endforeach
            </div>
        </x-carte>

        <div class="flex gap-3"><button class="btn btn-primaire">Enregistrer</button></div>
    </form>
</x-layout>
