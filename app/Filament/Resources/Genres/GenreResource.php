<?php

namespace App\Filament\Resources\Genres;

use App\Filament\Resources\Genres\Pages\ManageGenres;
use App\Models\Genre;
use App\Services\TmdbClient;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class GenreResource extends Resource
{
    protected static ?string $model = Genre::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?string $modelLabel = 'gênero';

    protected static ?string $pluralModelLabel = 'gêneros';

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('tmdb_id')
                    ->label('Gênero do TMDB')
                    ->options(fn (): array => app(TmdbClient::class)->movieGenres())
                    ->searchable()
                    ->required()
                    ->live()
                    ->disableOptionWhen(fn (string $value): bool => Genre::where('tmdb_id', $value)->exists())
                    ->afterStateUpdated(function ($state, callable $set): void {
                        $set('name', app(TmdbClient::class)->movieGenres()[$state] ?? null);
                    })
                    ->helperText(fn (): string => app(TmdbClient::class)->movieGenres() === []
                        ? 'Não foi possível carregar os gêneros do TMDB. Confira a TMDB_API_KEY e a conexão e tente de novo.'
                        : 'Escolha na lista do TMDB. Gêneros já cadastrados aparecem desabilitados.')
                    ->hiddenOn('edit')
                    ->validationMessages([
                        'required' => 'Selecione um gênero válido da lista de sugestões.',
                        'unique' => 'Este gênero do TMDB já está cadastrado.',
                    ])
                    ->unique(table: 'genres', column: 'tmdb_id'),
                TextInput::make('name')
                    ->label('Nome')
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true)
                    ->validationMessages([
                        'unique' => 'Já existe um gênero com este nome.',
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        // A exclusão em massa foi omitida: excluir vários de uma vez pularia a verificação de filmes.
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Nome')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('movies_count')
                    ->label('Filmes')
                    ->counts('movies')
                    ->sortable(),
                TextColumn::make('tmdb_id')
                    ->label('TMDB')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->before(function (DeleteAction $action, Genre $record): void {
                        if ($record->movies()->exists()) {
                            Notification::make()
                                ->title('Não é possível excluir este gênero')
                                ->body('Existem filmes associados a ele.')
                                ->danger()
                                ->send();

                            // O banco também impede a exclusão (restrictOnDelete na migration de filmes), mas assim o admin recebe uma mensagem clara em vez de um erro.
                            $action->cancel();
                        }
                    }),
            ])
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageGenres::route('/'),
        ];
    }
}
