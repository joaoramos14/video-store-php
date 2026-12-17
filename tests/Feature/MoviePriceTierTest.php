<?php

namespace Tests\Feature;

use App\Models\PriceTier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * O admin escolhe a faixa de preço no cadastro; a diária do filme vem da faixa.
 */
class MoviePriceTierTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_tiers_are_created_by_the_migration(): void
    {
        $this->assertEqualsCanonicalizing(['Lançamento', 'Catálogo', 'Clássico'], PriceTier::pluck('name')->all());
    }
}
