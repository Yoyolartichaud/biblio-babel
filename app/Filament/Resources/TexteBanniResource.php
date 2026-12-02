<?php

namespace App\Filament\Resources;

use App\Filament\Resources\TexteBanniResource\ListeTextesBannis;
use App\Models\Bibliotheque;
use App\Models\TexteBanni;
use App\Services\Moderation;
use Babel\Moteur\Moteur;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * A5 : déclarer un texte banni ou lever un bannissement.
 * A7 : examiner les textes relevés chez les pairs (statut « propose ») et décider de les appliquer.
 * A6 : nos textes appliqués sont publiés au réseau par GET /api/v1/textes-bannis (jeton réseau).
 */
class TexteBanniResource extends Resource
{
    protected static ?string $model = TexteBanni::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNoSymbol;

    protected static ?string $modelLabel = 'texte banni';

    protected static ?string $pluralModelLabel = 'textes bannis';

    protected static ?int $navigationSort = 3;

    protected static ?string $slug = 'textes-bannis';

    public static function getNavigationBadge(): ?string
    {
        $n = TexteBanni::where('statut', 'propose')->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function table(Table $table): Table
    {
        $locale = fn () => Bibliotheque::locale()->id;

        return $table
            ->defaultSort('cree_le', 'desc')
            ->columns([
                TextColumn::make('texte')->fontFamily('mono')->wrap()->limit(120)->searchable(),
                TextColumn::make('origine.nom')->label('Origine')
                    ->description(fn (TexteBanni $t) => $t->origine_id === $locale() ? 'déclaré ici, publié au réseau' : $t->origine->identifiant),
                TextColumn::make('motif')->wrap()->limit(80)->placeholder('—'),
                TextColumn::make('statut')->badge()->color(fn (string $state) => match ($state) {
                    'applique' => 'danger', 'propose' => 'warning', default => 'gray',
                }),
                TextColumn::make('decide_le')->label('Décidé le')->dateTime('d/m/Y H:i')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('statut')->options(['propose' => 'Proposé', 'applique' => 'Appliqué', 'rejete' => 'Rejeté ou levé']),
            ])
            ->recordActions([
                Action::make('appliquer')->label('Appliquer chez nous')->color('danger')->icon(Heroicon::OutlinedCheck)
                    ->visible(fn (TexteBanni $t) => $t->statut !== 'applique')
                    ->requiresConfirmation()
                    ->modalDescription(fn (TexteBanni $t) => 'Ici, ce texte se trouve notamment aux adresses '
                        .implode(' et ', array_map(fn ($m) => mb_substr(app(Moteur::class)->chercher($t->texte, $m), -20), ['exact', 'bruit']))
                        .' (fin d\'adresse). Ce qui est publié vers les pages qui le contiennent ne sera plus montré au public ; les pages restent lisibles.')
                    ->action(function (TexteBanni $t) {
                        app(Moderation::class)->appliquer($t);
                        Notification::make()->title('Texte banni appliqué')->success()->send();
                    }),
                Action::make('rejeter')->label('Rejeter')->color('gray')->icon(Heroicon::OutlinedXMark)
                    ->visible(fn (TexteBanni $t) => $t->statut === 'propose')
                    ->action(fn (TexteBanni $t) => $t->update(['statut' => 'rejete', 'decide_le' => now()])),
                Action::make('lever')->label('Lever le bannissement')->color('warning')->icon(Heroicon::OutlinedArrowUturnLeft)
                    ->visible(fn (TexteBanni $t) => $t->statut === 'applique')
                    ->requiresConfirmation()
                    ->action(function (TexteBanni $t) {
                        app(Moderation::class)->lever($t);
                        Notification::make()->title('Bannissement levé')->success()->send();
                    }),
            ]);
    }

    public static function canCreate(): bool
    {
        return false; // la déclaration passe par l'action « Déclarer un texte banni » (normalisation + application)
    }

    public static function getPages(): array
    {
        return ['index' => ListeTextesBannis::route('/')];
    }
}
