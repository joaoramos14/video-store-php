<?php

namespace App\Services;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Client\ConnectionException;

/**
 * Acesso à API do TMDB: chave, idioma, tempo limite e SSL ficam só aqui.
 * Lança ConnectionException se a API não responder; quem chama decide o que mostrar.
 */
class TmdbClient
{
    private const API = 'https://api.themoviedb.org/3';

    /** Sem chave no .env a API sempre recusa. */
    public function hasKey(): bool
    {
        return (bool) config('services.tmdb.key');
    }

    public function get(string $path, array $query = []): Response
    {
        // Tempo limite para a tela não ficar travada se a API não responder
        return Http::timeout(10)
            ->withOptions(['verify' => config('services.tmdb.verify', true)])
            ->get(self::API . $path, [
                'api_key'  => config('services.tmdb.key'),
                'language' => 'pt-BR',
                ...$query,
            ]);
    }

    /**
     * Retorna os gêneros de filme do TMDB indexados pelo ID.
     * O formulário do Filament é reconstruído a cada interação do Livewire; sem cache, cada clique consultaria o TMDB.
     * A memorização por requisição depende do TmdbClient ser registrado como scoped no AppServiceProvider.
     */
    public function movieGenres(): array
    {
        // O Cache guarda o sucesso por 1 dia; once() evita repetir a chamada dentro da mesma requisição, inclusive quando há falha.
        return once(function (): array {
            if (! $this->hasKey()) {
                return [];
            }

            $cachedGenres = Cache::get('tmdb.movie-genres');
            if (is_array($cachedGenres) && $cachedGenres !== []) {
                return $cachedGenres;
            }

            try {
                $response = $this->get('/genre/movie/list');
            } catch (ConnectionException) {
                return [];
            }

            if (! $response->successful()) {
                return [];
            }

            $genres = $response->json('genres', []);
            if (! is_array($genres) || $genres === []) {
                return [];
            }

            $options = [];
            foreach ($genres as $genre) {
                if (isset($genre['id'], $genre['name'])) {
                    $options[$genre['id']] = $genre['name'];
                }
            }

            if ($options === []) {
                return [];
            }

            Cache::put('tmdb.movie-genres', $options, now()->addDay());

            return $options;
        });
    }
}
