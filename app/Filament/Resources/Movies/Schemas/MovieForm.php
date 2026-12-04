<?php

namespace App\Filament\Resources\Movies\Schemas;

use App\Exceptions\TmdbException;
use App\Models\Genre;
use App\Services\TmdbClient;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class MovieForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Buscar no TMDB')
                    ->description('Escolha um filme para preencher os dados automaticamente.')
                    ->visibleOn('create')
                    ->schema([
                        Select::make('tmdb_search')
                            ->label('Filme no TMDB')
                            ->dehydrated(false)
                            ->searchable()
                            ->live()
                            ->getSearchResultsUsing(function (string $search): array {
                                try {
                                    return collect(app(TmdbClient::class)->searchMovies($search))
                                        ->mapWithKeys(fn (array $movie): array => [
                                            $movie['id'] => $movie['title'] . ($movie['year'] ? " ({$movie['year']})" : ''),
                                        ])->all();
                                } catch (TmdbException $exception) {
                                    Notification::make()->title($exception->getMessage())->danger()->send();

                                    return [];
                                }
                            })
                            ->getOptionLabelUsing(fn ($value, Get $get): ?string => $get('title'))
                            ->afterStateUpdated(function ($state, Set $set): void {
                                if (blank($state)) {
                                    return;
                                }

                                try {
                                    $movie = app(TmdbClient::class)->movieDetails((int) $state);
                                } catch (TmdbException $exception) {
                                    Notification::make()->title($exception->getMessage())->danger()->send();

                                    return;
                                }

                                foreach (['tmdb_id', 'title', 'director', 'synopsis', 'year', 'duration', 'cover'] as $field) {
                                    $set($field, $movie[$field]);
                                }

                                $mainGenre = $movie['genres'][0] ?? null;
                                if (! $mainGenre) {
                                    $set('genre_id', null);
                                    $set('missing_genre_tmdb_id', null);
                                    $set('missing_genre_name', null);

                                    return;
                                }

                                $genre = Genre::where('tmdb_id', $mainGenre['id'])->first();
                                if ($genre) {
                                    $set('genre_id', $genre->id);
                                    $set('missing_genre_tmdb_id', null);
                                    $set('missing_genre_name', null);
                                } else {
                                    $set('genre_id', null);
                                    $set('missing_genre_tmdb_id', $mainGenre['id']);
                                    $set('missing_genre_name', $mainGenre['name']);
                                }
                            }),
                        Hidden::make('tmdb_id')
                            ->unique(ignoreRecord: true)
                            ->validationMessages(['unique' => 'Este filme do TMDB já está cadastrado.']),
                        Hidden::make('missing_genre_tmdb_id')->dehydrated(false),
                        Hidden::make('missing_genre_name')->dehydrated(false),
                    ]),
                Section::make('Dados do filme')
                    ->columns(2)
                    ->schema([
                        TextInput::make('title')->label('Título')->required()->maxLength(255)->columnSpanFull(),
                        TextInput::make('director')->label('Diretor')->maxLength(255),
                        TextInput::make('year')->label('Ano')->numeric()->integer()->required()->minValue(1888)->maxValue(now()->year),
                        TextInput::make('duration')->label('Duração')->numeric()->integer()->required()->minValue(1)->suffix('min'),
                        Textarea::make('synopsis')->label('Sinopse')->rows(5)->columnSpanFull(),
                        TextInput::make('cover')->label('Capa (URL)')->url()->maxLength(255)->columnSpanFull()->helperText('Preenchida pela busca no TMDB.'),
                    ]),
                Section::make('Locadora')
                    ->columns(3)
                    ->schema([
                        Select::make('genre_id')
                            ->relationship('genre', 'name')
                            ->label('Gênero')
                            ->searchable()
                            ->preload()
                            ->required()
                            ->helperText(fn (Get $get): ?string => filled($get('missing_genre_name'))
                                ? 'O gênero principal deste filme no TMDB é "' . $get('missing_genre_name') . '", que ainda não está cadastrado.'
                                : null)
                            ->hintAction(Action::make('createGenreFromTmdb')
                                ->label(fn (Get $get): string => 'Cadastrar ' . $get('missing_genre_name') . ' e usar')
                                ->visible(fn (Get $get): bool => filled($get('missing_genre_tmdb_id')))
                                ->action(function (Get $get, Set $set): void {
                                    $tmdbId = (int) $get('missing_genre_tmdb_id');
                                    $name = (string) $get('missing_genre_name');
                                    // Procura pelo ID antes de validar o nome, inclusive gêneros sem ID TMDB.
                                    $genre = Genre::where('tmdb_id', $tmdbId)->first();

                                    if (! $genre && Genre::where('name', $name)->exists()) {
                                        Notification::make()->title('Já existe um gênero com este nome.')->danger()->send();

                                        return;
                                    }

                                    $genre ??= Genre::create(['tmdb_id' => $tmdbId, 'name' => $name]);
                                    $set('genre_id', $genre->id);
                                    $set('missing_genre_tmdb_id', null);
                                    $set('missing_genre_name', null);
                                    Notification::make()->title('Gênero cadastrado e selecionado.')->success()->send();
                                })),
                        Select::make('price_tier_id')
                            ->relationship('priceTier', 'name', modifyQueryUsing: fn ($query) => $query->orderByDesc('daily_price'))
                            ->label('Faixa de preço')
                            ->required()
                            ->preload()
                            ->getOptionLabelFromRecordUsing(fn ($record): string => $record->name . ' · R$ ' . number_format($record->daily_price, 2, ',', '.') . '/dia'),
                        TextInput::make('stock')->label('Estoque')->numeric()->integer()->required()->minValue(0)->default(1),
                    ]),
            ]);
    }
}
