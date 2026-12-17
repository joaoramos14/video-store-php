<?php

namespace Tests\Feature;

use App\Exceptions\TmdbException;
use App\Services\TmdbClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TmdbClientTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget('tmdb.movie-genres');
    }

    public function test_movie_genres_returns_an_empty_list_without_a_key(): void
    {
        config(['services.tmdb.key' => null]);

        $this->assertSame([], app(TmdbClient::class)->movieGenres());
    }

    public function test_movie_genres_returns_an_empty_list_when_the_api_fails(): void
    {
        config(['services.tmdb.key' => 'test']);
        Http::fake(['api.themoviedb.org/*' => Http::response([], 500)]);

        $this->assertSame([], app(TmdbClient::class)->movieGenres());
    }

    public function test_a_failure_is_not_cached(): void
    {
        config(['services.tmdb.key' => 'test']);
        Http::fakeSequence()
            ->push([], 500)
            ->push([
                'genres' => [
                    ['id' => 28, 'name' => 'Ação'],
                    ['id' => 27, 'name' => 'Terror'],
                ],
            ]);

        // Cada instância simula uma requisição diferente, pois once() memoriza por objeto durante a requisição.
        $failedRequest = new TmdbClient;
        $successfulRequest = new TmdbClient;

        $this->assertSame([], $failedRequest->movieGenres());
        $this->assertSame([28 => 'Ação', 27 => 'Terror'], $successfulRequest->movieGenres());
    }

    public function test_movie_genres_calls_the_api_once_per_request(): void
    {
        config(['services.tmdb.key' => 'test']);
        Http::fake(['api.themoviedb.org/*' => Http::response([], 500)]);

        $client = app(TmdbClient::class);

        $this->assertSame([], $client->movieGenres());
        $this->assertSame([], $client->movieGenres());
        Http::assertSentCount(1);
    }

    public function test_search_without_a_key_explains_what_is_missing(): void
    {
        config(['services.tmdb.key' => null]);
        Http::fake();

        $this->expectException(TmdbException::class);
        $this->expectExceptionMessage('Configure a TMDB_API_KEY no .env para usar o TMDB.');
        app(TmdbClient::class)->searchMovies('matrix');

        Http::assertNothingSent();
    }

    public function test_search_with_a_rejected_key_says_so(): void
    {
        config(['services.tmdb.key' => 'test']);
        Http::fake(['api.themoviedb.org/*' => Http::response([], 401)]);

        $this->expectException(TmdbException::class);
        $this->expectExceptionMessage('O TMDB recusou a chave. Confira a TMDB_API_KEY no .env.');
        app(TmdbClient::class)->searchMovies('matrix');
    }

    public function test_an_empty_search_does_not_call_the_api(): void
    {
        Http::fake();

        $this->assertSame([], app(TmdbClient::class)->searchMovies(" \t "));
        Http::assertNothingSent();
    }

    public function test_search_returns_a_short_list(): void
    {
        config(['services.tmdb.key' => 'test']);
        $results = [];
        for ($id = 1; $id <= 10; $id++) {
            $results[] = ['id' => $id, 'title' => "Filme {$id}", 'release_date' => '2001-01-01', 'poster_path' => '/poster.jpg'];
        }
        $results[1]['release_date'] = '';
        $results[1]['poster_path'] = null;
        Http::fake(['api.themoviedb.org/*' => Http::response(['results' => $results])]);

        $movies = app(TmdbClient::class)->searchMovies('matrix');

        $this->assertCount(8, $movies);
        $this->assertSame(['id' => 1, 'title' => 'Filme 1', 'year' => '2001', 'poster' => 'https://image.tmdb.org/t/p/w92/poster.jpg'], $movies[0]);
        $this->assertNull($movies[1]['year']);
        $this->assertNull($movies[1]['poster']);
    }

    public function test_details_list_genres_with_id_and_name_in_tmdb_order(): void
    {
        config(['services.tmdb.key' => 'test']);
        Http::fake(['api.themoviedb.org/*' => Http::response([
            'id' => 603, 'title' => 'Matrix', 'release_date' => '1999-03-30', 'runtime' => 136,
            'overview' => 'Sinopse', 'poster_path' => '/matrix.jpg',
            'genres' => [['id' => 28, 'name' => 'Ação'], ['id' => 878, 'name' => 'Ficção científica']],
            'credits' => ['crew' => [['job' => 'Director', 'name' => 'Lana Wachowski']]],
        ])]);

        $movie = app(TmdbClient::class)->movieDetails(603);

        $this->assertSame([
            'tmdb_id' => 603, 'title' => 'Matrix', 'director' => 'Lana Wachowski', 'synopsis' => 'Sinopse',
            'year' => 1999, 'duration' => 136, 'cover' => 'https://image.tmdb.org/t/p/w500/matrix.jpg',
            'genres' => [['id' => 28, 'name' => 'Ação'], ['id' => 878, 'name' => 'Ficção científica']],
        ], $movie);
    }

    public function test_details_of_an_unknown_movie_explain_it_was_not_found(): void
    {
        config(['services.tmdb.key' => 'test']);
        Http::fake(['api.themoviedb.org/*' => Http::response([], 404)]);

        $this->expectException(TmdbException::class);
        $this->expectExceptionMessage('Filme não encontrado no TMDB.');
        app(TmdbClient::class)->movieDetails(1);
    }

    public function test_details_without_a_key_explain_what_is_missing(): void
    {
        config(['services.tmdb.key' => null]);
        Http::fake();

        $this->expectException(TmdbException::class);
        $this->expectExceptionMessage('Configure a TMDB_API_KEY no .env para usar o TMDB.');
        app(TmdbClient::class)->movieDetails(603);
        Http::assertNothingSent();
    }
}
