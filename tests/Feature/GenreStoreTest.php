<?php

namespace Tests\Feature;

use App\Models\Genre;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Testa o cadastro de gênero via JSON usado pela tela de cadastro de filme.
 */
class GenreStoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_json_request_creates_the_genre_and_returns_it(): void
    {
        $this->actingAs($this->admin())
            ->postJson(route('admin.genres.store'), ['tmdb_id' => 10770, 'name' => 'Cinema TV'])
            ->assertCreated()
            ->assertJsonPath('tmdb_id', 10770)
            ->assertJsonPath('name', 'Cinema TV');

        $this->assertDatabaseHas('genres', ['tmdb_id' => 10770, 'name' => 'Cinema TV']);
    }

    public function test_sending_the_same_tmdb_id_twice_does_not_duplicate_the_genre(): void
    {
        $admin = $this->admin();
        $payload = ['tmdb_id' => 10770, 'name' => 'Cinema TV'];

        $this->actingAs($admin)->postJson(route('admin.genres.store'), $payload)->assertCreated();
        $this->actingAs($admin)->postJson(route('admin.genres.store'), $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tmdb_id' => 'Este gênero do TMDB já está cadastrado.']);

        $this->assertSame(1, Genre::count());
    }

    public function test_a_name_used_by_another_tmdb_id_is_refused_with_a_message(): void
    {
        Genre::factory()->create(['tmdb_id' => 1, 'name' => 'Terror']);

        $this->actingAs($this->admin())
            ->postJson(route('admin.genres.store'), ['tmdb_id' => 2, 'name' => 'Terror'])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Já existe um gênero com este nome.')
            ->assertJsonValidationErrors('name');

        $this->assertSame(1, Genre::count());
    }

    public function test_tmdb_id_and_name_are_required(): void
    {
        $this->actingAs($this->admin())
            ->postJson(route('admin.genres.store'), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['tmdb_id', 'name']);
    }

    public function test_customers_cannot_create_genres(): void
    {
        $this->actingAs($this->customer())
            ->postJson(route('admin.genres.store'), ['tmdb_id' => 28, 'name' => 'Ação'])
            ->assertForbidden();

        $this->assertSame(0, Genre::count());
    }
}
