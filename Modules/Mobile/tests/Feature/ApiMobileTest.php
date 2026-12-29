<?php

namespace Modules\Mobile\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Modules\Assistant\Models\Conversation;
use Modules\Core\Enums\Role;
use Modules\Core\Mail\CodeConnexionMail;
use Modules\Core\Support\Totp;
use Modules\Mobile\Models\JetonMobile;
use Modules\Taches\Models\Tache;
use Modules\Tiers\Models\Mission;
use Modules\Tiers\Models\Tiers;
use Tests\TestCase;

class ApiMobileTest extends TestCase
{
    use RefreshDatabase;

    private const MOT_DE_PASSE = 'mot-de-passe-de-test';

    private function utilisateur(): User
    {
        return User::factory()->create(['password' => self::MOT_DE_PASSE]);
    }

    /**
     * @return array<string, string>
     */
    private function entetes(User $utilisateur): array
    {
        [, $clair] = JetonMobile::emettre($utilisateur, 'Pixel de test', '127.0.0.1');

        return ['Authorization' => 'Bearer '.$clair, 'Accept' => 'application/json'];
    }

    public function test_l_api_est_sous_un_chemin_non_standard(): void
    {
        $this->assertStringNotContainsString('/api/', route('api.v1.connexion'));
        $this->postJson('/api/v1/connexion')->assertNotFound();
    }

    public function test_connexion_emet_un_jeton_dont_seule_l_empreinte_est_stockee(): void
    {
        $utilisateur = $this->utilisateur();

        $reponse = $this->postJson(route('api.v1.connexion'), ['email' => $utilisateur->email, 'password' => self::MOT_DE_PASSE, 'appareil' => 'Samsung A54'])
            ->assertCreated()
            ->assertJsonPath('utilisateur.email', $utilisateur->email)
            ->assertJsonMissingPath('utilisateur.password');

        $jeton = $reponse->json('jeton');
        $this->assertStringStartsWith('dnd_', $jeton);
        $this->assertFalse(DB::table('jetons_mobiles')->where('empreinte', $jeton)->exists());
        $this->assertTrue(DB::table('jetons_mobiles')->where('empreinte', hash('sha256', $jeton))->exists());

        $this->getJson(route('api.v1.moi'), ['Authorization' => 'Bearer '.$jeton])->assertOk()->assertJsonPath('data.email', $utilisateur->email);
    }

