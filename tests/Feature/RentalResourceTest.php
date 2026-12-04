<?php

namespace Tests\Feature;

use App\Filament\Resources\Rentals\Pages\ManageRentals;
use App\Filament\Resources\Rentals\RentalResource;
use App\Models\Rental;
use Filament\Actions\Testing\TestAction;
use Filament\Notifications\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RentalResourceTest extends TestCase
{
    use RefreshDatabase;

    /** Cria um aluguel associado a um filme e a um cliente. */
    private function rental(array $attributes = []): Rental
    {
        return Rental::factory()->create($attributes);
    }

    public function test_customers_cannot_open_the_rentals_page(): void
    {
        $this->actingAs($this->customer())
            ->get('/admin/rentals')
            ->assertForbidden();
    }

    public function test_pickup_is_offered_only_for_reservations(): void
    {
        $reserved = Rental::factory()->reserved()->create();
        $active = $this->rental();
        $returned = Rental::factory()->returned()->create();
        $cancelled = Rental::factory()->cancelled()->create();

        Livewire::actingAs($this->admin())
            ->test(ManageRentals::class)
            ->assertActionVisible(TestAction::make('pickup')->table($reserved))
            ->assertActionHidden(TestAction::make('pickup')->table($active))
            ->assertActionHidden(TestAction::make('pickup')->table($returned))
            ->assertActionHidden(TestAction::make('pickup')->table($cancelled));
    }

    public function test_confirming_pickup_starts_the_rental(): void
    {
        $rental = Rental::factory()->reserved()->create(['days' => 4]);
        $expectedDueDate = now()->addDays(4)->format('d/m/Y');

        Livewire::actingAs($this->admin())
            ->test(ManageRentals::class)
            ->callAction(TestAction::make('pickup')->table($rental))
            ->assertNotified('Retirada confirmada. Devolução prevista para ' . $expectedDueDate . '.');

        $rental->refresh();
        $this->assertSame(Rental::ACTIVE, $rental->status);
        $this->assertNotNull($rental->rented_at);
        $this->assertTrue($rental->due_at->equalTo($rental->rented_at->copy()->addDays(4)));
    }

    public function test_a_lapsed_reservation_cannot_be_picked_up(): void
    {
        $rental = Rental::factory()->lapsed()->create();

        Livewire::actingAs($this->admin())
            ->test(ManageRentals::class)
            ->callAction(TestAction::make('pickup')->table($rental))
            ->assertNotified('O prazo de retirada desta reserva terminou.');

        $this->assertSame(Rental::RESERVED, $rental->fresh()->status);
    }

    public function test_return_is_offered_only_while_the_movie_is_out(): void
    {
        $active = $this->rental();
        $late = Rental::factory()->late()->create();
        $reserved = Rental::factory()->reserved()->create();
        $returned = Rental::factory()->returned()->create();

        Livewire::actingAs($this->admin())
            ->test(ManageRentals::class)
            ->assertActionVisible(TestAction::make('giveBack')->table($active))
            ->assertActionVisible(TestAction::make('giveBack')->table($late))
            ->assertActionHidden(TestAction::make('giveBack')->table($reserved))
            ->assertActionHidden(TestAction::make('giveBack')->table($returned));
    }

    public function test_returning_on_time_has_no_late_fee(): void
    {
        $rental = $this->rental(['total_price' => 30, 'days' => 3]);

        Livewire::actingAs($this->admin())
            ->test(ManageRentals::class)
            ->callAction(TestAction::make('giveBack')->table($rental))
            ->assertNotified('Devolução registrada com sucesso!');

        $rental->refresh();
        $this->assertSame(Rental::RETURNED, $rental->status);
        $this->assertEquals('0.00', $rental->late_fee);
    }

    public function test_returning_late_shows_the_fee(): void
    {
        $this->travelTo(now()->startOfDay());
        $rental = Rental::factory()->late()->create([
            'total_price' => 30,
            'days' => 3,
            'due_at' => now()->subDays(3)->addMinute(),
        ]);

        Livewire::actingAs($this->admin())
            ->test(ManageRentals::class)
            ->callAction(TestAction::make('giveBack')->table($rental))
            ->assertNotified(
                Notification::make()
                    ->title('Devolução registrada com sucesso!')
                    ->body('Multa por atraso: R$ 45,00')
                    ->success(),
            );

        $rental->refresh();
        $this->assertSame(Rental::RETURNED, $rental->status);
        $this->assertEquals('45.00', $rental->late_fee);
    }

    public function test_the_navigation_badge_counts_reservations(): void
    {
        Rental::factory()->reserved()->count(2)->create();
        $this->rental();

        $this->assertSame('2', RentalResource::getNavigationBadge());

        Rental::query()->delete();
        $this->assertNull(RentalResource::getNavigationBadge());
    }
}
