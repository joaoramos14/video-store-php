<?php

namespace App\Filament\Resources\Movies\Tables;

use App\Models\Movie;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class MoviesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                ImageColumn::make('cover')->label('')->size(40),
                TextColumn::make('title')->label('Título')->searchable()->sortable()->description(fn (Movie $record): ?string => $record->director),
                TextColumn::make('genre.name')->label('Gênero')->sortable(),
                TextColumn::make('priceTier.name')->label('Faixa')->badge(),
                TextColumn::make('year')->label('Ano')->sortable(),
                TextColumn::make('stock')->label('Estoque')->sortable()->color(fn (int $state): ?string => $state === 0 ? 'danger' : null),
            ])
            ->filters([
                SelectFilter::make('genre_id')->relationship('genre', 'name')->label('Gênero'),
                SelectFilter::make('price_tier_id')->relationship('priceTier', 'name')->label('Faixa de preço'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->before(function (DeleteAction $action, Movie $record): void {
                        if ($record->rentals()->exists()) {
                            Notification::make()
                                ->title('Não é possível excluir este filme')
                                ->body('Existem aluguéis associados a ele.')
                                ->danger()
                                ->send();

                            // O banco também impede a exclusão (restrictOnDelete em rentals.movie_id).
                            $action->cancel();
                        }
                    }),
            ])
            // Sem exclusão em massa: ela ignoraria a verificação de aluguéis associados.
            ->defaultSort('title');
    }
}
