<?php

namespace Tests\Feature;

use App\Filament\Resources\Genres\Pages\ManageGenres;
use App\Models\Genre;
use App\Models\Movie;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class GenreResourceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.tmdb.key' => 'test']);
        Http::fake([
            'api.themoviedb.org/*' => Http::response([
                'genres' => [
                    ['id' => 28, 'name' => 'Ação'],
                    ['id' => 27, 'name' => 'Terror'],
                ],
            ]),
        ]);
    }

    public function test_customers_cannot_open_the_genres_page(): void
    {
        $this->actingAs($this->customer())
            ->get('/admin/genres')
            ->assertForbidden();
    }

    public function test_the_table_lists_genres(): void
    {
        $genres = Genre::factory()->count(2)->create();

        Livewire::actingAs($this->admin())
            ->test(ManageGenres::class)
            ->assertCanSeeTableRecords($genres);
    }

    public function test_admin_creates_a_genre_from_tmdb(): void
    {
        Livewire::actingAs($this->admin())
            ->test(ManageGenres::class)
            ->callAction('create', [
                'tmdb_id' => 28,
                'name' => 'Ação',
            ]);

        $this->assertDatabaseHas('genres', ['tmdb_id' => 28, 'name' => 'Ação']);
    }

    public function test_choosing_a_tmdb_genre_fills_the_name(): void
    {
        Livewire::actingAs($this->admin())
            ->test(ManageGenres::class)
            ->mountAction('create')
            ->set('mountedActions.0.data.tmdb_id', 28)
            ->assertSchemaStateSet(['name' => 'Ação']);
    }

    public function test_a_repeated_name_is_refused(): void
    {
        Genre::factory()->create(['tmdb_id' => 27, 'name' => 'Terror']);

        Livewire::actingAs($this->admin())
            ->test(ManageGenres::class)
            ->callAction('create', [
                'tmdb_id' => 28,
                'name' => 'Terror',
            ])
            ->assertHasActionErrors(['name']);

        $this->assertSame(1, Genre::count());
        $this->assertDatabaseMissing('genres', ['tmdb_id' => 28]);
    }

    public function test_editing_changes_only_the_name(): void
    {
        $genre = Genre::factory()->create(['tmdb_id' => 28, 'name' => 'Ação antiga']);

        Livewire::actingAs($this->admin())
            ->test(ManageGenres::class)
            ->callAction(TestAction::make('edit')->table($genre), ['name' => 'Ação']);

        $this->assertDatabaseHas('genres', ['id' => $genre->id, 'tmdb_id' => 28, 'name' => 'Ação']);
    }

    public function test_a_genre_with_movies_cannot_be_deleted(): void
    {
        $genre = Genre::factory()->create();
        $movie = Movie::factory()->create(['genre_id' => $genre->id]);

        Livewire::actingAs($this->admin())
            ->test(ManageGenres::class)
            ->callAction(TestAction::make('delete')->table($genre))
            ->assertNotified('Não é possível excluir este gênero');

        $this->assertDatabaseHas('genres', ['id' => $genre->id]);
        $this->assertDatabaseHas('movies', ['id' => $movie->id, 'genre_id' => $genre->id]);
    }

    public function test_a_genre_without_movies_can_be_deleted(): void
    {
        $genre = Genre::factory()->create();

        Livewire::actingAs($this->admin())
            ->test(ManageGenres::class)
            ->callAction(TestAction::make('delete')->table($genre));

        $this->assertDatabaseMissing('genres', ['id' => $genre->id]);
    }
}
