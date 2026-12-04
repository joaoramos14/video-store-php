<?php

namespace Tests\Feature;

use App\Models\Movie;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Capa do filme: só URL completa (a busca no TMDB grava a URL /w500).
 */
class MovieCoverTest extends TestCase
{
    use RefreshDatabase;

    public function test_cover_url_returns_full_urls_only(): void
    {
        $this->assertSame('https://image.tmdb.org/t/p/w500/m.jpg', Movie::factory()->make(['cover' => 'https://image.tmdb.org/t/p/w500/m.jpg'])->cover_url);
        $this->assertNull(Movie::factory()->make(['cover' => '/m.jpg'])->cover_url);
        $this->assertNull(Movie::factory()->make(['cover' => null])->cover_url);
    }

}
