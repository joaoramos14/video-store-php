<?php

namespace Tests\Feature;

use App\Filament\Resources\Rentals\Pages\ManageRentals;
use App\Models\Movie;
use App\Models\Rental;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Abas da lista de aluguéis do admin que dependem de prazo ou de desvios do fluxo.
 */
class AdminRentalFilterTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $title = fn (string $t) => Movie::factory()->create(['title' => $t])->id;

        Rental::factory()->reserved()->create(['movie_id' => $title('Reserva Aberta')]);
        Rental::factory()->lapsed()->create(['movie_id' => $title('Reserva Vencida')]);
        Rental::factory()->expired()->create(['movie_id' => $title('Reserva Expirada')]);
        Rental::factory()->cancelled()->create(['movie_id' => $title('Reserva Cancelada')]);
    }

    public function test_cancelled_tab_lists_only_cancelled_reservations(): void
    {
        $cancelled = Rental::where('status', Rental::CANCELLED)->get();
        $others = Rental::where('status', '!=', Rental::CANCELLED)->get();

        Livewire::actingAs($this->admin())
            ->test(ManageRentals::class)
            ->set('activeTab', Rental::CANCELLED)
            ->assertCanSeeTableRecords($cancelled)
            ->assertCanNotSeeTableRecords($others);
    }

    public function test_expired_tab_lists_only_reservations_marked_as_expired(): void
    {
        $expired = Rental::where('status', Rental::EXPIRED)->get();
        $others = Rental::where('status', '!=', Rental::EXPIRED)->get();

        Livewire::actingAs($this->admin())
            ->test(ManageRentals::class)
            ->set('activeTab', Rental::EXPIRED)
            ->assertCanSeeTableRecords($expired)
            ->assertCanNotSeeTableRecords($others);
    }

    public function test_lapsed_reservation_stays_in_reserved_tab_until_the_command_runs(): void
    {
        $component = Livewire::actingAs($this->admin())->test(ManageRentals::class);
        $reserved = Rental::whereDisplayStatus(Rental::RESERVED)->get();
        $component->set('activeTab', Rental::RESERVED)->assertCanSeeTableRecords($reserved);

        $this->artisan('rentals:expire-reservations')->assertSuccessful();

        $component->set('activeTab', Rental::RESERVED)
            ->assertCanSeeTableRecords(Rental::whereDisplayStatus(Rental::RESERVED)->get())
            ->assertCanNotSeeTableRecords(Rental::where('status', Rental::EXPIRED)->get());
        $component->set('activeTab', Rental::EXPIRED)
            ->assertCanSeeTableRecords(Rental::whereDisplayStatus(Rental::EXPIRED)->get());
    }

    public function test_late_tab_lists_active_rentals_past_the_due_date(): void
    {
        Rental::factory()->create(['movie_id' => Movie::factory()->create(['title' => 'Dentro do Prazo'])->id]);
        Rental::factory()->late()->create(['movie_id' => Movie::factory()->create(['title' => 'Prazo Vencido'])->id]);

        $late = Rental::whereDisplayStatus(Rental::LATE)->get();
        $active = Rental::whereDisplayStatus(Rental::ACTIVE)->get();
        $component = Livewire::actingAs($this->admin())->test(ManageRentals::class);

        $component->set('activeTab', Rental::LATE)
            ->assertCanSeeTableRecords($late)
            ->assertCanNotSeeTableRecords($active);
        $component->set('activeTab', Rental::ACTIVE)
            ->assertCanSeeTableRecords($active)
            ->assertCanNotSeeTableRecords($late);
    }

    public function test_sql_filter_matches_display_status_for_every_state(): void
    {
        $this->freezeTime();

        Rental::factory()->create();
        Rental::factory()->late()->create();
        Rental::factory()->returned()->create();
        // Reserva no limite do prazo: continua "reservada" até o comando agendado rodar
        Rental::factory()->reserved()->create(['reserved_until' => now()]);

        foreach (Rental::DISPLAY_STATES as $state) {
            $expected = Rental::all()->filter(fn (Rental $r) => $r->displayStatus() === $state)->pluck('id')->sort()->values();
            $actual = Rental::whereDisplayStatus($state)->pluck('id')->sort()->values();

            $this->assertEquals($expected, $actual, "Estado {$state}");
        }
    }

    public function test_the_new_tabs_are_shown(): void
    {
        Livewire::actingAs($this->admin())
            ->test(ManageRentals::class)
            ->assertSee('Reservados')
            ->assertSee('Em andamento')
            ->assertSee('Atrasados')
            ->assertSee('Devolvidos')
            ->assertSee('Cancelados')
            ->assertSee('Expirados');
    }
}
