<?php

namespace Modules\Core\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Core\Http\Middleware\ExigerConfirmationRecente;
use Modules\Core\Models\AuditLog;
use Modules\Core\Support\Totp;
use Modules\Finances\Models\Compte;
use Tests\TestCase;

class SecuriteTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_en_tetes_de_securite_sont_envoyes(): void
    {
        $this->actingAs(User::factory()->create());

        $reponse = $this->get(route('core.aujourdhui'))->assertOk();

        $reponse->assertHeader('X-Frame-Options', 'DENY');
        $reponse->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString("frame-ancestors 'none'", $reponse->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('no-store', $reponse->headers->get('Cache-Control'));
    }

    public function test_la_connexion_est_bloquee_apres_cinq_echecs(): void
    {
        $utilisateur = User::factory()->create(['password' => 'Bon-Secret-2026']);

        foreach (range(1, 5) as $essai) {
            $this->post(route('core.connexion'), ['email' => $utilisateur->email, 'password' => 'faux']);
        }

        $this->post(route('core.connexion'), ['email' => $utilisateur->email, 'password' => 'Bon-Secret-2026'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->assertSame(5, AuditLog::query()->where('action', 'securite.connexion_echouee')->count());
    }

    public function test_un_compte_desactive_ne_peut_pas_se_connecter(): void
    {
        $utilisateur = User::factory()->create(['password' => 'Bon-Secret-2026']);
        $utilisateur->forceFill(['actif' => false])->save();

        $this->post(route('core.connexion'), ['email' => $utilisateur->email, 'password' => 'Bon-Secret-2026'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_la_double_authentification_protege_la_connexion(): void
    {
        $utilisateur = User::factory()->create(['password' => 'Bon-Secret-2026']);
        $secret = $utilisateur->preparerDoubleAuth();
        $codes = $utilisateur->confirmerDoubleAuth(Totp::code($secret, Totp::pasCourant() - 1));
        $this->assertCount(8, $codes);

        $this->post(route('core.connexion'), ['email' => $utilisateur->email, 'password' => 'Bon-Secret-2026'])
            ->assertRedirect(route('core.double-auth'));
        $this->assertGuest();

        $this->post(route('core.double-auth.verifier'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post(route('core.double-auth.verifier'), ['code' => Totp::code($secret, Totp::pasCourant())])
            ->assertRedirect(route('taches.index'));
        $this->assertAuthenticatedAs($utilisateur);
    }

    public function test_un_code_totp_ne_sert_qu_une_fois_et_un_code_de_secours_aussi(): void
    {
        $utilisateur = User::factory()->create();
        $secret = $utilisateur->preparerDoubleAuth();
        $codes = $utilisateur->confirmerDoubleAuth(Totp::code($secret, Totp::pasCourant() - 1));

        $code = Totp::code($secret, Totp::pasCourant());
        $this->assertTrue($utilisateur->verifierDoubleAuth($code));
        $this->assertFalse($utilisateur->verifierDoubleAuth($code));

        $this->assertTrue($utilisateur->verifierDoubleAuth($codes[0]));
        $this->assertFalse($utilisateur->verifierDoubleAuth($codes[0]));
        $this->assertSame(7, $utilisateur->fresh()->codesSecoursRestants());
        $this->assertNotSame($secret, DB::table('users')->where('id', $utilisateur->id)->value('two_factor_secret'));
    }

    public function test_une_action_sensible_exige_une_confirmation_recente(): void
    {
        $utilisateur = User::factory()->create(['password' => 'Bon-Secret-2026']);
        $this->actingAs($utilisateur);

        $this->post(route('core.securite.preparer'))->assertRedirect(route('core.confirmation'));

        $this->post(route('core.confirmation.confirmer'), ['password' => 'Bon-Secret-2026'])->assertRedirect();
        $this->post(route('core.securite.preparer'))->assertRedirect(route('core.securite'));
        $this->assertTrue($utilisateur->fresh()->doubleAuthEnAttente());
    }

    public function test_le_journal_detecte_une_alteration(): void
    {
        AuditLog::noter('test.un');
        $deuxieme = AuditLog::noter('test.deux');
        AuditLog::noter('test.trois');

        $this->artisan('donalde:audit:verifier')->assertSuccessful();

        DB::table('journal_audit')->where('id', $deuxieme->id)->update(['action' => 'test.falsifie']);

        $this->assertSame($deuxieme->id, AuditLog::premiereRupture());
        $this->artisan('donalde:audit:verifier')->assertFailed();
    }

    public function test_le_journal_refuse_modification_et_suppression(): void
    {
        $entree = AuditLog::noter('test.immuable');

        $this->expectException(\LogicException::class);
        $entree->delete();
    }

    public function test_les_coordonnees_bancaires_sont_chiffrees_masquees_et_protegees(): void
    {
        $compte = Compte::query()->create(['code' => 'banque_boa', 'libelle' => 'Banque BOA', 'perimetre' => 'cabinet', 'type' => 'banque', 'numero_compte' => 'CI008 01234 567890123456 78']);

        $this->assertStringNotContainsString('567890', (string) DB::table('comptes')->where('id', $compte->id)->value('numero_compte'));
        $this->assertArrayNotHasKey('numero_compte', $compte->toArray());
        $this->assertStringEndsWith(' 5678', $compte->numeroMasque());

        $this->actingAs(User::factory()->create());
        $this->get(route('finances.comptes.coordonnees', $compte))->assertRedirect(route('core.confirmation'));

        $this->withSession([ExigerConfirmationRecente::CLE => time()])
            ->get(route('finances.comptes.coordonnees', $compte))->assertOk()->assertSee('CI008');
    }
}
