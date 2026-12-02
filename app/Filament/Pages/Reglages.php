<?php

namespace App\Filament\Pages;

use App\Models\Bibliotheque;
use App\Models\Reglage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * A8 : nom, description, inscriptions ouvertes ou fermées. A10 : quota de l'API publique.
 * La clé du moteur et le jeton réseau n'y figurent jamais : ils sont dans la configuration du serveur.
 */
class Reglages extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?string $navigationLabel = 'Réglages';

    protected static ?string $title = 'Réglages de la bibliothèque';

    protected static ?int $navigationSort = 5;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $ici = Bibliotheque::locale();
        $this->form->fill([
            'nom' => $ici->nom,
            'description' => (string) $ici->description,
            'inscriptions' => Reglage::inscriptionsOuvertes(),
            'quota' => (int) Reglage::lire(Reglage::QUOTA_API, '60'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Identité (A8)')->description('Publiée par GET /api/v1/identite et GET /api/v1/app/infos.')->schema([
                TextInput::make('nom')->required()->maxLength(100),
                Textarea::make('description')->maxLength(1000)->rows(3),
                Toggle::make('inscriptions')->label('Inscriptions ouvertes'),
            ]),
            Section::make('Limite de débit (A10)')->schema([
                TextInput::make('quota')->label('Requêtes par minute et par adresse IP')->numeric()->required()
                    ->minValue(60)->maxValue(10000)->helperText('Le contrat impose d\'accepter au moins 60 requêtes par minute.'),
            ]),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('enregistrer')
                ->footer([Actions::make([Action::make('enregistrer')->label('Enregistrer')->submit('enregistrer')])]),
        ]);
    }

    public function enregistrer(): void
    {
        $data = $this->form->getState();
        Bibliotheque::locale()->update(['nom' => $data['nom'], 'description' => (string) ($data['description'] ?? '')]);
        Reglage::ecrire(Reglage::INSCRIPTIONS, $data['inscriptions'] ? '1' : '0');
        Reglage::ecrire(Reglage::QUOTA_API, (string) max(60, (int) $data['quota']));

        Notification::make()->title('Réglages enregistrés')->success()->send();
    }
}
