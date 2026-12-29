<?php

namespace Modules\Core\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Modules\Core\Enums\Role;
use Modules\Core\Http\Middleware\ExigerConfirmationRecente;
use Modules\Core\Mail\CodeConnexionMail;
use Modules\Core\Services\CodeParMail;
use Modules\Core\Support\MarqueInterne;
use Modules\Core\Support\Totp;
use RuntimeException;
use Tests\TestCase;

class CodeParMailTest extends TestCase
{
    use RefreshDatabase;

    private const MOT_DE_PASSE = 'Bon-Secret-2026';

    private User $compte;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['mail.mailers.smtp.host' => 'smtp.exemple.test', 'mail.mailers.smtp.username' => 'envoi@exemple.test', 'mail.from.address' => 'envoi@exemple.test']);
        $this->compte = User::factory()->create(['role' => Role::Proprietaire, 'actif' => true, 'password' => self::MOT_DE_PASSE]);
    }

    private function dernierCode(): string
    {
        $mail = Mail::sent(CodeConnexionMail::class)->last();
        $this->assertNotNull($mail);

        return $mail->code;
    }

    private function connexion(): void
    {
        $this->post(route('core.connexion'), ['email' => $this->compte->email, 'password' => self::MOT_DE_PASSE])->assertRedirect(route('core.double-auth'));
    }

    private function faux(string $code): string
    {
        return $code === '111111' ? '222222' : '111111';
    }

    public function test_rien_ne_change_tant_que_personne_n_active(): void
    {
        $this->post(route('core.connexion'), ['email' => $this->compte->email, 'password' => self::MOT_DE_PASSE])->assertRedirect(route('taches.index'));
        $this->assertAuthenticatedAs($this->compte);
        Mail::assertNothingSent();
    }

    public function test_l_activation_exige_un_essai_recu_et_recopie(): void
    {
        $this->actingAs($this->compte);
        $this->post(route('core.securite.code-mail.essai'), ['adresse' => 'awa@exemple.test'])->assertRedirect(route('core.confirmation'));

        $this->withSession([ExigerConfirmationRecente::CLE => time()]);
        $this->post(route('core.securite.code-mail.activer'), ['code_mail' => '123456'])->assertSessionHasErrors('code_mail');
        $this->post(route('core.securite.code-mail.essai'), ['adresse' => 'Awa@exemple.test'])->assertSessionHas('succes');
        Mail::assertSent(CodeConnexionMail::class, fn (CodeConnexionMail $m): bool => $m->hasTo('awa@exemple.test') && $m->essai);
        $code = $this->dernierCode();
        $this->get(route('core.securite'))->assertOk()->assertSee('Code reçu')->assertDontSee($code);

        $this->post(route('core.securite.code-mail.activer'), ['code_mail' => $this->faux($code)])->assertSessionHasErrors('code_mail');
        $this->assertFalse($this->compte->fresh()->doubleAuthActive());

        $this->post(route('core.securite.code-mail.activer'), ['code_mail' => $code])->assertSessionHas('codes_secours', fn (array $c): bool => count($c) === 8);
        $this->assertSame([true, 'awa@exemple.test'], [$this->compte->fresh()->codeMailActif(), $this->compte->fresh()->code_mail_adresse]);

        // Un code d'essai n'ouvre jamais une session.
        $this->assertFalse($this->compte->fresh()->verifierDoubleAuth($code));

        $this->delete(route('core.securite.code-mail.desactiver'));
        $this->assertSame([false, 0], [$this->compte->fresh()->doubleAuthActive(), $this->compte->fresh()->codesSecoursRestants()]);
    }

    public function test_sans_boite_d_envoi_ou_si_elle_tombe_l_activation_est_impossible(): void
    {
        $this->actingAs($this->compte)->withSession([ExigerConfirmationRecente::CLE => time()]);
        config(['mail.mailers.smtp.username' => null, 'mail.default' => 'log']);
        $this->get(route('core.securite'))->assertOk()->assertSee('Configuration pas terminée')->assertDontSee('Envoyer un essai');
        $this->post(route('core.securite.code-mail.essai'), ['adresse' => 'awa@exemple.test'])->assertSessionHas('alerte');

        config(['mail.mailers.smtp.username' => 'envoi@exemple.test']);
        Mail::swap(new class
        {
            public function __call(string $nom, array $arguments): self
            {
                return $nom === 'send' ? throw new RuntimeException('boîte muette') : $this;
            }
        });
        $this->post(route('core.securite.code-mail.essai'), ['adresse' => 'awa@exemple.test'])->assertSessionHas('alerte', fn (string $m): bool => str_contains($m, 'Rien n’a été activé'));
        $this->assertFalse($this->compte->fresh()->codeMailActif());
    }

    public function test_la_connexion_demande_le_code_recu_et_il_ne_sert_qu_une_fois(): void
    {
        $this->compte->activerCodeMail('awa@exemple.test');
        $this->connexion();
        $this->assertGuest();
        $code = $this->dernierCode();
        $this->get(route('core.double-auth'))->assertOk()->assertSee('a•••@exemple.test')->assertDontSee('awa@exemple.test')->assertDontSee($code);

        // Un second clic aussitôt n'annule pas le code qui vient de partir.
        $this->post(route('core.double-auth.renvoyer'))->assertRedirect(route('core.double-auth'));
        Mail::assertSentCount(1);

        $this->post(route('core.double-auth.verifier'), ['code' => $this->faux($code)])->assertSessionHasErrors('code');
        $this->post(route('core.double-auth.verifier'), ['code' => ' '.$code.' '])->assertRedirect(route('taches.index'));
        $this->assertAuthenticatedAs($this->compte);
        $this->assertFalse($this->compte->fresh()->verifierDoubleAuth($code));
    }

    public function test_un_code_perime_ou_trop_essaye_ne_marche_plus(): void
    {
        $this->compte->activerCodeMail('awa@exemple.test');
        $codes = $this->app->make(CodeParMail::class);

        $codes->envoyer($this->compte, 'awa@exemple.test');
        $code = $this->dernierCode();
        for ($i = 0; $i < 5; $i++) {
            $this->assertNull($codes->verifier($this->compte, $this->faux($code)));
        }
        $this->assertNull($codes->verifier($this->compte, $code), 'Après cinq erreurs, même le bon code est refusé.');

        $codes->envoyer($this->compte, 'awa@exemple.test');
        $code = $this->dernierCode();
        $this->travel(11)->minutes();
        $this->assertNull($codes->verifier($this->compte, $code));

        for ($i = 0; $i < 4; $i++) {
            $this->travel(61)->seconds();
            $this->assertTrue($codes->envoyer($this->compte, 'awa@exemple.test')['ok']);
        }
        $this->travel(61)->seconds();
        $this->assertStringContainsString('code de secours', $codes->envoyer($this->compte, 'awa@exemple.test')['message']);
    }

    public function test_si_la_boite_d_envoi_tombe_un_code_de_secours_ouvre_quand_meme(): void
    {
        $secours = $this->compte->activerCodeMail('awa@exemple.test');
        config(['mail.mailers.smtp.username' => null, 'mail.default' => 'log']);

        $this->connexion();
        $this->get(route('core.double-auth'))->assertSee('Utilisez un code de secours');
        $this->post(route('core.double-auth.verifier'), ['code' => $secours[0]])->assertRedirect(route('taches.index'));
        $this->assertAuthenticatedAs($this->compte);
        $this->assertSame(7, $this->compte->fresh()->codesSecoursRestants());
    }

    public function test_un_compte_enferme_dehors_se_libere_depuis_le_serveur(): void
    {
        $this->compte->activerCodeMail('awa@exemple.test');
        $this->artisan('donalde:double-auth')->expectsOutputToContain('réglée')->assertSuccessful();
        $this->artisan('donalde:double-auth', ['--desactiver' => true])->assertFailed();
        $this->artisan('donalde:double-auth', ['email' => $this->compte->email, '--desactiver' => true])->assertSuccessful();
        $this->post(route('core.connexion'), ['email' => $this->compte->email, 'password' => self::MOT_DE_PASSE])->assertRedirect(route('taches.index'));
    }

    public function test_application_et_mail_vivent_ensemble_avec_les_memes_codes_de_secours(): void
    {
        $this->compte->activerCodeMail('awa@exemple.test');
        $secret = $this->compte->preparerDoubleAuth();
        $this->assertSame(8, $this->compte->codesSecoursRestants());
        $this->assertFalse($this->compte->verifierDoubleAuth(Totp::code($secret, Totp::pasCourant())), 'Une application pas encore confirmée n’ouvre rien.');
        $this->compte->confirmerDoubleAuth(Totp::code($secret, Totp::pasCourant() - 1));

        $this->compte->desactiverApplication();
        $this->assertSame([true, false, 8], [$this->compte->codeMailActif(), $this->compte->applicationActive(), $this->compte->codesSecoursRestants()]);
    }

    public function test_une_action_sensible_accepte_le_code_recu_par_mail(): void
    {
        $this->compte->activerCodeMail('awa@exemple.test');
        $this->actingAs($this->compte->fresh());
        $this->get(route('core.confirmation'))->assertOk()->assertSee('M’envoyer un code par mail');
        Mail::assertNothingSent();
        $this->post(route('core.confirmation.code'))->assertSessionHas('succes');
        $this->post(route('core.confirmation.confirmer'), ['password' => self::MOT_DE_PASSE, 'code' => $this->dernierCode()])->assertSessionHasNoErrors()->assertSessionHas(ExigerConfirmationRecente::CLE);
    }

    public function test_la_boite_reglee_pour_le_code_passe_avant_celle_de_donalde(): void
    {
        config(['core.code_mail.serveur' => 'smtp.autre.test', 'core.code_mail.utilisateur' => 'codes@autre.test', 'core.code_mail.port' => 587]);
        $this->app->make(CodeParMail::class)->envoyer($this->compte, 'awa@exemple.test');
        Mail::assertSent(CodeConnexionMail::class, fn (CodeConnexionMail $m): bool => $m->hasFrom('codes@autre.test'));
        $this->assertSame(['smtp.autre.test', 587, 'smtp'], [config('mail.mailers.code_connexion.host'), config('mail.mailers.code_connexion.port'), config('mail.mailers.code_connexion.scheme')]);
    }

    public function test_un_mail_de_code_se_reconnait_mais_ne_s_imite_pas(): void
    {
        $marque = MarqueInterne::ENTETE.': '.MarqueInterne::creer();
        $this->assertTrue(MarqueInterne::reconnaitre("From: a@b.test\r\n{$marque}\r\n\r\nVotre code"));
        $this->assertFalse(MarqueInterne::reconnaitre("From: a@b.test\r\n\r\n{$marque}"), 'Dans le corps, elle ne compte pas.');
        $this->assertFalse(MarqueInterne::reconnaitre('From: a@b.test'."\r\n".MarqueInterne::ENTETE.': '.str_repeat('a', 24).'.'.str_repeat('b', 64)."\r\n\r\nx"));
    }
}
