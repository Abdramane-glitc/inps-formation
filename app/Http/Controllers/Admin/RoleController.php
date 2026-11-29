<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Services\Audit;
use App\Support\CataloguePermissions;
use App\Support\Roles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Rôles et droits (11/11/2026), réservé à l'administrateur : les droits sont donnés aux rôles, les rôles aux utilisateurs
 * (un seul rôle par personne). L'administrateur crée, modifie et supprime les rôles ; « Administrateur » (tous les droits) et « Agent »
 * ne se modifient ni ne se suppriment ; un rôle encore attribué ne se supprime pas. Tout est journalisé.
 */
class RoleController extends Controller
{
    public function index(): View
    {
        $roles = Role::with('permissions:id,code')->withCount(['users', 'users as actifs_count' => fn ($q) => $q->where('actif', true)])
            ->orderByRaw("code = 'dsi' desc")->orderByRaw("code = 'agent'")->orderBy('nom')->get();
        $permissions = Permission::where('code', '!=', 'espace.personnel')->orderBy('module')->orderBy('id')->get()->groupBy('module');

        return view('admin.roles.index', ['roles' => $roles, 'permissions' => $permissions]);
    }

    public function create(): View
    {
        return view('admin.roles.form', ['role' => new Role, 'coches' => collect(), 'droits' => CataloguePermissions::droitsAttribuables()]);
    }

    public function store(Request $r): RedirectResponse
    {
        $d = $this->valider($r);
        $role = DB::transaction(function () use ($d) {
            $role = new Role(['code' => $this->codeLibre($d['nom']), 'nom' => $d['nom'], 'description' => $d['description'] ?? null]);
            $role->systeme = false;
            $role->save();
            $role->permissions()->sync(Permission::whereIn('code', $d['droits'] ?? [])->pluck('id'));
            Audit::enregistrer('role.creation', $role, "Création du rôle « {$role->nom} »", ['droits' => $d['droits'] ?? []]);

            return $role;
        });

        return redirect()->route('admin.roles.index')->with('succes', "Rôle « {$role->nom} » créé. Attribuez-le aux comptes dans « Utilisateurs ».");
    }

    public function edit(Role $role): View
    {
        return view('admin.roles.form', ['role' => $role, 'coches' => $role->permissions()->pluck('code'), 'droits' => CataloguePermissions::droitsAttribuables(),
            'nbComptes' => $role->users()->count()]);
    }

    public function update(Request $r, Role $role): RedirectResponse
    {
        abort_if(Roles::estVerrouille($role), 403, 'Ce rôle ne se modifie pas.');
        $d = $this->valider($r, $role);
        $avant = $role->permissions()->pluck('code')->all();
        DB::transaction(function () use ($role, $d, $avant) {
            $role->fill(['nom' => $d['nom'], 'description' => $d['description'] ?? null])->save();
            $role->permissions()->sync(Permission::whereIn('code', $d['droits'] ?? [])->pluck('id'));
            Audit::enregistrer('role.modification', $role, "Modification du rôle « {$role->nom} »", [
                'ajoutes' => array_values(array_diff($d['droits'] ?? [], $avant)), 'retires' => array_values(array_diff($avant, $d['droits'] ?? []))]);
        });

        return redirect()->route('admin.roles.index')->with('succes', "Rôle « {$role->nom} » enregistré : les comptes qui l'ont ont maintenant ces droits.");
    }

    public function destroy(Role $role): RedirectResponse
    {
        abort_if(Roles::estVerrouille($role), 403, 'Ce rôle ne se supprime pas.');
        if ($role->users()->exists()) {
            return back()->with('erreur', "Impossible : le rôle « {$role->nom} » est encore attribué à {$role->users()->count()} compte(s). Changez d'abord leur rôle.");
        }
        DB::transaction(function () use ($role) {
            Audit::enregistrer('role.suppression', $role, "Suppression du rôle « {$role->nom} »", ['droits' => $role->permissions()->pluck('code')->all()]);
            $role->permissions()->detach();
            $role->delete();
        });

        return redirect()->route('admin.roles.index')->with('succes', 'Rôle supprimé.');
    }

    private function valider(Request $r, ?Role $role = null): array
    {
        $attribuables = collect(CataloguePermissions::droitsAttribuables())->flatMap(fn ($g) => array_keys($g))->all();

        return $r->validate([
            'nom' => ['required', 'string', 'max:100', Rule::unique('roles', 'nom')->ignore($role?->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'droits' => ['nullable', 'array'],
            'droits.*' => ['string', Rule::in($attribuables)],
        ], ['nom.unique' => 'Un rôle porte déjà ce nom.', 'droits.*.in' => 'Ce droit ne peut pas être donné à un rôle (réservé à l\'administrateur).'],
            ['nom' => 'nom du rôle']);
    }

    /** Code technique tiré du nom (« Assistante RH » → « assistante_rh »), rendu unique. */
    private function codeLibre(string $nom): string
    {
        $base = Str::limit(Str::slug($nom, '_'), 40, '') ?: 'role';
        $code = $base;
        for ($i = 2; Role::where('code', $code)->exists(); $i++) {
            $code = $base.'_'.$i;
        }

        return $code;
    }
}
