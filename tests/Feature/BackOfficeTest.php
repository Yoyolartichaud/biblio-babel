<?php

namespace Tests\Feature;

use App\Models\Utilisateur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/** Le back-office Filament (A1 à A11) est réservé aux administrateurs non suspendus. */
class BackOfficeTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    private function compte(string $role, bool $suspendu = false): Utilisateur
    {
        $u = Utilisateur::create(['pseudo' => $role.random_int(1, 999), 'email' => $role.random_int(1, 99999).'@example.org',
            'mot_de_passe_hache' => Hash::make('motdepasse'), 'role' => $role]);
        if ($suspendu) {
            $u->forceFill(['suspendu_le' => now()])->save();
        }

        return $u;
    }

    public function test_un_visiteur_est_renvoye_vers_la_connexion(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_un_membre_ou_un_admin_suspendu_est_refuse(): void
    {
        $this->actingAs($this->compte('membre'))->get('/admin')->assertForbidden();
        $this->actingAs($this->compte('admin', suspendu: true))->get('/admin')->assertForbidden();
    }

    public function test_un_admin_voit_toutes_les_pages(): void
    {
        $this->actingAs($this->compte('admin'));
        foreach (['/admin', '/admin/utilisateurs', '/admin/signalements', '/admin/textes-bannis', '/admin/bibliotheques', '/admin/reglages'] as $url) {
            $this->get($url)->assertOk();
        }
    }
}
