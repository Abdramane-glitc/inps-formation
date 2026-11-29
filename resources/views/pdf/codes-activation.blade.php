<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8">@include('pdf._style')<style> .code { font-family: 'DejaVu Sans Mono', monospace; font-size: 12pt; font-weight: bold; letter-spacing: 1px; } </style></head><body>
@include('pdf._pied')
@include('pdf._entete', ['titre' => 'Mots de passe provisoires des agents'])
<p>Première connexion : ouvrir <strong>{{ config('app.url') }}</strong>, saisir son matricule et son mot de passe provisoire (6 chiffres),
    puis choisir son mot de passe. Chaque mot de passe provisoire sert une seule fois. Document confidentiel : à remettre à chaque agent, puis à détruire.</p>
<table>
    <thead><tr><th>Matricule</th><th>Agent</th><th>Service</th><th>Mot de passe provisoire</th><th>Valable jusqu'au</th></tr></thead>
    <tbody>@forelse ($agents as $ag)
        <tr><td>{{ $ag->matricule }}</td><td>{{ $ag->nom_complet }}</td><td>{{ $ag->service?->nom }}</td><td class="code">{{ $ag->user->code_activation_affiche }}</td><td>{{ $ag->user->code_activation_expire_le->format('d/m/Y') }}</td></tr>
    @empty
        <tr><td colspan="5">Aucun mot de passe provisoire en attente pour ces critères.</td></tr>
    @endforelse</tbody>
</table>
</body></html>
