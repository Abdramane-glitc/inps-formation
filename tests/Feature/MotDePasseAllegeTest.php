<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Tests\TestCase;

/** 10/11/2026 : mot de passe allégé à 8 caractères, avec au moins une lettre et un chiffre. */
class MotDePasseAllegeTest extends TestCase
{
    private function valide(string $mdp): bool
    {
        config(['inps.securite.mot_de_passe_compromis' => false]);

        return Validator::make(['p' => $mdp], ['p' => [Password::defaults()]])->passes();
    }

    public function test_regle_allegee(): void
    {
        config(['inps.securite.mot_de_passe_longueur' => 8]);
        $this->assertTrue($this->valide('formation2026'), 'Minuscules et chiffres suffisent.');
        $this->assertTrue($this->valide('abcd1234'), '8 caractères suffisent.');
        $this->assertFalse($this->valide('abc1234'), 'Moins de 8 caractères.');
        $this->assertFalse($this->valide('abcdefgh'), 'Pas de chiffre.');
        $this->assertFalse($this->valide('12345678'), 'Pas de lettre.');
    }
}
