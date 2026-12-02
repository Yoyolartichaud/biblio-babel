<?php

namespace App\Filament\Resources\TexteBanniResource;

use App\Filament\Resources\TexteBanniResource;
use App\Services\Moderation;
use Babel\Moteur\Erreur\ErreurMoteur;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListeTextesBannis extends ListRecords
{
    protected static string $resource = TexteBanniResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('declarer')
                ->label('Déclarer un texte banni')
                ->icon('heroicon-o-plus')
                ->schema([
                    Textarea::make('texte')->required()->rows(3)->helperText('Il sera normalisé (F3) avant d\'être enregistré.'),
                    TextInput::make('motif')->maxLength(500),
                ])
                ->action(function (array $data) {
                    try {
                        $banni = app(Moderation::class)->declarer($data['texte'], $data['motif'] ?? null);
                        Notification::make()->title('Texte banni appliqué : « '.$banni->texte.' »')->success()->send();
                    } catch (ErreurMoteur $e) {
                        Notification::make()->title($e->erreurs()[0]->message)->danger()->send();
                    }
                }),
        ];
    }
}
