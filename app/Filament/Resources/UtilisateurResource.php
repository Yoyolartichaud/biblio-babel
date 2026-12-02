<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UtilisateurResource\ListeUtilisateurs;
use App\Models\Utilisateur;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

/**
 * A1 : voir et filtrer les comptes. A2 : suspendre, rétablir, supprimer. A3 : promouvoir.
 * Pas de création ici : les membres s'inscrivent, le premier administrateur se crée en ligne de commande.
 */
class UtilisateurResource extends Resource
{
    protected static ?string $model = Utilisateur::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $modelLabel = 'compte';

    protected static ?string $pluralModelLabel = 'comptes';

    protected static ?int $navigationSort = 1;

    public static function table(Table $table): Table
    {
        $pasMoi = fn (Utilisateur $u) => $u->id !== auth()->id();

        return $table
            ->defaultSort('cree_le', 'desc')
            ->columns([
                TextColumn::make('pseudo')->searchable()->sortable(),
                TextColumn::make('email')->searchable(),
                TextColumn::make('role')->badge()->color(fn (string $state) => $state === 'admin' ? 'warning' : 'gray'),
                TextColumn::make('suspendu_le')->label('Suspendu le')->dateTime('d/m/Y H:i')->placeholder('—')->sortable(),
                TextColumn::make('derniere_connexion_le')->label('Dernière connexion')->since()->placeholder('jamais')->sortable(),
                TextColumn::make('cree_le')->label('Inscrit le')->date('d/m/Y')->sortable(),
            ])
            ->filters([
                SelectFilter::make('role')->label('Rôle')->options(['membre' => 'Membre', 'admin' => 'Administrateur']),
                TernaryFilter::make('suspendu_le')->label('Suspendu')->nullable(),
            ])
            ->recordActions([
                Action::make('suspendre')
                    ->label(fn (Utilisateur $u) => $u->estSuspendu() ? 'Rétablir' : 'Suspendre')
                    ->icon(Heroicon::OutlinedNoSymbol)
                    ->color(fn (Utilisateur $u) => $u->estSuspendu() ? 'success' : 'danger')
                    ->requiresConfirmation()
                    ->visible($pasMoi)
                    ->action(function (Utilisateur $u) {
                        $u->forceFill(['suspendu_le' => $u->estSuspendu() ? null : now()])->save();
                        if ($u->estSuspendu()) {
                            $u->tokens()->delete(); // ses sessions de l'application web sont fermées
                        }
                        Notification::make()->title($u->estSuspendu() ? 'Compte suspendu' : 'Compte rétabli')->success()->send();
                    }),
                Action::make('promouvoir')
                    ->label('Promouvoir administrateur')
                    ->icon(Heroicon::OutlinedShieldCheck)
                    ->requiresConfirmation()
                    ->visible(fn (Utilisateur $u) => ! $u->estAdmin())
                    ->action(function (Utilisateur $u) {
                        $u->forceFill(['role' => 'admin'])->save();
                        Notification::make()->title($u->pseudo.' est administrateur')->success()->send();
                    }),
                DeleteAction::make()
                    ->visible($pasMoi)
                    ->modalDescription('Ses marque-pages, collections, annotations, votes, recherches et liens courts seront effacés. Ses signalements restent, sans auteur.'),
            ]);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListeUtilisateurs::route('/')];
    }
}
