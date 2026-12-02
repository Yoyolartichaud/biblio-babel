<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SignalementResource\ListeSignalements;
use App\Models\Signalement;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * A4 : la file des signalements. Masquer, c'est dater masque_le (règle 14) ;
 * le signalement traité garde qui a décidé, et quand. On ne masque jamais une page.
 */
class SignalementResource extends Resource
{
    protected static ?string $model = Signalement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static ?string $modelLabel = 'signalement';

    protected static ?int $navigationSort = 2;

    public static function getNavigationBadge(): ?string
    {
        $n = Signalement::where('statut', 'en_attente')->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['annotation.utilisateur', 'collection.utilisateur', 'lienCourt', 'auteur', 'traitePar']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('cree_le')
            ->columns([
                TextColumn::make('type')->label('Contenu')->badge()->state(fn (Signalement $s) => $s->type()),
                TextColumn::make('extrait')->label('Ce qui est publié')->wrap()->state(fn (Signalement $s) => match (true) {
                    $s->annotation !== null => Str::limit($s->annotation->contenu, 140).' — '.$s->annotation->utilisateur->pseudo,
                    $s->collection !== null => $s->collection->nom.' — '.$s->collection->utilisateur->pseudo,
                    $s->lienCourt !== null => '/l/'.$s->lienCourt->slug.($s->lienCourt->passage ? ' « '.Str::limit($s->lienCourt->passage, 60).' »' : ''),
                    default => '(supprimé)',
                }),
                TextColumn::make('motif')->wrap()->limit(100),
                TextColumn::make('auteur.pseudo')->label('Signalé par')->placeholder('un visiteur'),
                TextColumn::make('etat_contenu')->label('Contenu')->state(fn (Signalement $s) => $s->contenu()?->masque_le ? 'masqué' : 'visible')
                    ->badge()->color(fn (string $state) => $state === 'masqué' ? 'danger' : 'success'),
                TextColumn::make('statut')->badge()->color(fn (string $state) => match ($state) {
                    'en_attente' => 'warning', 'traite' => 'success', default => 'gray',
                }),
                TextColumn::make('traitePar.pseudo')->label('Décidé par')->placeholder('—'),
                TextColumn::make('cree_le')->label('Le')->dateTime('d/m/Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('statut')->options(['en_attente' => 'En attente', 'traite' => 'Traité', 'rejete' => 'Rejeté'])->default('en_attente'),
            ])
            ->recordActions([
                ActionGroup::make([
                    self::decision('masquer', 'Masquer le contenu', 'danger', Heroicon::OutlinedEyeSlash),
                    self::decision('retablir', 'Rétablir le contenu', 'success', Heroicon::OutlinedEye),
                    self::decision('rejeter', 'Rejeter le signalement', 'gray', Heroicon::OutlinedXMark),
                ]),
            ]);
    }

    private static function decision(string $nom, string $libelle, string $couleur, Heroicon $icone): Action
    {
        return Action::make($nom)->label($libelle)->color($couleur)->icon($icone)->requiresConfirmation()
            ->action(function (Signalement $s) use ($nom) {
                $contenu = $s->contenu();
                if ($nom !== 'rejeter' && $contenu) {
                    $contenu->forceFill(['masque_le' => $nom === 'masquer' ? now() : null])->save();
                }
                $s->forceFill(['statut' => $nom === 'rejeter' ? 'rejete' : 'traite', 'traite_par_id' => auth()->id(), 'traite_le' => now()])->save();
                Notification::make()->title('Signalement traité')->success()->send();
            });
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListeSignalements::route('/')];
    }
}
