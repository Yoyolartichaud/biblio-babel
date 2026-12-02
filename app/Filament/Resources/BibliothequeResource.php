<?php

namespace App\Filament\Resources;

use App\Filament\Resources\BibliothequeResource\EtatDuReseau;
use App\Models\Bibliotheque;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * A9 : l'état du réseau. Lien avec l'annuaire, bibliothèques qui répondent, clés qui ont changé
 * (les adresses enregistrées vers un pair dont la clé a changé ne désignent plus les mêmes textes).
 */
class BibliothequeResource extends Resource
{
    protected static ?string $model = Bibliotheque::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static ?string $navigationLabel = 'État du réseau';

    protected static ?string $modelLabel = 'bibliothèque';

    protected static ?int $navigationSort = 4;

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('est_locale', 'desc')
            ->columns([
                TextColumn::make('nom')->description(fn (Bibliotheque $b) => $b->identifiant)->searchable(['nom', 'identifiant']),
                IconColumn::make('est_locale')->label('Ici')->boolean(),
                TextColumn::make('url_actuelle')->label('URL')->fontFamily('mono')->limit(40)->placeholder('—'),
                TextColumn::make('etat')->badge()->state(fn (Bibliotheque $b) => $b->est_locale ? 'en_ligne' : $b->etat)
                    ->color(fn (string $state) => match ($state) {
                        'en_ligne' => 'success', 'hors_ligne' => 'danger', default => 'gray'
                    }),
                TextColumn::make('echecs_consecutifs')->label('Échecs de suite')->numeric(),
                TextColumn::make('dernier_contact_le')->label('Dernier contact')->since()->placeholder('—'),
                TextColumn::make('vue_annuaire_le')->label('Vue à l\'annuaire')->since()->placeholder('—'),
                TextColumn::make('cle_changee_le')->label('Clé changée')->dateTime('d/m/Y H:i')->placeholder('—')
                    ->color('danger')->weight('bold'),
                TextColumn::make('empreinte_cle')->label('Empreinte')->fontFamily('mono')->limit(12)->copyable()->placeholder('—'),
            ]);
    }

    public static function canCreate(): bool
    {
        return false; // les pairs viennent de l'annuaire
    }

    public static function getPages(): array
    {
        return ['index' => EtatDuReseau::route('/')];
    }
}
