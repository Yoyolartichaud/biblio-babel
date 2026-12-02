<?php

namespace Tests\Unit;

use App\Babel\Adresse;
use App\Babel\Bibliotheque;
use App\Babel\Validateur;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** F5 : refuser, jamais corriger ; toutes les erreurs en une fois ; ne lève jamais d'exception. */
class ValidateurTest extends TestCase
{
    public function test_adresses_valides_et_leur_niveau(): void
    {
        $v = new Validateur;
        $this->assertSame('page', $v->valider('0-w1-s1-v1:1')->niveau);
        $this->assertSame('page', $v->valider('babel-w2-s3-v17:204')->niveau);
        $this->assertSame('livre', $v->valider('1x-w4-s5-v32')->niveau);
    }

    public static function refusees(): array
    {
        return [
            'zéro devant le mur' => ['0-w04-s1-v1:1', ['mur' => 'ERR_INVALID_ADDRESS_SYNTAX']],
            'W majuscule' => ['0-W4-s1-v1:1', ['adresse' => 'ERR_INVALID_ADDRESS_SYNTAX']],
            'hexagone en majuscules' => ['ABC-w1-s1-v1:1', ['hexagone' => 'ERR_INVALID_HEX_CHARS']],
            'zéro devant l\'hexagone' => ['01-w1-s1-v1:1', ['hexagone' => 'ERR_INVALID_ADDRESS_SYNTAX']],
            'mur hors limites' => ['0-w5-s1-v1:1', ['mur' => 'ERR_OUT_OF_BOUNDS']],
            'page 0' => ['0-w1-s1-v1:0', ['page' => 'ERR_OUT_OF_BOUNDS']],
            'page 411' => ['0-w1-s1-v1:411', ['page' => 'ERR_OUT_OF_BOUNDS']],
            'page vide' => ['0-w1-s1-v1:', ['page' => 'ERR_INVALID_ADDRESS_SYNTAX']],
            'espace finale' => ['0-w1-s1-v1:1 ', ['page' => 'ERR_INVALID_ADDRESS_SYNTAX']],
            'plusieurs erreurs ensemble' => ['ABC-w9-s0-v1:1', [
                'hexagone' => 'ERR_INVALID_HEX_CHARS', 'mur' => 'ERR_OUT_OF_BOUNDS', 'etagere' => 'ERR_OUT_OF_BOUNDS',
            ]],
            'n\'importe quoi' => ['bonjour', ['adresse' => 'ERR_INVALID_ADDRESS_SYNTAX']],
        ];
    }

    #[DataProvider('refusees')]
    public function test_adresses_refusees(string $adresse, array $attendu): void
    {
        $r = (new Validateur)->valider($adresse);
        $this->assertFalse($r->valide);
        $this->assertSame($attendu, array_column($r->erreurs, 'code', 'champ'));
    }

    public function test_le_dernier_hexagone_ne_contient_qu_une_page(): void
    {
        $v = new Validateur;
        $derniere = Adresse::depuisNumero(gmp_sub(Bibliotheque::nombrePages(), 1));
        $this->assertSame('w1-s1-v1:1', substr($derniere->texte(), strpos($derniere->texte(), '-') + 1));
        $this->assertTrue($v->valider($derniere->texte())->valide);

        // Bien écrite mais inexistante : ERR_OUT_OF_BOUNDS, pas une erreur de syntaxe.
        $apres = $derniere->hexagone.'-w1-s1-v1:2';
        $this->assertSame(['adresse' => 'ERR_OUT_OF_BOUNDS'], array_column($v->valider($apres)->erreurs, 'code', 'champ'));

        $hexagoneSuivant = gmp_strval(gmp_add(Bibliotheque::hexagoneMax(), 1), 36).'-w1-s1-v1:1';
        $this->assertSame(['hexagone' => 'ERR_OUT_OF_BOUNDS'], array_column($v->valider($hexagoneSuivant)->erreurs, 'code', 'champ'));
    }

    public function test_aller_retour_numero_adresse(): void
    {
        $a = Adresse::depuisTexte('babel-w2-s3-v17:204');
        $this->assertSame('babel-w2-s3-v17:204', Adresse::depuisNumero($a->numero())->texte());
        $this->assertSame(hash('sha256', 'babel-w2-s3-v17:204'), $a->empreinte());
        $this->assertSame(hash('sha256', 'babel-w2-s3-v17'), $a->empreinteLivre());
    }
}
