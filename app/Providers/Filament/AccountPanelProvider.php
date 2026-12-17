<?php

namespace App\Providers\Filament;

use App\Filament\SiteIdentity;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/** Painel dos clientes: só as telas de login e cadastro. O site em si continua em Blade. */
class AccountPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return SiteIdentity::apply($panel)
            ->id('account')
            ->path('account')
            ->login()
            ->registration()
            ->authenticatedRoutes(function (): void {
                // O painel não tem páginas: quem já está logado e cai em /account vai para o catálogo.
                // Também é o destino padrão do Filament depois do login e do cadastro.
                Route::get('/', fn () => redirect()->route('movies.index'))->name('home');
            })
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
