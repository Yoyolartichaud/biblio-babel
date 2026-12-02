<?php

namespace Tests\Unit;

use App\Babel\Normaliseur;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** F3 : règle commune à toutes les bibliothèques. */
class NormaliseurTest extends TestCase
{
    public static function exemples(): array
    {
        return [
            'exemple du cahier des charges' => ["Où est passé l'été ?", 'ou est passe l ete'],
            'apostrophe typographique' => ['l’été', 'l ete'],
            'cédille et majuscules' => ['ÇA VA', 'ca va'],
            'lettres liées' => ['Œuvre, Æther.', 'oeuvre, aether.'],
            'saut de ligne' => ["une\nligne", 'une ligne'],
            'espaces multiples et bords' => ['   a    b   ', 'a b'],
            'virgule et point gardés' => ['a,b.c', 'a,b.c'],
            'chiffres remplacés' => ['page 42', 'page'],
            'vide' => ['?!', ''],
        ];
    }

    #[DataProvider('exemples')]
    public function test_normaliser(string $entree, string $attendu): void
    {
        $this->assertSame($attendu, (new Normaliseur)->normaliser($entree));
    }

    public function test_la_sortie_n_utilise_que_les_29_symboles_et_normaliser_deux_fois_ne_change_rien(): void
    {
        $n = new Normaliseur;
        $une = $n->normaliser("Ça, c'est l'œuvre d'Ærnst ! 123 — «ok» ½");
        $this->assertMatchesRegularExpression('/\A[a-z ,.]*\z/', $une);
        $this->assertSame($une, $n->normaliser($une));
    }

    public function test_mode_page_s_arrete_a_l_etape_3(): void
    {
        // Les espaces ne sont ni réduites ni retirées : une page reste intacte.
        $this->assertSame('  a  b  ', (new Normaliseur)->normaliserPage('  A  B  '));
    }
}