    public function test_mauvais_identifiants_puis_blocage(): void
    {
        $utilisateur = $this->utilisateur();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson(route('api.v1.connexion'), ['email' => $utilisateur->email, 'password' => 'faux', 'appareil' => 'x'])->assertUnprocessable();
        }
        $this->postJson(route('api.v1.connexion'), ['email' => $utilisateur->email, 'password' => self::MOT_DE_PASSE, 'appareil' => 'x'])->assertTooManyRequests();
    }

    public function test_le_code_par_mail_vaut_aussi_pour_l_application(): void
    {
        Mail::fake();
        config(['mail.mailers.smtp.host' => 'smtp.exemple.test', 'mail.mailers.smtp.username' => 'envoi@exemple.test', 'mail.from.address' => 'envoi@exemple.test']);
        $utilisateur = $this->utilisateur();
        $utilisateur->activerCodeMail('awa@exemple.test');

        $reponse = $this->postJson(route('api.v1.connexion'), ['email' => $utilisateur->email, 'password' => self::MOT_DE_PASSE, 'appareil' => 'x'])->assertOk()->assertJsonPath('double_auth', true);
        $this->assertStringContainsString('a•••@exemple.test', $reponse->json('message'));
        $this->postJson(route('api.v1.double-auth'), ['defi' => $reponse->json('defi'), 'code' => Mail::sent(CodeConnexionMail::class)->sole()->code])->assertCreated();
    }

    public function test_la_double_authentification_est_exigee_si_active(): void
    {
        $utilisateur = $this->utilisateur();
        $secret = $utilisateur->preparerDoubleAuth();
        $utilisateur->confirmerDoubleAuth(Totp::code($secret, Totp::pasCourant()));

        $defi = $this->postJson(route('api.v1.connexion'), ['email' => $utilisateur->email, 'password' => self::MOT_DE_PASSE, 'appareil' => 'iPhone'])
            ->assertOk()->assertJsonPath('double_auth', true)->assertJsonMissingPath('jeton')->json('defi');

        $this->postJson(route('api.v1.double-auth'), ['defi' => $defi, 'code' => '000000'])->assertUnprocessable();
        $this->postJson(route('api.v1.double-auth'), ['defi' => 'falsifie', 'code' => '000000'])->assertUnauthorized();
        $this->postJson(route('api.v1.double-auth'), ['defi' => $defi, 'code' => Totp::code($secret, Totp::pasCourant() + 1)])
            ->assertCreated()->assertJsonStructure(['jeton', 'expire_le']);
    }

    public function test_sans_jeton_valide_tout_est_refuse(): void
    {
        $this->getJson(route('api.v1.aujourdhui'))->assertUnauthorized();
        $this->getJson(route('api.v1.aujourdhui'), ['Authorization' => 'Bearer dnd_'.str_repeat('x', 60)])->assertUnauthorized();

        $utilisateur = $this->utilisateur();
        $entetes = $this->entetes($utilisateur);
        JetonMobile::query()->update(['expire_at' => now()->subMinute()]);
        $this->getJson(route('api.v1.aujourdhui'), $entetes)->assertUnauthorized();

        $entetes = $this->entetes($utilisateur);
        $utilisateur->forceFill(['actif' => false])->save();
        $this->getJson(route('api.v1.aujourdhui'), $entetes)->assertUnauthorized();
    }

    public function test_deconnexion_revoque_le_jeton(): void
    {
        $entetes = $this->entetes($this->utilisateur());

        $this->postJson(route('api.v1.deconnexion'), [], $entetes)->assertOk();
        $this->getJson(route('api.v1.moi'), $entetes)->assertUnauthorized();
    }

    public function test_cycle_de_vie_d_une_tache_depuis_le_mobile(): void
    {
        $entetes = $this->entetes($this->utilisateur());

        $id = $this->postJson(route('api.v1.taches.store'), ['titre' => 'Appeler la DGI', 'pole' => 'cabinet', 'priorite' => 1, 'echeance_at' => today()->setTime(16, 0)->toDateTimeString()], $entetes)
            ->assertCreated()->assertJsonPath('data.titre', 'Appeler la DGI')->json('data.id');

        $this->getJson(route('api.v1.aujourdhui'), $entetes)->assertOk()->assertJsonPath('taches.0.titre', 'Appeler la DGI');
        $this->postJson(route('api.v1.taches.basculer', $id), [], $entetes)->assertOk()->assertJsonPath('data.statut.code', 'faite');
        $this->postJson(route('api.v1.taches.store'), ['titre' => ''], $entetes)->assertUnprocessable()->assertJsonValidationErrors(['titre', 'pole']);
        $this->assertSame('mobile', Tache::query()->find($id)->source);
    }

    public function test_les_fiches_clients_ne_divulguent_jamais_les_coordonnees_bancaires(): void
    {
        $client = Tiers::factory()->create(['raison_sociale' => 'Groupe Akwaba', 'coordonnees_bancaires' => 'CI93 CI0080 1234 5678 9012 3456']);
        Mission::factory()->fiscalite()->for($client)->create();
        $entetes = $this->entetes($this->utilisateur());

        $this->getJson(route('api.v1.tiers.index', ['metier' => 'fiscalite']), $entetes)->assertOk()->assertJsonPath('data.0.nom', 'Groupe Akwaba');
        $fiche = $this->getJson(route('api.v1.tiers.show', $client), $entetes)->assertOk()
            ->assertJsonPath('data.missions.0.metier.code', 'fiscalite');

        $this->assertStringNotContainsString('1234 5678', $fiche->getContent());
        $this->assertStringNotContainsString('coordonnees_bancaires', $fiche->getContent());
    }

    public function test_tresorerie_agenda_missions_et_appareils_repondent(): void
    {
        $utilisateur = $this->utilisateur();
        $entetes = $this->entetes($utilisateur);

        $this->getJson(route('api.v1.tresorerie'), $entetes)->assertOk()->assertJsonStructure(['comptes', 'totaux', 'mouvements_a_valider']);
        $this->getJson(route('api.v1.agenda'), $entetes)->assertOk()->assertJsonStructure(['data']);
        $this->getJson(route('api.v1.missions', ['jours' => 30]), $entetes)->assertOk();
        $this->getJson(route('api.v1.appareils.index'), $entetes)->assertOk()->assertJsonPath('data.0.actuel', true);
        $this->getJson(route('api.v1.agenda', ['du' => '2026-01-01', 'au' => '2026-12-31']), $entetes)->assertUnprocessable();
    }

    public function test_un_appareil_d_un_autre_compte_ne_peut_pas_etre_revoque(): void
    {
        [$autre] = JetonMobile::emettre(User::factory()->create(), 'Autre', null);
        $entetes = $this->entetes($this->utilisateur());

        $this->deleteJson(route('api.v1.appareils.destroy', $autre->id), [], $entetes)->assertNotFound();
        $this->assertModelExists($autre);
    }

    public function test_le_nombre_d_appareils_par_compte_est_limite(): void
    {
        $utilisateur = $this->utilisateur();
        for ($i = 0; $i < 8; $i++) {
            JetonMobile::emettre($utilisateur, "Appareil {$i}", null);
        }

        $this->assertSame(5, JetonMobile::query()->where('user_id', $utilisateur->id)->count());
    }

    public function test_un_compte_n_ecrit_pas_dans_la_discussion_d_un_autre(): void
    {
        $privee = Conversation::query()->create(['titre' => 'Privée']);
        $collaborateur = $this->utilisateur();
        $collaborateur->forceFill(['role' => Role::Collaborateur])->save();

        $this->postJson(route('api.v1.donalde'), ['texte' => 'Que dit le fichier ?', 'conversation_id' => $privee->id], $this->entetes($collaborateur))->assertNotFound();

        $this->assertSame(0, $privee->messages()->count());
    }
}
