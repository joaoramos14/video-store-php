<?php

namespace Tests\Feature;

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
}
