<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FrenchValidationTest extends TestCase
{
    use RefreshDatabase;

    public function test_validation_messages_are_in_french(): void
    {
        app()->setLocale('fr');

        $this->postJson('/api/v1/register', [])
            ->assertStatus(422)
            ->assertJsonPath('errors.name.0', 'Le champ nom est obligatoire.')
            ->assertJsonPath('message', 'Le champ nom est obligatoire. (et 3 autres erreurs)');
    }
}
