<?php

namespace Tests\Unit;

use App\Enums\StatutBesoin;
use App\Enums\StatutInscription;
use App\Enums\StatutPresence;
use App\Support\CataloguePermissions;
use PHPUnit\Framework\TestCase;

class EnumsTest extends TestCase
{
    public function test_libelles_francais_pour_chaque_statut(): void
    {
        foreach ([StatutBesoin::class, StatutInscription::class, StatutPresence::class] as $e) {
            foreach ($e::cases() as $c) {
                $this->assertNotSame('', $c->libelle());
                $this->assertNotSame('', $c->couleur());
            }
            $this->assertCount(count($e::cases()), $e::options());
        }
        $this->assertSame('À compléter', StatutBesoin::ACompleter->libelle());
    }

    public function test_roles_proposes_ne_referencent_que_des_permissions_existantes(): void
    {
        foreach (CataloguePermissions::ROLES as $code => [, , $perms]) {
            foreach ($perms as $p) {
                $this->assertArrayHasKey($p, CataloguePermissions::PERMISSIONS, "$code → $p");
            }
        }
        $this->assertSame(['dsi', 'responsable_drh', 'chef_service', 'agent'], array_keys(CataloguePermissions::ROLES), 'Rôles de départ (11/11/2026).');
        foreach (CataloguePermissions::ANCIENS_ROLES as $code => [, , $perms]) {
            foreach ($perms as $p) {
                $this->assertArrayHasKey($p, CataloguePermissions::PERMISSIONS, "$code → $p");
            }
        }
        // Seul le rôle « dsi » détient tous les droits (décision du 10/11/2026) ; aucun autre rôle n'est universel
        foreach (CataloguePermissions::ROLES as $code => [, , $perms]) {
            $this->assertLessThan(count(CataloguePermissions::PERMISSIONS), count($perms), $code);
        }
        $this->assertNotContains('espace.personnel', CataloguePermissions::tousLesDroits());
        $this->assertContains('utilisateurs.gerer', CataloguePermissions::tousLesDroits());
        $this->assertCount(count(CataloguePermissions::PERMISSIONS) - count(CataloguePermissions::HORS_DSI), CataloguePermissions::tousLesDroits());
    }
}
