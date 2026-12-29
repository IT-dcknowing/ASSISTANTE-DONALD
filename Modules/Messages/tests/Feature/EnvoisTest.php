<?php

namespace Modules\Messages\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Modules\Assistant\Contracts\MoteurDonalde;
use Modules\Assistant\Models\Conversation;
use Modules\Assistant\Services\ExecuteurOutils;
use Modules\Assistant\Support\Reponse;
use Modules\Contacts\Models\Contact;
use Modules\Core\Enums\Role;
use Modules\Core\Models\AuditLog;
use Modules\Core\Support\ContexteOutils;
use Modules\Core\Support\Outils;
use Modules\Messages\Enums\StatutEnvoi;
use Modules\Messages\Jobs\ExpedierEnvoi;
use Modules\Messages\Mail\EnvoiMail;
use Modules\Messages\Models\Envoi;
use Modules\Messages\Services\Expedition;
use Modules\Tiers\Models\Tiers;
use Modules\Travaux\Services\ConsignesAgent;
use Tests\TestCase;

class EnvoisTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        config([
            'mail.default' => 'log',
            'mail.mailers.smtp.host' => 'smtp.exemple.test',
            'mail.mailers.smtp.username' => 'cabinet@exemple.test',
            'mail.from.address' => 'cabinet@exemple.test',
            'mail.from.name' => 'Cabinet',
            'messages.repondre_a' => 'proprietaire@exemple.test',
        ]);
    }

    private function proprietaire(): User
    {
        return User::factory()->create(['role' => Role::Proprietaire]);
    }

    /**
     * @param  array<string, mixed>  $parametres
     * @return array<string, mixed>
     */
    private function outil(string $nom, array $parametres): array
    {
        return $this->app->make(Outils::class)->get($nom)->executer($parametres);
    }

    /**
     * Moteur factice : « écris … » prépare un e-mail, « oui, envoie » l'envoie.
     */
    private function moteur(): void
    {
        $this->app->instance(MoteurDonalde::class, new class(app(ExecuteurOutils::class)) implements MoteurDonalde
        {
            public function __construct(private ExecuteurOutils $outils) {}

            public function estConfigure(): bool
            {
                return true;
            }

            public function repondre(Conversation $conversation, string $message, ?string $consigne = null): Reponse
            {
                if (str_starts_with($message, 'Écris')) {
                    $resultat = $this->outils->executer('preparer_envoi', ['destinataire' => 'Konan', 'objet' => 'Devis', 'corps' => 'Bonjour, voici le devis.']);

                    return new Reponse('Voici le message. Je l’envoie ?', [ExecuteurOutils::trace('preparer_envoi', $resultat)]);
                }

                $resultat = $this->outils->executer('envoyer_apres_validation', ['envoi_id' => (int) Envoi::query()->max('id')]);

                return new Reponse($resultat['message'] ?? 'Fait.', [ExecuteurOutils::trace('envoyer_apres_validation', $resultat)]);
            }
        });
    }

    public function test_donald_trouve_l_adresse_du_client_et_prepare_l_envoi_sans_l_envoyer(): void
    {
        $tiers = Tiers::factory()->create(['raison_sociale' => 'Konan Distribution', 'email' => 'compta@konan.test']);
        $this->actingAs($this->proprietaire());

        $resultat = $this->outil('preparer_envoi', ['destinataire' => 'Konan', 'objet' => 'Relance facture', 'corps' => 'Bonjour, petite relance.']);

        $this->assertTrue($resultat['ok']);
        $envoi = Envoi::query()->findOrFail($resultat['envoi_id']);
        $this->assertSame('compta@konan.test', $envoi->destinataire_adresse);
        $this->assertSame($tiers->id, $envoi->tiers_id);
        $this->assertSame(StatutEnvoi::AValider, $envoi->statut);
        $this->assertSame('Bonjour, petite relance.', $resultat['corps']);
        Mail::assertNothingSent();
        $this->assertTrue(AuditLog::query()->where('action', 'envoi.prepare')->where('acteur', 'donalde')->exists());
    }

    public function test_une_adresse_introuvable_est_demandee_a_l_utilisateur(): void
    {
        Contact::factory()->create(['nom' => 'Pasteur Yao', 'email' => null]);
        $this->actingAs($this->proprietaire());

        $resultat = $this->outil('preparer_envoi', ['destinataire' => 'Yao', 'objet' => 'Merci', 'corps' => 'Merci pour dimanche.']);

        $this->assertFalse($resultat['ok']);
        $this->assertTrue($resultat['adresse_introuvable']);
        $this->assertSame(0, Envoi::query()->count());

        $avecAdresse = $this->outil('preparer_envoi', ['destinataire' => 'Pasteur Yao', 'adresse' => 'yao@eglise.test', 'objet' => 'Merci', 'corps' => 'Merci pour dimanche.']);
        $this->assertTrue($avecAdresse['ok']);
        $this->assertSame('yao@eglise.test', Envoi::query()->sole()->destinataire_adresse);
    }

    public function test_dans_la_discussion_l_envoi_ne_part_qu_apres_la_validation_de_l_utilisateur(): void
    {
        Tiers::factory()->create(['raison_sociale' => 'Konan Distribution', 'email' => 'compta@konan.test']);
        $this->moteur();
        $this->actingAs($this->proprietaire());

        $this->postJson(route('assistant.envoyer'), ['message' => 'Écris à Konan pour le devis'])->assertOk();
        $envoi = Envoi::query()->sole();
        $this->assertSame(StatutEnvoi::AValider, $envoi->statut);
        Mail::assertNothingSent();

        $this->postJson(route('assistant.envoyer'), ['message' => 'Oui, envoie-le', 'conversation' => $envoi->conversation_id])->assertOk();

        $envoi->refresh();
        $this->assertSame(StatutEnvoi::Envoye, $envoi->statut);
        $this->assertNotNull($envoi->message_validation_id);
        $this->assertGreaterThan($envoi->message_proposition_id, $envoi->message_validation_id);
        Mail::assertSent(EnvoiMail::class, fn (EnvoiMail $mail): bool => $mail->hasTo('compta@konan.test')
            && $mail->hasReplyTo('proprietaire@exemple.test')
            && $mail->hasSubject('Devis'));
    }

    public function test_donald_ne_peut_pas_envoyer_dans_le_tour_ou_il_propose(): void
    {
        $this->actingAs($this->proprietaire());
        $contexte = $this->app->make(ContexteOutils::class);
        $contexte->definir(1, 10);
        $envoi = Envoi::factory()->create(['conversation_id' => 1, 'message_proposition_id' => 10]);

        $resultat = $this->outil('envoyer_apres_validation', ['envoi_id' => $envoi->id]);

        $this->assertFalse($resultat['ok']);
        $this->assertSame(StatutEnvoi::AValider, $envoi->fresh()->statut);

        $contexte->definir(2, 11);
        $this->assertFalse($this->outil('envoyer_apres_validation', ['envoi_id' => $envoi->id])['ok']);

        $contexte->effacer();
        $this->assertFalse($this->outil('envoyer_apres_validation', ['envoi_id' => $envoi->id])['ok']);

        Mail::assertNothingSent();
    }

    public function test_un_envoi_ne_part_jamais_deux_fois(): void
    {
        $this->actingAs($this->proprietaire());
        $contexte = $this->app->make(ContexteOutils::class);
        $envoi = Envoi::factory()->create(['conversation_id' => 1, 'message_proposition_id' => 10]);
        $contexte->definir(1, 11);

        $this->assertTrue($this->outil('envoyer_apres_validation', ['envoi_id' => $envoi->id])['ok']);
        $this->assertFalse($this->outil('envoyer_apres_validation', ['envoi_id' => $envoi->id])['ok']);
        (new ExpedierEnvoi($envoi->id))->handle(app(Expedition::class));
        $this->post(route('messages.valider', $envoi), ['destinataire_adresse' => $envoi->destinataire_adresse, 'objet' => 'x', 'corps' => 'y'])
            ->assertSessionHas('alerte');

        Mail::assertSentCount(1);
        $this->assertSame(StatutEnvoi::Envoye, $envoi->fresh()->statut);
    }

    public function test_l_agent_de_fond_n_a_pas_l_outil_d_envoi(): void
    {
        $this->assertFalse(ConsignesAgent::estAutorise('envoyer_apres_validation'));
        $this->assertTrue(ConsignesAgent::estAutorise('preparer_envoi'));
    }

    public function test_le_proprietaire_corrige_puis_valide_depuis_la_page(): void
    {
        $envoi = Envoi::factory()->create(['destinataire_adresse' => 'client@exemple.test', 'objet' => 'Brouillon']);
        Envoi::factory()->refuse()->create(['objet' => 'Ancien refus']);
        $this->actingAs($this->proprietaire());

        $this->get(route('messages.index'))
            ->assertOk()
            ->assertSee('Brouillon')
            ->assertSee('Valider et envoyer')
            ->assertSee('Activité de Donalde')
            ->assertDontSee('Ancien refus');

        $this->post(route('messages.valider', $envoi), [
            'destinataire_nom' => 'Client',
            'destinataire_adresse' => 'client@exemple.test',
            'objet' => 'Objet corrigé',
            'corps' => 'Texte corrigé.',
        ])->assertRedirect(route('messages.index', ['onglet' => 'envoyes']));

        $envoi->refresh();
        $this->assertSame(StatutEnvoi::Envoye, $envoi->statut);
        $this->assertSame('Objet corrigé', $envoi->objet);
        Mail::assertSent(EnvoiMail::class, fn (EnvoiMail $mail): bool => $mail->hasSubject('Objet corrigé'));

        $this->get(route('messages.index', ['onglet' => 'envoyes']))->assertSee('Objet corrigé');
    }

    public function test_un_message_refuse_ne_part_pas(): void
    {
        $envoi = Envoi::factory()->create();
        $this->actingAs($this->proprietaire());

        $this->post(route('messages.refuser', $envoi))->assertSessionHas('succes');
        $this->post(route('messages.valider', $envoi), ['destinataire_adresse' => 'a@exemple.test', 'objet' => 'x', 'corps' => 'y'])->assertSessionHas('alerte');

        $this->assertSame(StatutEnvoi::Refuse, $envoi->fresh()->statut);
        Mail::assertNothingSent();
    }

    public function test_sans_serveur_d_envoi_le_message_reste_valide(): void
    {
        config(['mail.mailers.smtp.host' => null, 'mail.default' => 'log']);
        $envoi = Envoi::factory()->create();
        $this->actingAs($this->proprietaire());

        $this->get(route('messages.index'))->assertSee('Configurer l’e-mail dans la console');

        $this->post(route('messages.valider', $envoi), ['destinataire_adresse' => $envoi->destinataire_adresse, 'objet' => $envoi->objet, 'corps' => 'Texte'])
            ->assertSessionHas('alerte', fn (string $message): bool => str_contains($message, 'Configurer l’e-mail dans la console'));

        $this->assertSame(StatutEnvoi::Valide, $envoi->fresh()->statut);
        Mail::assertNothingSent();
    }

    public function test_seul_le_proprietaire_accede_aux_envois(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::SuperAdmin]));

        $this->get(route('messages.index'))->assertRedirect(route('admin.index'));
    }

    public function test_l_adresse_de_reponse_se_regle_depuis_la_console(): void
    {
        $champs = config('administration.catalogue.mail.champs');

        $this->assertArrayHasKey('messages.repondre_a', $champs);
        $this->assertArrayHasKey('mail.from.name', $champs);
    }
}
