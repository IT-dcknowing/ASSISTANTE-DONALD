<?php

namespace Modules\Rituels\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Modules\Assistant\Contracts\MoteurDonalde;
use Modules\Assistant\Models\Conversation;
use Modules\Assistant\Support\Reponse;
use Modules\Core\Enums\Role;
use Modules\Courriels\Models\Courriel;
use Modules\Rituels\Models\Rapport;
use Modules\Rituels\Notifications\RituelNotification;
use Modules\Rituels\Providers\RituelsServiceProvider;
use Modules\Taches\Models\Tache;
use Tests\TestCase;

class RituelTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_briefing_rassemble_les_rubriques_et_notifie(): void
    {
        Notification::fake();
        $proprietaire = User::factory()->create();
        Tache::factory()->create(['titre' => 'Déposer la DSF', 'pole' => 'cabinet', 'priorite' => 1, 'echeance_at' => now()]);

        $this->artisan('donalde:rituel', ['type' => 'briefing'])->assertSuccessful();

        $rapport = Rapport::query()->sole();
        $this->assertSame('briefing', $rapport->type);
        $this->assertStringContainsString('Déposer la DSF', $rapport->enTexte());
        Notification::assertSentTo($proprietaire, RituelNotification::class);
    }

    public function test_les_relances_suivent_les_reglages(): void
    {
        $horaires = RituelsServiceProvider::horaires();

        $this->assertSame(['07:00'], $horaires['briefing']);
        $this->assertSame(['09:00', '11:00', '13:00', '15:00', '17:00'], $horaires['relance']);
        $this->assertSame(['18:30'], $horaires['rapport']);
    }

    public function test_lancer_un_rapport_depuis_l_ecran(): void
    {
        Notification::fake();
        $this->actingAs(User::factory()->create());

        $this->post(route('rituels.lancer'), ['type' => 'rapport'])->assertRedirect();

        $this->get(route('rituels.show', Rapport::query()->sole()))->assertOk()->assertSee('Rapport');
    }

    public function test_le_texte_des_messages_recus_ne_va_ni_au_moteur_outille_ni_aux_collaborateurs(): void
    {
        Notification::fake();
        $this->app->instance(MoteurDonalde::class, $moteur = new class implements MoteurDonalde
        {
            public string $recu = '';

            public function estConfigure(): bool
            {
                return true;
            }

            public function repondre(Conversation $conversation, string $message, ?string $consigne = null): Reponse
            {
                $this->recu = $message;

                return new Reponse('Commencez par la DSF.');
            }
        });
        $proprietaire = User::factory()->create(['role' => Role::Proprietaire]);
        $collaborateur = User::factory()->create(['role' => Role::Collaborateur]);
        Tache::factory()->create(['titre' => 'Déposer la DSF', 'pole' => 'cabinet', 'priorite' => 1, 'echeance_at' => now()]);
        Courriel::factory()->aTraiter()->create(['expediteur_nom' => 'Banque secrète', 'recu_le' => now()->subHour()]);

        $this->artisan('donalde:rituel', ['type' => 'briefing'])->assertSuccessful();

        $rapport = Rapport::query()->sole();
        $this->assertStringContainsString('Déposer la DSF', $moteur->recu);
        $this->assertStringNotContainsString('Banque secrète', $moteur->recu);

        $mail = fn (User $u): string => (string) (new RituelNotification($rapport))->toMail($u)->render();
        $this->assertStringContainsString('Banque secrète', $mail($proprietaire));
        $this->assertStringNotContainsString('Banque secrète', $mail($collaborateur));
        $this->actingAs($proprietaire)->get(route('rituels.show', $rapport))->assertSee('Banque secrète');
        $this->actingAs($collaborateur)->get(route('rituels.show', $rapport))->assertOk()->assertSee('Déposer la DSF')->assertDontSee('Banque secrète');
    }
}
