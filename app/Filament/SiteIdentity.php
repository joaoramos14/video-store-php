<?php

namespace App\Filament;

use Filament\Panel;
use Filament\Support\Colors\Color;

class SiteIdentity
{
    /** Aplica a identidade visual compartilhada do site a um painel Filament. */
    public static function apply(Panel $panel): Panel
    {
        return $panel
            ->darkMode(true, isForced: true)
            ->colors([
                'primary' => Color::hex('#53c7ff'),
                'gray' => [
                    50 => Color::convertToOklch('#e7ebef'),
                    100 => Color::convertToOklch('#d9e0e6'),
                    200 => Color::convertToOklch('#c6cfd9'),
                    300 => Color::convertToOklch('#b2bfcc'),
                    400 => Color::convertToOklch('#99aabb'),
                    500 => Color::convertToOklch('#667788'),
                    600 => Color::convertToOklch('#556677'),
                    700 => Color::convertToOklch('#445566'),
                    800 => Color::convertToOklch('#2c3440'),
                    900 => Color::convertToOklch('#1b2229'),
                    950 => Color::convertToOklch('#14181c'),
                ],
            ])
            ->font('Instrument Sans')
            ->brandLogo(fn () => view('filament.brand'))
            ->brandLogoHeight('2rem')
            ->viteTheme('resources/css/filament/theme.css');
    }
}
