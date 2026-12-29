<?php

namespace Modules\Administration\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Administration\Models\ParametreConnexion;
use Modules\Core\Models\Setting;
use Tests\TestCase;

/**
 * Changement de nom : les textes déjà enregistrés suivent, sans toucher au reste.
 */
class NomDonaldeTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_noms_deja_enregistres_passent_a_donalde_une_seule_fois(): void
    {
        Setting::ecrire('donald.nom', 'Donalde');
        Setting::ecrire('donald.bio', 'Donalde, assistante du cabinet. Site : donald.dc-knowing.com');
        ParametreConnexion::query()->create(['cle' => 'mail.from.name', 'valeur' => 'Donalde · DC-KNOWING']);
        ParametreConnexion::query()->create(['cle' => 'mail.from.address', 'valeur' => 'donald@exemple.test']);

        foreach ([1, 2] as $passage) {
            (require module_path('Core', 'database/migrations/2026_12_29_140000_nommer_donalde_dans_les_reglages.php'))->up();
            (require module_path('Administration', 'database/migrations/2026_12_29_140100_nommer_donalde_comme_expediteur.php'))->up();
        }

        $this->assertSame('Donalde', Setting::lire('donald.nom'));
        $this->assertSame('Donalde, assistante du cabinet. Site : donald.dc-knowing.com', Setting::lire('donald.bio'));
        $this->assertSame('Donalde · DC-KNOWING', ParametreConnexion::query()->where('cle', 'mail.from.name')->first()->valeur);
        $this->assertSame('donald@exemple.test', ParametreConnexion::query()->where('cle', 'mail.from.address')->first()->valeur);
    }

    public function test_un_nom_choisi_par_l_utilisateur_n_est_pas_modifie(): void
    {
        Setting::ecrire('donald.nom', 'Awa');
        (require module_path('Core', 'database/migrations/2026_12_29_140000_nommer_donalde_dans_les_reglages.php'))->up();

        $this->assertSame('Awa', Setting::lire('donald.nom'));
    }
}
