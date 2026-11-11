<?php

namespace App\Support;

use App\Models\Role;
use App\Models\User;

/**
 * Rôles simplifiés (11/11/2026) : droits → rôles → utilisateurs, un seul rôle par personne.
 * Remplace les « profils » (paquets de rôles) et les droits personnalisés compte par compte.
 */
final class Roles
{
    public const DSI = 'dsi';

    public const AGENT = 'agent';

    /** Compte d'agent (« Mon espace ») : il se gère depuis Personnel › Accès des agents, pas depuis Utilisateurs. */
    public static function estAgent(User $u): bool
    {
        return $u->roles->pluck('code')->all() === [self::AGENT];
    }

    /** Le rôle du compte (un seul), ou null. */
    public static function de(User $u): ?Role
    {
        return $u->roles->first();
    }

    /** Libellé affiché pour un compte. */
    public static function affichage(User $u): string
    {
        return $u->roles->pluck('nom')->implode(', ') ?: 'Aucun rôle';
    }

    public static function estVerrouille(Role $r): bool
    {
        return in_array($r->code, CataloguePermissions::VERROUILLES, true);
    }

    /** Le rôle contient-il un droit « de son service » (le service de la personne est alors obligatoire) ? */
    public static function exigeService(Role $r): bool
    {
        return $r->permissions()->whereIn('code', CataloguePermissions::DROITS_DE_SERVICE)->exists();
    }

    /** Rôles proposés dans la fiche d'un compte : tous, sauf « Agent » (comptes créés depuis Personnel). */
    public static function attribuables()
    {
        return Role::where('code', '!=', self::AGENT)->withCount('permissions')->orderByRaw("code = 'dsi' desc")->orderBy('nom')->get();
    }
}
