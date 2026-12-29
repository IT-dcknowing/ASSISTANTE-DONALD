<?php

namespace Modules\Rituels\Tests\Feature;

use App\Models\User;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\Assistant\Models\Conversation;
use Modules\Core\Enums\Role;
use Modules\Core\Http\Controllers\ReglagesController;
use Modules\Core\Models\Setting;
use Modules\Core\Support\ContexteOutils;
use Modules\Core\Support\Outils;
use Tests\TestCase;

/**
 * « Mets le briefing à 4 h du matin » : l'heure donnée est celle qui se déclenche.
 */
class HorairesSurOrdreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-29 21:00:30');
    }

    private function ordre(string $texte, string $cle, string $valeur): array
    {
        $auteur = User::query()->first() ?? User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]);
        $conversation = Conversation::query()->create(['titre' => 'Essai', 'canal' => 'application']);
        $this->app->make(ContexteOutils::class)->definir($conversation->id, $conversation->ajouter('user', $texte)->id, $auteur, $texte);

        return $this->app->make(Outils::class)->get('gerer_reglages')->executer(compact('cle', 'valeur'));
    }

    /**
     * Commandes que le planificateur lancerait à cette minute, comme au passage de la tâche cron.
     */
    private function lancees(string $quand, string $commande): int
    {
        $this->travelTo($quand);
        // Chaque « schedule:run » est un nouveau processus : le planning est reconstruit.
        $this->app->forgetInstance(Schedule::class);

        return collect($this->app->make(Schedule::class)->dueEvents($this->app))
            ->filter(fn (Event $e): bool => str_contains(str_replace(["'", '"'], '', (string) $e->command), $commande))->count();
    }

    public function test_la_nouvelle_heure_est_celle_qui_se_declenche(): void
    {
        $this->assertSame(1, $this->lancees('2026-12-30 07:00:10', 'donalde:rituel briefing'));
        $this->travelTo('2026-12-29 21:00:30');

        $reponse = $this->ordre('Mets le briefing à 4 h du matin', 'rituels.briefing', '4h');

        $this->assertTrue($reponse['ok']);
        $this->assertStringContainsString('04:00 (avant : 07:00)', $reponse['resume']);
        $this->assertStringContainsString('mercredi 30 décembre à 04h00', $reponse['resume']);
        $this->assertStringContainsString('sans son', $reponse['remarques'][0]);
        $this->assertSame(1, $this->lancees('2026-12-30 04:00:10', 'donalde:rituel briefing'));
        $this->assertSame(0, $this->lancees('2026-12-30 07:00:10', 'donalde:rituel briefing'));
    }

    public function test_une_copie_perimee_des_reglages_ne_trompe_pas_le_planificateur(): void
    {
        $this->ordre('Rapport du soir à 19 h 15', 'rituels.rapport', '19h15');
        Cache::forever('donalde.reglages', ['rituels.rapport' => '18:30']);

        $this->assertSame(0, $this->lancees('2026-12-30 18:30:00', 'donalde:rituel rapport'));
        $this->assertSame(1, $this->lancees('2026-12-30 19:15:00', 'donalde:rituel rapport'));
    }

    public function test_chaque_rendez_vous_se_coupe_et_se_remet(): void
    {
        $rendezVous = [
            'rituels.briefing' => ['2026-12-30 07:00:00', 'donalde:rituel briefing'],
            'rituels.relance' => ['2026-12-30 09:00:00', 'donalde:rituel relance'],
            'rituels.rapport' => ['2026-12-30 18:30:00', 'donalde:rituel rapport'],
            'rituels.preparation' => ['2026-12-30 21:00:00', 'donalde:rituel preparation'],
            'suivi.rappel_matin' => ['2026-12-30 10:00:00', '--rappels'],
            'suivi.rappel_apres_midi' => ['2026-12-30 15:00:00', '--rappels'],
            'equipe.rapport' => ['2027-01-01 18:30:00', 'donalde:equipe'],
        ];

        foreach ($rendezVous as $cle => [$heure, $commande]) {
            $this->assertSame(1, $this->lancees($heure, $commande), $cle);
            $this->assertStringContainsString('ne passera plus', $this->ordre('Coupe-le', $cle.'_actif', 'non')['resume']);
            $this->assertSame(0, $this->lancees($heure, $commande), "{$cle} coupé");
            $this->assertTrue($this->ordre('Remets-le', $cle.'_actif', 'oui')['ok']);
            $this->assertSame(1, $this->lancees($heure, $commande), "{$cle} remis");
        }
    }

    public function test_donner_une_heure_a_un_rendez_vous_coupe_le_remet(): void
    {
        $this->ordre('Coupe le briefing', 'rituels.briefing_actif', 'couper');
        $reponse = $this->ordre('Finalement, briefing à 6 h', 'rituels.briefing', '6h');

        $this->assertContains('Il était coupé : je l’ai aussi réactivé.', $reponse['remarques']);
        $this->assertTrue(Setting::actif('rituels.briefing_actif'));
    }

    public function test_les_relances_suivent_debut_fin_et_intervalle(): void
    {
        $this->ordre('Relances toutes les 3 heures dès 8 h 30', 'rituels.relance_debut', '8 h 30');
        $this->ordre('Relances toutes les 3 heures dès 8 h 30', 'rituels.relance_intervalle', '3');

        foreach (['08:30' => 1, '09:00' => 0, '11:30' => 1, '14:30' => 1, '17:30' => 0] as $heure => $attendu) {
            $this->assertSame($attendu, $this->lancees("2026-12-30 {$heure}:00", 'donalde:rituel relance'), $heure);
        }
    }

    public function test_le_rapport_de_l_equipe_change_de_jour(): void
    {
        $this->assertStringContainsString('lundi', $this->ordre('Rapport de l’équipe le lundi', 'equipe.rapport_jour', 'lundi')['resume']);
        $this->ordre('À 8 h', 'equipe.rapport_heure', '8h');

        $this->assertSame(1, $this->lancees('2027-01-04 08:00:00', 'donalde:equipe'));
        $this->assertSame(0, $this->lancees('2027-01-01 18:30:00', 'donalde:equipe'));
    }

    public function test_une_valeur_incomprise_ne_change_rien(): void
    {
        foreach ([['rituels.briefing', '25h'], ['rituels.briefing', 'tôt'], ['rituels.briefing_actif', 'peut-être'], ['equipe.rapport_jour', '9'], ['mail.mot_de_passe', 'x']] as [$cle, $valeur]) {
            $this->assertFalse($this->ordre('Change', $cle, $valeur)['ok'], $cle.' '.$valeur);
        }
        $this->assertSame(0, Setting::query()->count());

        // Hors d'un ordre dans la discussion, rien ne bouge.
        $this->app->make(ContexteOutils::class)->effacer();
        $this->assertFalse($this->app->make(Outils::class)->get('gerer_reglages')->executer(['cle' => 'rituels.briefing', 'valeur' => '04:00'])['ok']);
    }

    public function test_l_ecran_regle_l_heure_et_coupe(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]));
        $page = $this->get(route('core.reglages'))->assertOk()->assertSee('Rapport de l’équipe');
        preg_match_all('/name="([a-z_]+__[a-z_]+)"/', $page->getContent(), $noms);
        $this->assertContains('rituels__briefing_actif', $noms[1]);

        $valeurs = collect(ReglagesController::definitions())->mapWithKeys(fn (array $d, string $cle): array => [str_replace('.', '__', $cle) => $d['defaut']])->all();
        $this->put(route('core.reglages.update'), ['rituels__briefing' => '04:00', 'rituels__relance_actif' => '0'] + $valeurs)->assertSessionHas('succes');

        $this->assertSame(1, $this->lancees('2026-12-30 04:00:00', 'donalde:rituel briefing'));
        $this->assertSame(0, $this->lancees('2026-12-30 09:00:00', 'donalde:rituel relance'));
    }
}
