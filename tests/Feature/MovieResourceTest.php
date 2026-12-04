<?php

namespace Tests\Feature;

use App\Filament\Resources\Movies\Pages\CreateMovie;
use App\Filament\Resources\Movies\Pages\EditMovie;
use App\Filament\Resources\Movies\Pages\ListMovies;
use App\Models\Genre;
use App\Models\Movie;
use App\Models\PriceTier;
use App\Models\Rental;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class MovieResourceTest extends TestCase
{
    use RefreshDatabase;

    /** Dados válidos para o formulário de filme. */
    private function movieData(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Matrix',
            'director' => 'Lana Wachowski',
            'year' => 1999,
            'duration' => 136,
            'synopsis' => 'Um programador descobre a realidade.',
            'cover' => 'https://image.tmdb.org/t/p/w500/matrix.jpg',
            'genre_id' => Genre::factory()->create()->id,
            'price_tier_id' => PriceTier::query()->firstOrFail()->id,
            'stock' => 2,
        ], $overrides);
    }

    /** Resposta de detalhes compatível com o formato usado pelo cliente do TMDB. */
    private function tmdbMovie(array $overrides = []): array
    {
        return array_replace_recursive([
            'id' => 603,
            'title' => 'Matrix',
            'release_date' => '1999-03-30',
            'runtime' => 136,
            'overview' => 'Um programador descobre a realidade.',
            'poster_path' => '/matrix.jpg',
            'genres' => [['id' => 28, 'name' => 'Ação']],
            'credits' => ['crew' => [['job' => 'Director', 'name' => 'Lana Wachowski']]],
        ], $overrides);
    }

    public function test_customers_cannot_open_the_movies_page(): void
    {
        $this->actingAs($this->customer())
            ->get('/admin/movies')
            ->assertForbidden();
    }

    public function test_the_table_lists_movies(): void
    {
        $movies = Movie::factory()->count(2)->create();

        Livewire::actingAs($this->admin())
            ->test(ListMovies::class)
            ->assertCanSeeTableRecords($movies);
    }

    public function test_admin_creates_a_movie_with_a_price_tier(): void
    {
        $tier = PriceTier::query()->firstOrFail();
        $data = $this->movieData(['price_tier_id' => $tier->id]);

        Livewire::actingAs($this->admin())
            ->test(CreateMovie::class)
            ->fillForm($data)
            ->call('create')
            ->assertHasNoFormErrors();

        $movie = Movie::query()->where('title', 'Matrix')->firstOrFail();
        $this->assertSame($tier->id, $movie->price_tier_id);
        $this->assertSame($tier->id, $movie->priceTier->id);
    }

    public function test_the_price_tier_is_required(): void
    {
        Livewire::actingAs($this->admin())
            ->test(CreateMovie::class)
            ->fillForm($this->movieData(['price_tier_id' => null]))
            ->call('create')
            ->assertHasFormErrors(['price_tier_id' => 'required']);

        $this->assertDatabaseCount('movies', 0);
    }

    public function test_the_cover_must_be_a_url(): void
    {
        Livewire::actingAs($this->admin())
            ->test(CreateMovie::class)
            ->fillForm($this->movieData(['cover' => '/m.jpg']))
            ->call('create')
            ->assertHasFormErrors(['cover' => 'url']);

        $this->assertDatabaseCount('movies', 0);
    }

    public function test_the_year_cannot_be_in_the_future(): void
    {
        Livewire::actingAs($this->admin())
            ->test(CreateMovie::class)
            ->fillForm($this->movieData(['year' => now()->year + 1]))
            ->call('create')
            ->assertHasFormErrors(['year' => 'max']);

        $this->assertDatabaseCount('movies', 0);
    }

    public function test_a_tmdb_movie_cannot_be_added_twice(): void
    {
        Movie::factory()->create(['tmdb_id' => 157336]);

        Livewire::actingAs($this->admin())
            ->test(CreateMovie::class)
            ->fillForm($this->movieData(['tmdb_id' => 157336]))
            ->call('create')
            ->assertHasFormErrors(['tmdb_id' => 'unique']);

        $this->assertSame(1, Movie::where('tmdb_id', 157336)->count());
    }

    public function test_choosing_a_tmdb_movie_fills_the_form(): void
    {
        config(['services.tmdb.key' => 'test']);
        Http::fake(['*' => Http::response($this->tmdbMovie())]);
        $genre = Genre::factory()->create(['tmdb_id' => 28, 'name' => 'Ação']);

        Livewire::actingAs($this->admin())
            ->test(CreateMovie::class)
            ->set('data.tmdb_search', 603)
            ->assertSchemaStateSet([
                'tmdb_id' => 603,
                'title' => 'Matrix',
                'director' => 'Lana Wachowski',
                'year' => 1999,
                'duration' => 136,
                'synopsis' => 'Um programador descobre a realidade.',
                'cover' => 'https://image.tmdb.org/t/p/w500/matrix.jpg',
                'genre_id' => $genre->id,
            ]);
    }

    public function test_a_missing_genre_can_be_created_and_selected(): void
    {
        config(['services.tmdb.key' => 'test']);
        Http::fake(['*' => Http::response($this->tmdbMovie())]);

        Livewire::actingAs($this->admin())
            ->test(CreateMovie::class)
            ->set('data.tmdb_search', 603)
            ->assertSchemaStateSet(['genre_id' => null, 'missing_genre_tmdb_id' => 28, 'missing_genre_name' => 'Ação'])
            ->callFormComponentAction('genre_id', 'createGenreFromTmdb')
            ->assertNotified('Gênero cadastrado e selecionado.')
            ->assertSchemaStateSet(['missing_genre_tmdb_id' => null, 'missing_genre_name' => null]);

        $genre = Genre::where('tmdb_id', 28)->firstOrFail();
        $this->assertSame('Ação', $genre->name);
        $this->assertDatabaseHas('genres', ['id' => $genre->id, 'tmdb_id' => 28, 'name' => 'Ação']);
    }

    public function test_the_hint_action_refuses_a_name_used_by_another_genre(): void
    {
        config(['services.tmdb.key' => 'test']);
        Http::fake(['*' => Http::response($this->tmdbMovie())]);
        Genre::factory()->create(['tmdb_id' => 99, 'name' => 'Ação']);

        Livewire::actingAs($this->admin())
            ->test(CreateMovie::class)
            ->set('data.tmdb_search', 603)
            ->callFormComponentAction('genre_id', 'createGenreFromTmdb')
            ->assertNotified('Já existe um gênero com este nome.');

        $this->assertSame(1, Genre::where('name', 'Ação')->count());
        $this->assertDatabaseMissing('genres', ['tmdb_id' => 28]);
    }

    public function test_the_hint_action_refuses_a_name_used_by_a_genre_without_tmdb_id(): void
    {
        config(['services.tmdb.key' => 'test']);
        Http::fake(['*' => Http::response($this->tmdbMovie([
            'genres' => [['id' => 37, 'name' => 'Faroeste']],
        ]))]);
        Genre::factory()->create(['tmdb_id' => null, 'name' => 'Faroeste']);

        Livewire::actingAs($this->admin())
            ->test(CreateMovie::class)
            ->set('data.tmdb_search', 603)
            ->callFormComponentAction('genre_id', 'createGenreFromTmdb')
            ->assertNotified('Já existe um gênero com este nome.');

        $this->assertSame(1, Genre::where('name', 'Faroeste')->count());
        $this->assertDatabaseMissing('genres', ['tmdb_id' => 37]);
    }

    public function test_a_tmdb_error_is_shown_as_a_notification(): void
    {
        config(['services.tmdb.key' => 'test']);
        Http::fake(['*' => Http::response(['status_code' => 34], 404)]);

        Livewire::actingAs($this->admin())
            ->test(CreateMovie::class)
            ->set('data.tmdb_search', 603)
            ->assertNotified('Filme não encontrado no TMDB.');
    }

    public function test_editing_saves_changes(): void
    {
        $movie = Movie::factory()->create(['title' => 'Matrix antigo']);

        Livewire::actingAs($this->admin())
            ->test(EditMovie::class, ['record' => $movie->getRouteKey()])
            ->fillForm(['title' => 'Matrix atualizado'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('movies', ['id' => $movie->id, 'title' => 'Matrix atualizado']);
    }

    public function test_a_movie_with_rentals_cannot_be_deleted(): void
    {
        $movie = Movie::factory()->create();
        Rental::factory()->create(['movie_id' => $movie->id]);

        Livewire::actingAs($this->admin())
            ->test(ListMovies::class)
            ->callAction(TestAction::make('delete')->table($movie))
            ->assertNotified('Não é possível excluir este filme');

        $this->assertDatabaseHas('movies', ['id' => $movie->id]);
    }

    public function test_a_movie_without_rentals_can_be_deleted(): void
    {
        $movie = Movie::factory()->create();

        Livewire::actingAs($this->admin())
            ->test(ListMovies::class)
            ->callAction(TestAction::make('delete')->table($movie));

        $this->assertDatabaseMissing('movies', ['id' => $movie->id]);
    }
}
