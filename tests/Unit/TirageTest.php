<?php

namespace Tests\Unit;

use App\Babel\Tirage;
use App\Babel\Validateur;
use PHPUnit\Framework\TestCase;

/**
 * F7 : sans graine, on ne teste pas une valeur, on teste une distribution (10 000 tirages).
 */
class TirageTest extends TestCase
{
    private const TIRAGES = 10000;

    public function test_la_distribution_des_tirages_est_uniforme(): void
    {
        $tirage = new Tirage;
        $v = new Validateur;
        $murs = $etageres = $volumes = $pages = $longueurs = [];

        for ($i = 0; $i < self::TIRAGES; $i++) {
            $a = $tirage->auHasard();
            if ($i < 50) {
                $this->assertTrue($v->valider($a->texte())->estUnePage());
            }
            $murs[$a->mur] = ($murs[$a->mur] ?? 0) + 1;
            $etageres[$a->etagere] = ($etageres[$a->etagere] ?? 0) + 1;
            $volumes[$a->volume] = ($volumes[$a->volume] ?? 0) + 1;
            $pages[$a->page] = ($pages[$a->page] ?? 0) + 1;
            $l = strlen($a->hexagone);
            $longueurs[$l] = ($longueurs[$l] ?? 0) + 1;
        }

        // Murs, étagères, volumes et pages à parts égales (test du khi-deux, seuil large).
        $this->assertKhiDeux($murs, 4);
        $this->assertKhiDeux($etageres, 5);
        $this->assertKhiDeux($volumes, 32);
        $this->assertKhiDeux($pages, 410);

        // L'hexagone fait 3 004 caractères dans environ 79 % des cas, 3 003 dans environ 20 %.
        $p3004 = ($longueurs[3004] ?? 0) / self::TIRAGES;
        $p3003 = ($longueurs[3003] ?? 0) / self::TIRAGES;
        $this->assertEqualsWithDelta(0.79, $p3004, 0.03);
        $this->assertEqualsWithDelta(0.20, $p3003, 0.03);
        $this->assertLessThan(0.01, 1 - $p3004 - $p3003);
    }

    public function test_deux_tirages_different(): void
    {
        $t = new Tirage;
        $this->assertNotSame($t->auHasard()->texte(), $t->auHasard()->texte());
    }

    /** @param array<int, int> $comptes */
    private function assertKhiDeux(array $comptes, int $categories): void
    {
        $attendu = self::TIRAGES / $categories;
        $khi2 = 0.0;
        for ($k = 1; $k <= $categories; $k++) {
            $khi2 += (($comptes[$k] ?? 0) - $attendu) ** 2 / $attendu;
        }
        $ddl = $categories - 1;
        // Moyenne ddl, écart type sqrt(2·ddl) : au-delà de 5 écarts types, ce n'est plus du hasard.
        $this->assertLessThan($ddl + 5 * sqrt(2 * $ddl), $khi2, "Répartition non uniforme sur {$categories} valeurs");
    }
}
