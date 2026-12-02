<?php

namespace App\Filament\Resources\BibliothequeResource;

use App\Filament\Resources\BibliothequeResource;
use App\Services\Reseau;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class EtatDuReseau extends ListRecords
{
    protected static string $resource = BibliothequeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('annoncer')->label('S\'annoncer à l\'annuaire')->icon('heroicon-o-megaphone')
                ->action(function () {
                    $n = app(Reseau::class)->annoncer();
                    $n === null
                        ? Notification::make()->title('Annonce impossible')->body('Secret d\'annonce absent, annuaire injoignable ou annonce refusée : voir storage/logs.')->danger()->send()
                        : Notification::make()->title("Annonce faite, {$n} pair(s)")->success()->send();
                }),
            Action::make('controler')->label('Contrôler les pairs')->icon('heroicon-o-signal')
                ->action(function () {
                    app(Reseau::class)->controlerPairs();
                    Notification::make()->title('Pairs contrôlés')->success()->send();
                }),
        ];
    }
}
