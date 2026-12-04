<?php

namespace App\Filament\Resources\Rentals;

use App\Exceptions\RentalException;
use App\Filament\Resources\Rentals\Pages\ManageRentals;
use App\Models\Rental;
use App\Services\RentalService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RentalResource extends Resource
{
    protected static ?string $model = Rental::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static ?string $modelLabel = 'aluguel';

    protected static ?string $pluralModelLabel = 'aluguéis';

    protected static ?int $navigationSort = 3;

    protected static ?string $recordTitleAttribute = 'id';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Rental::whereDisplayStatus(Rental::RESERVED)->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Reservas aguardando retirada';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('id')
            ->columns([
                TextColumn::make('user.name')
                    ->label('Cliente')
                    ->searchable()
                    ->description(fn (Rental $record): string => $record->user->email),
                TextColumn::make('movie.title')->label('Filme')->searchable(),
                TextColumn::make('status')
                    ->label('Situação')
                    ->state(fn (Rental $record): string => $record->displayStatus())
                    ->formatStateUsing(fn (Rental $record): string => $record->displayStatusLabel())
                    ->badge()
                    ->color(fn (Rental $record): string => match ($record->displayStatus()) {
                        Rental::RESERVED => 'info',
                        Rental::ACTIVE => 'primary',
                        Rental::LATE => 'danger',
                        default => 'gray',
                    }),
                TextColumn::make('rented_at')
                    ->label('Retirada')
                    ->state(fn (Rental $record): ?string => $record->isReserved()
                        ? 'até ' . $record->reserved_until?->format('d/m H:i')
                        : $record->rented_at?->format('d/m/Y')),
                TextColumn::make('returned_at')
                    ->label('Devolução')
                    ->state(fn (Rental $record): ?string => $record->returned_at?->format('d/m/Y')
                        ?? ($record->isOut() ? 'até ' . $record->due_at?->format('d/m/Y') : null)),
                TextColumn::make('total_price')
                    ->label('Valor')
                    ->state(fn (Rental $record): string => 'R$ ' . number_format((float) $record->total_price + (float) $record->late_fee, 2, ',', '.'))
                    ->description(fn (Rental $record): ?string => (float) $record->late_fee > 0
                        ? 'multa R$ ' . number_format((float) $record->late_fee, 2, ',', '.')
                        : null),
            ])
            ->recordActions([
                Action::make('pickup')
                    ->label('Confirmar retirada')
                    ->visible(fn (Rental $record): bool => $record->isReserved())
                    ->requiresConfirmation()
                    ->modalHeading(fn (Rental $record): string => 'Confirmar retirada de ' . $record->movie->title)
                    ->modalDescription(fn (Rental $record): string => 'Cliente: ' . $record->user->name)
                    ->action(function (Rental $record): void {
                        try {
                            $rental = app(RentalService::class)->pickup($record);
                        } catch (RentalException $exception) {
                            Notification::make()->title($exception->getMessage())->danger()->send();

                            return;
                        }

                        Notification::make()
                            ->title('Retirada confirmada. Devolução prevista para ' . $rental->due_at->format('d/m/Y') . '.')
                            ->success()
                            ->send();
                    }),
                Action::make('giveBack')
                    ->label('Registrar devolução')
                    ->visible(fn (Rental $record): bool => $record->isOut())
                    ->requiresConfirmation()
                    ->modalHeading(fn (Rental $record): string => 'Registrar devolução de ' . $record->movie->title)
                    ->modalDescription(fn (Rental $record): string => 'Cliente: ' . $record->user->name)
                    ->action(function (Rental $record): void {
                        try {
                            $rental = app(RentalService::class)->giveBack($record);
                        } catch (RentalException $exception) {
                            Notification::make()->title($exception->getMessage())->danger()->send();

                            return;
                        }

                        $notification = Notification::make()->title('Devolução registrada com sucesso!')->success();
                        if ((float) $rental->late_fee > 0) {
                            $notification->body('Multa por atraso: R$ ' . number_format((float) $rental->late_fee, 2, ',', '.'));
                        }
                        $notification->send();
                    }),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageRentals::route('/'),
        ];
    }
}
