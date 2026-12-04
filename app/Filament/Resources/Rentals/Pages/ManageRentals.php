<?php

namespace App\Filament\Resources\Rentals\Pages;

use App\Filament\Resources\Rentals\RentalResource;
use App\Models\Rental;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;

class ManageRentals extends ManageRecords
{
    protected static string $resource = RentalResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    public function getTabs(): array
    {
        $tabs = [
            'all' => Tab::make('Todos'),
        ];

        $labels = [
            Rental::RESERVED => 'Reservados',
            Rental::ACTIVE => 'Em andamento',
            Rental::LATE => 'Atrasados',
            Rental::RETURNED => 'Devolvidos',
            Rental::CANCELLED => 'Cancelados',
            Rental::EXPIRED => 'Expirados',
        ];

        foreach (Rental::DISPLAY_STATES as $state) {
            $tab = Tab::make($labels[$state])
                ->modifyQueryUsing(fn ($query) => $query->whereDisplayStatus($state));

            if (in_array($state, [Rental::RESERVED, Rental::LATE], true)) {
                $tab->badge(fn (): ?string => ($count = Rental::whereDisplayStatus($state)->count()) > 0 ? (string) $count : null);
            }

            $tabs[$state] = $tab;
        }

        return $tabs;
    }
}
