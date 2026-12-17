<?php

namespace App\Services;

use App\Exceptions\TmdbException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Acesso à API do TMDB: chave, idioma, tempo limite e SSL ficam só aqui.
 * searchMovies() e movieDetails() lançam TmdbException com a mensagem pronta para o admin.
 * movieGenres() devolve [] em caso de falha, e só get() deixa ConnectionException passar.
 */
class TmdbClient
{
    private const API = 'https://api.themoviedb.org/3';

    private const IMG = 'https://image.tmdb.org/t/p';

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
            ->get(self::API.$path, [
                'api_key' => config('services.tmdb.key'),
                'language' => 'pt-BR',
                ...$query,
            ]);
    }

    /** Busca filmes e devolve uma lista curta para seleção no formulário. */
    public function searchMovies(string $query): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }

        $response = $this->request('/search/movie', ['query' => $query]);

        return collect($response->json()['results'] ?? [])->take(8)->map(fn ($movie) => [
            'id' => $movie['id'],
            'title' => $movie['title'] ?? '',
            'year' => substr($movie['release_date'] ?? '', 0, 4) ?: null,
            'poster' => ! empty($movie['poster_path']) ? self::IMG.'/w92'.$movie['poster_path'] : null,
        ])->values()->all();
    }

    /** Retorna os detalhes do filme no formato usado pelo cadastro de filmes. */
    public function movieDetails(int $id): array
    {
        $movie = $this->request("/movie/{$id}", ['append_to_response' => 'credits'])->json();
        $director = collect($movie['credits']['crew'] ?? [])->firstWhere('job', 'Director')['name'] ?? null;

        return [
            'tmdb_id' => $movie['id'],
            'title' => $movie['title'] ?? '',
            'director' => $director,
            'synopsis' => $movie['overview'] ?? '',
            'year' => (int) substr($movie['release_date'] ?? '', 0, 4) ?: null,
            'duration' => $movie['runtime'] ?? null,
            'cover' => ! empty($movie['poster_path']) ? self::IMG.'/w500'.$movie['poster_path'] : null,
            // Mantém a ordem do TMDB; o primeiro gênero é o principal.
            'genres' => collect($movie['genres'] ?? [])->map(fn ($genre) => [
                'id' => $genre['id'],
                'name' => $genre['name'] ?? '',
            ])->values()->all(),
        ];
    }

    /** Faz uma chamada ao TMDB e converte falhas em mensagens para o administrador. */
    private function request(string $path, array $query = []): Response
    {
        if (! $this->hasKey()) {
            throw new TmdbException('Configure a TMDB_API_KEY no .env para usar o TMDB.');
        }

        try {
            $response = $this->get($path, $query);
        } catch (ConnectionException) {
            throw new TmdbException('Não foi possível consultar o TMDB agora.');
        }

        if (! $response->successful()) {
            $message = match ($response->status()) {
                401 => 'O TMDB recusou a chave. Confira a TMDB_API_KEY no .env.',
                404 => $path !== '/search/movie' ? 'Filme não encontrado no TMDB.' : 'O TMDB não respondeu como esperado. Tente novamente.',
                default => 'O TMDB não respondeu como esperado. Tente novamente.',
            };

            throw new TmdbException($message);
        }

        return $response;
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
