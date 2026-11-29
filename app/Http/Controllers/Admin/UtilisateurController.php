<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Models\Service;
use App\Models\User;
use App\Services\AccesAgentService;
use App\Services\Audit;
use App\Support\Roles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Gestion des comptes, réservée à l'administrateur. Depuis le 11/11/2026 : un seul rôle par compte (droits → rôles → utilisateurs),
 * plus de profils ni de droits personnalisés. Garde-fous :
 *  - personne ne change son propre rôle ni ne désactive son propre compte ;
 *  - le rôle Administrateur ne s'attribue ou ne se retire que par un détenteur de « roles.gerer » ;
 *  - le dernier compte Administrateur actif ne peut être ni désactivé ni privé de ce rôle ;
 *  - le service est obligatoire si le rôle contient un droit « de son service » ;
 *  - 26/11/2026 : un compte peut être rattaché à une direction sans service (un directeur) : il voit alors toute la direction.
 *    Pour un rôle « de son service », il faut au moins une direction.
 */
class UtilisateurController extends Controller
{
    public function index(Request $r): View
    {
        $f = $r->validate(['q' => ['nullable', 'string', 'max:100'], 'role' => ['nullable', 'string', 'exists:roles,code'], 'actif' => ['nullable', 'in:0,1']]);
        $roleProfil = $f['role'] ?? null;
        // Les comptes d'agents (2.3.0) se gèrent depuis Personnel › Accès des agents : masqués sauf filtre « Agent »
        $sansAgents = fn ($q) => $q->where(fn ($w) => $w->whereDoesntHave('roles')->orWhereHas('roles', fn ($r) => $r->where('code', '!=', 'agent')));

        return view('admin.utilisateurs.index', ['users' => User::with(['roles', 'service', 'direction', 'agent'])
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes($v, '%_').'%')->orWhere('email', 'like', '%'.addcslashes($v, '%_').'%')))
            ->when($roleProfil, fn ($q, $v) => $q->whereHas('roles', fn ($r) => $r->where('code', $v)))
            ->when($roleProfil !== 'agent', $sansAgents)
            ->when(isset($f['actif']), fn ($q) => $q->where('actif', $f['actif'] === '1'))
            ->orderBy('name')->paginate(25)->withQueryString(), 'f' => $f, 'roles' => Role::orderBy('nom')->pluck('nom', 'code')]);
    }

    public function create(): View
    {
        return view('admin.utilisateurs.form', ['u' => new User] + $this->listes());
    }

    public function store(Request $r): RedirectResponse
    {
        $d = $this->valider($r);
        $this->verifierRoleAttribuable($r->user(), (int) $d['role_id']);
        // 29/11/2026 : mot de passe provisoire de 6 chiffres, comme pour les agents ; le vrai mot de passe reste inconnu de tous
        [$u, $mdp] = DB::transaction(function () use ($d, $r) {
            $u = new User(['name' => $d['name'], 'email' => $d['email'], 'password' => Str::password(32),
                'service_id' => $d['service_id'] ?? null, 'direction_id' => $d['direction_id']]);
            $u->actif = true;
            $u->doit_changer_mot_de_passe = true;
            $u->save();
            $mdp = app(AccesAgentService::class)->attribuerProvisoire($u);
            $this->synchroniserRoles($u, [(int) $d['role_id']], $r->user());
            Audit::enregistrer('utilisateur.creation', $u, "Création du compte {$u->identifiant}", ['roles' => $u->roles()->pluck('code')->all()]);

            return [$u, $mdp];
        });

        return redirect()->route('admin.utilisateurs.edit', $u)->with('mot_de_passe_temporaire', $mdp)
            ->with('succes', 'Compte créé. Remettez à la personne son identifiant et le mot de passe provisoire.');
    }

    public function edit(User $utilisateur): View
    {
        return view('admin.utilisateurs.form', ['u' => $utilisateur->load('roles')] + $this->listes());
    }

    public function update(Request $r, User $utilisateur): RedirectResponse
    {
        if (Roles::estAgent($utilisateur->loadMissing('roles'))) {
            return back()->with('erreur', 'Le compte d\'un agent se gère depuis Personnel › Accès des agents (mot de passe) et la fiche de l\'agent.');
        }
        $d = $this->valider($r, $utilisateur);
        $soiMeme = $utilisateur->id === $r->user()->id;
        $actuels = $utilisateur->roles()->pluck('roles.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $nouveaux = [(int) $d['role_id']];
        if ($soiMeme && $nouveaux !== $actuels) {
            return back()->with('erreur', 'Vous ne pouvez pas modifier votre propre rôle.');
        }
        if ($nouveaux !== $actuels) {
            $this->verifierRoleAttribuable($r->user(), $nouveaux[0]);
            foreach ($actuels as $id) {
                $this->verifierRoleAttribuable($r->user(), $id);
            }
            $this->protegerDernierAdmin($utilisateur, $nouveaux);
        }

        DB::transaction(function () use ($utilisateur, $d, $nouveaux, $actuels, $r) {
            $utilisateur->fill(['name' => $d['name'], 'email' => $d['email'], 'service_id' => $d['service_id'] ?? null, 'direction_id' => $d['direction_id']]);
            $champs = array_keys($utilisateur->getDirty());
            $utilisateur->save();
            if ($nouveaux !== $actuels) {
                $this->synchroniserRoles($utilisateur, $nouveaux, $r->user());
                Audit::enregistrer('utilisateur.droits', $utilisateur, "Changement de rôle de {$utilisateur->identifiant}", [
                    'avant' => Role::whereIn('id', $actuels)->pluck('code')->all(), 'apres' => Role::whereIn('id', $nouveaux)->pluck('code')->all()]);
            }
            Audit::enregistrer('utilisateur.modification', $utilisateur, "Modification du compte {$utilisateur->identifiant}", ['champs' => $champs]);
        });

        return back()->with('succes', 'Compte mis à jour.');
    }

    public function activation(Request $r, User $utilisateur): RedirectResponse
    {
        $actif = $r->validate(['actif' => ['required', 'boolean']])['actif'];
        if ($utilisateur->id === $r->user()->id) {
            return back()->with('erreur', 'Vous ne pouvez pas désactiver votre propre compte.');
        }
        if (! $actif) {
            $this->protegerDernierAdmin($utilisateur, []);
        }
        $utilisateur->actif = (bool) $actif;
        $utilisateur->save();
        if (! $actif) {
            DB::table('sessions')->where('user_id', $utilisateur->id)->delete(); // déconnexion immédiate
        }
        Audit::enregistrer($actif ? 'utilisateur.activation' : 'utilisateur.desactivation', $utilisateur, ($actif ? 'Activation' : 'Désactivation')." du compte {$utilisateur->identifiant}");

        return back()->with('succes', $actif ? 'Compte activé.' : 'Compte désactivé et sessions fermées.');
    }

    public function reinitialiserMotDePasse(Request $r, User $utilisateur): RedirectResponse
    {
        if ($utilisateur->id === $r->user()->id) {
            return back()->with('erreur', 'Utilisez « Mon mot de passe » pour votre propre compte.');
        }
        // 29/11/2026 : l'ancien mot de passe est annulé (oubli, départ…) ; la personne entre avec les 6 chiffres puis choisit le sien
        $utilisateur->forceFill(['password' => Hash::make(Str::password(32)), 'doit_changer_mot_de_passe' => true, 'remember_token' => Str::random(60)])->save();
        $mdp = app(AccesAgentService::class)->attribuerProvisoire($utilisateur);
        DB::table('sessions')->where('user_id', $utilisateur->id)->delete();
        Audit::enregistrer('utilisateur.reinitialisation_mot_de_passe', $utilisateur, "Mot de passe provisoire attribué à {$utilisateur->identifiant}");

        return back()->with('mot_de_passe_temporaire', $mdp)->with('succes', 'Mot de passe provisoire attribué : l\'ancien ne fonctionne plus.');
    }

    private function valider(Request $r, ?User $u = null): array
    {
        $d = $r->validate([
            'name' => ['required', 'string', 'max:190'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($u?->id)],
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')->where(fn ($q) => $q->where('code', '!=', Roles::AGENT))],
            'direction_id' => ['nullable', 'integer', 'exists:directions,id'],
            'service_id' => ['nullable', 'integer', 'exists:services,id'],
        ], ['role_id.required' => 'Choisissez le rôle du compte.'], ['role_id' => 'rôle', 'service_id' => 'service', 'direction_id' => 'direction']);
        // Le service, s'il est choisi, fixe la direction ; sans service, le compte est rattaché à toute la direction (26/11/2026)
        $d['direction_id'] = $this->directionDuService($d['service_id'] ?? null) ?? ($d['direction_id'] ?? null);
        $role = Role::find($d['role_id']);
        if (empty($d['service_id']) && empty($d['direction_id']) && Roles::exigeService($role)) {
            throw ValidationException::withMessages(['service_id' => "Choisissez au moins la direction pour le rôle « {$role->nom} » : il donne accès aux agents et aux demandes de « son service » (ou de toute la direction si aucun service n'est choisi)."]);
        }

        return $d;
    }

    private function directionDuService(?int $serviceId): ?int
    {
        return $serviceId ? Service::whereKey($serviceId)->value('direction_id') : null;
    }

    /** Le rôle Administrateur (gestion des comptes et des rôles) ne s'attribue ou ne se retire que par un détenteur de « roles.gerer ». */
    private function verifierRoleAttribuable(User $acteur, int $roleId): void
    {
        if (! $acteur->aPermission('roles.gerer') && Role::whereKey($roleId)->where('code', Roles::DSI)->exists()) {
            abort(403, 'Seul l\'administrateur peut attribuer ou retirer le rôle Administrateur.');
        }
    }

    /** Le dernier compte actif ayant un rôle Administrateur (code dsi) ne peut être ni désactivé ni privé de ce rôle. */
    private function protegerDernierAdmin(User $u, array $nouveauxRoles): void
    {
        $admins = Role::where('code', Roles::DSI)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (! $admins || ! $u->roles()->whereIn('roles.id', $admins)->exists() || array_intersect($admins, $nouveauxRoles)) {
            return;
        }
        $autres = User::where('actif', true)->whereKeyNot($u->id)->whereHas('roles', fn ($q) => $q->whereIn('roles.id', $admins))->count();
        if ($autres === 0) {
            abort(422, 'Impossible : ce compte est le dernier compte Administrateur actif.');
        }
    }

    private function synchroniserRoles(User $u, array $ids, User $par): void
    {
        $u->roles()->sync(collect($ids)->mapWithKeys(fn ($id) => [$id => ['attribue_le' => now(), 'attribue_par' => $par->id]])->all());
        $u->viderCachePermissions();
    }

    private function listes(): array
    {
        return ['services' => Service::actifs()->with('direction')->get(), 'roles' => Roles::attribuables()];
    }
}
