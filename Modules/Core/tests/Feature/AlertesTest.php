<?php

namespace Modules\Core\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Agenda\Models\Evenement;
use Modules\Core\Enums\Role;
use Modules\Core\Http\Middleware\ExigerConfirmationRecente;
use Modules\Core\Models\AppareilAlerte;
use Modules\Core\Models\Setting;
use Modules\Core\Notifications\RappelAutonomeNotification;
use Modules\Core\Services\PousseeWeb;
use Modules\Taches\Models\Tache;
use OpenSSLAsymmetricKey;
use Tests\TestCase;

class AlertesTest extends TestCase
{
    use RefreshDatabase;

    private const ADRESSE = 'https://fcm.googleapis.com/fcm/send/abc';

    private const SECRET = '0123456789abcdef';

    private OpenSSLAsymmetricKey $cleAppareil;

    private function pointAppareil(): string
    {
        $this->cleAppareil = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $ec = openssl_pkey_get_details($this->cleAppareil)['ec'];

        return "\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
    }

    private function abonner(User $utilisateur): AppareilAlerte
    {
        return AppareilAlerte::abonnerNavigateur($utilisateur, 'Chrome sur Android', self::ADRESSE, PousseeWeb::encoder($this->pointAppareil()), PousseeWeb::encoder(self::SECRET));
    }

    /**
     * Lecture par l'appareil, écrite ici séparément du code de l'application.
     *
     * @return array<string, mixed>
     */
    private function dechiffrer(string $corps): array
    {
        $sel = substr($corps, 0, 16);
        $serveur = substr($corps, 21, ord($corps[20]));
        $chiffre = substr($corps, 21 + strlen($serveur));
        $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$serveur), 64, "\n").'-----END PUBLIC KEY-----';
        $ec = openssl_pkey_get_details($this->cleAppareil)['ec'];
        $moi = "\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT);
        $partage = openssl_pkey_derive(openssl_pkey_get_public($pem), $this->cleAppareil, 32);
        $ikm = hash_hkdf('sha256', $partage, 32, "WebPush: info\0".$moi.$serveur, self::SECRET);
        $clair = openssl_decrypt(substr($chiffre, 0, -16), 'aes-128-gcm', hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $sel), OPENSSL_RAW_DATA, hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $sel), substr($chiffre, -16));
        $this->assertIsString($clair, 'Message illisible par l’appareil');

        return json_decode(rtrim($clair, "\x02"), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_le_chiffrement_suit_l_exemple_de_la_norme_rfc_8291(): void
    {
        $prive = PousseeWeb::decoder('yfWPiYE-n46HLnH0KqZOF1fJJU3MYrct3AELtAQ-oRw');
        $public = PousseeWeb::decoder('BP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A8');
        $der = hex2bin('30770201010420').$prive.hex2bin('a00a06082a8648ce3d030107a144034200').$public;
        $cle = openssl_pkey_get_private("-----BEGIN EC PRIVATE KEY-----\n".chunk_split(base64_encode($der), 64, "\n").'-----END EC PRIVATE KEY-----');

        $corps = app(PousseeWeb::class)->chiffrer(
            'When I grow up, I want to be a watermelon',
            PousseeWeb::decoder('BCVxsr7N_eNgVRqvHtD0zTZsEc6-VV-JvLexhqUzORcxaOzi6-AYWXvTBHm4bjyPjs7Vd8pZGH6SRpkNtoIAiw4'),
            PousseeWeb::decoder('BTBZMqHH6r4Tts7J_aSIgg'),
            $cle,
            PousseeWeb::decoder('DGv6ra1nlYgDCS1FRnbzlw'),
        );

        $this->assertSame('DGv6ra1nlYgDCS1FRnbzlwAAEABBBP4z9KsN6nGRTbVYI_c7VJSPQTBtkgcy27mlmlMoZIIgDll6e3vCYLocInmYWAmS6TlzAC8wEqKK6PBru3jl7A_yl95bQpu6cVPTpK4Mqgkf1CXztLVBSt2Ks3oZwbuwXPXLWyouBWLVWGNWQexSgSxsj_Qulcy4a-fN', PousseeWeb::encoder($corps));
    }

    public function test_un_rendez_vous_proche_part_sur_le_navigateur_sans_reveler_son_objet(): void
    {
        Http::fake([self::ADRESSE => Http::response('', 201)]);
        $this->travelTo(today()->setTime(14, 5));
        $proprietaire = User::factory()->create();
        $this->abonner($proprietaire);
        Evenement::factory()->create(['titre' => 'RDV banque NSIA', 'lieu' => 'Plateau', 'debut_at' => today()->setTime(14, 30), 'toute_journee' => false]);

        $this->artisan('donald:notifications:verifier')->assertSuccessful();
        $this->artisan('donald:notifications:verifier')->assertSuccessful();

        Http::assertSentCount(1);
        Http::assertSent(function (Request $requete): bool {
            $contenu = $this->dechiffrer($requete->body());
            $this->assertSame('Rendez-vous à 14h30', $contenu['titre']);
            $this->assertStringNotContainsString('NSIA', json_encode($contenu));
            $this->assertSame('/agenda/1', $contenu['lien']);
            $this->assertFalse($contenu['silencieux']);

            [$jeton, $cle] = sscanf($requete->header('Authorization')[0], 'vapid t=%[^,], k=%s');
            [$entete, $corps, $signature] = explode('.', $jeton);
            $this->assertSame('https://fcm.googleapis.com', json_decode(PousseeWeb::decoder($corps), true)['aud']);
            $this->assertSame(64, strlen(PousseeWeb::decoder($signature)));
            $this->assertSame(app(PousseeWeb::class)->clePublique(), $cle);

            // Signature vérifiée comme le ferait le service : r et s remis au format DER.
            $entier = fn (string $n): string => "\x02".chr(strlen($n = (ord(($n = ltrim($n, "\0"))[0]) > 127 ? "\0" : '').$n)).$n;
            $rs = $entier(substr(PousseeWeb::decoder($signature), 0, 32)).$entier(substr(PousseeWeb::decoder($signature), 32));
            $pem = "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').PousseeWeb::decoder($cle)), 64, "\n").'-----END PUBLIC KEY-----';

            return openssl_verify("{$entete}.{$corps}", "\x30".chr(strlen($rs)).$rs, $pem, OPENSSL_ALGO_SHA256) === 1;
        });
    }

    public function test_le_detail_n_est_pousse_que_sur_demande(): void
    {
        Http::fake([self::ADRESSE => Http::response('', 201)]);
        $proprietaire = User::factory()->create();
        $this->abonner($proprietaire);

        $this->actingAs($proprietaire)->put(route('core.alertes.detail'), ['detail' => 1])->assertSessionHas('succes');
        $proprietaire->notify(new RappelAutonomeNotification('Loyer', 'À payer demain'));

        Http::assertSent(fn (Request $r): bool => $this->dechiffrer($r->body())['titre'] === 'Loyer');
    }

    public function test_un_abonnement_disparu_est_oublie_et_une_panne_ne_bloque_rien(): void
    {
        $proprietaire = User::factory()->create();
        $this->abonner($proprietaire);

        Http::fakeSequence()->push('', 500)->push('', 410);
        $proprietaire->notify(new RappelAutonomeNotification('Un', ''));
        $this->assertDatabaseCount('appareils_alertes', 1);
        $proprietaire->notify(new RappelAutonomeNotification('Deux', ''));

        $this->assertDatabaseCount('appareils_alertes', 0);
        $this->assertSame(2, $proprietaire->notifications()->count());
    }

    public function test_le_serveur_n_ecrit_qu_aux_services_de_notification_connus(): void
    {
        $this->actingAs(User::factory()->create());
        $cles = ['cle' => PousseeWeb::encoder($this->pointAppareil()), 'secret' => PousseeWeb::encoder(self::SECRET)];

        foreach (['http://fcm.googleapis.com/x', 'https://127.0.0.1/x', 'https://fcm.googleapis.com.pirate.test/x', 'https://fcm.googleapis.com:8443/x', 'https://a@fcm.googleapis.com/x'] as $adresse) {
            $this->postJson(route('core.alertes.navigateur'), ['adresse' => $adresse] + $cles)->assertUnprocessable();
        }
        $this->postJson(route('core.alertes.navigateur'), ['adresse' => self::ADRESSE, 'cle' => 'abc', 'secret' => 'abc'])->assertUnprocessable();
        $this->postJson(route('core.alertes.navigateur'), ['adresse' => 'https://updates.push.services.mozilla.com/wpush/v2/x'] + $cles)->assertOk();

        $ligne = DB::table('appareils_alertes')->sole();
        $this->assertStringNotContainsString('mozilla', $ligne->adresse);
    }

    public function test_l_application_android_releve_ses_alertes_avec_un_jeton_limite(): void
    {
        $this->travelTo(today()->setTime(9, 0));
        $proprietaire = User::factory()->create();
        $jeton = $this->actingAs($proprietaire)->postJson(route('core.alertes.android'))->assertOk()
            ->assertJsonPath('chemin', '/passerelle/v1/alertes')->json('jeton');
        auth()->logout();
        $this->assertDatabaseMissing('appareils_alertes', ['empreinte' => $jeton]);

        $rendezVous = Evenement::factory()->create(['titre' => 'RDV banque', 'debut_at' => today()->setTime(16, 0), 'toute_journee' => false]);
        $this->travel(1)->minutes();
        $proprietaire->notify(new RappelAutonomeNotification('Loyer', 'À payer demain', 'finances', route('core.suivi'), alerte: true));

        $reponse = $this->withToken($jeton)->getJson(route('api.v1.alertes'))->assertOk()
            ->assertJsonPath('alertes.0.titre', 'Loyer')
            ->assertJsonPath('alertes.0.discret', 'Donalde a une information pour vous')
            ->assertJsonPath('alertes.0.lien', '/a-suivre')
            ->assertJsonPath('a_programmer.0.titre', 'Rendez-vous : RDV banque')
            ->assertJsonPath('a_programmer.0.discret', 'Rendez-vous à 16h00')
            ->assertJsonPath('a_programmer.0.quand', today()->setTime(15, 30)->toIso8601String());

        // La veille du serveur signale le même rendez-vous sous la même clé : le téléphone ne sonne qu'une fois.
        $this->travelTo(today()->setTime(15, 31));
        $this->artisan('donald:notifications:verifier');
        $this->assertSame($reponse->json('a_programmer.0.cle'), $proprietaire->notifications()->where('data->categorie', 'agenda')->sole()->data['cle']);

        $this->withToken($jeton)->getJson(route('api.v1.alertes', ['depuis' => $reponse->json('maintenant')]))->assertOk()
            ->assertJsonFragment(['titre' => 'Rendez-vous : RDV banque', 'cle' => $reponse->json('a_programmer.0.cle')])
            ->assertJsonCount(0, 'a_programmer');

        // Ce jeton n'ouvre rien d'autre.
        $this->withToken($jeton)->getJson(route('api.v1.agenda'))->assertUnauthorized();
        $this->withToken($jeton)->get(route('core.suivi'))->assertRedirect(route('login'));
        $this->assertNotNull($rendezVous->fresh());
    }

    public function test_un_jeton_retire_ou_un_compte_desactive_ne_releve_plus_rien(): void
    {
        $proprietaire = User::factory()->create();
        [$appareil, $jeton] = AppareilAlerte::emettrePourAndroid($proprietaire, 'Téléphone');
        $this->withToken($jeton)->getJson(route('api.v1.alertes'))->assertOk();

        $proprietaire->forceFill(['actif' => false])->save();
        $this->withToken($jeton)->getJson(route('api.v1.alertes'))->assertUnauthorized();

        $proprietaire->forceFill(['actif' => true])->save();
        $this->actingAs($proprietaire)->delete(route('core.alertes.destroy', $appareil))->assertSessionHas('succes');
        $this->withToken($jeton)->getJson(route('api.v1.alertes'))->assertUnauthorized();
        $this->getJson(route('api.v1.alertes'), ['Authorization' => ''])->assertUnauthorized();
    }

    public function test_les_alertes_sont_reservees_au_proprietaire(): void
    {
        $collaborateur = User::factory()->create(['role' => Role::Collaborateur]);
        $appareil = AppareilAlerte::emettrePourAndroid(User::factory()->create(), 'Téléphone')[0];

        $this->actingAs($collaborateur)->get(route('core.alertes'))->assertForbidden();
        $this->actingAs($collaborateur)->postJson(route('core.alertes.android'))->assertForbidden();
        $this->actingAs(User::factory()->create())->delete(route('core.alertes.destroy', $appareil))->assertNotFound();
    }

    public function test_la_nuit_les_alertes_arrivent_sans_son_sauf_les_rendez_vous(): void
    {
        $proprietaire = User::factory()->create();
        [, $jeton] = AppareilAlerte::emettrePourAndroid($proprietaire, 'Téléphone');
        $this->travelTo(today()->addDay()->setTime(23, 15));
        $proprietaire->notify(new RappelAutonomeNotification('Courriel urgent', '', 'courriels', cle: 'a'));
        $proprietaire->notify(new RappelAutonomeNotification('Vol', '', 'agenda', cle: 'b'));

        $alertes = collect($this->withToken($jeton)->getJson(route('api.v1.alertes'))->json('alertes'))->pluck('silencieux', 'cle');

        $this->assertTrue($alertes['a']);
        $this->assertFalse($alertes['b']);
    }

    public function test_la_nuit_un_rappel_programme_sur_le_telephone_reste_silencieux_sauf_un_rendez_vous(): void
    {
        [, $jeton] = AppareilAlerte::emettrePourAndroid(User::factory()->create(), 'Téléphone');
        $this->travelTo(today()->addDay()->setTime(20, 0));
        Evenement::factory()->create(['titre' => 'Vol', 'debut_at' => today()->setTime(23, 30), 'toute_journee' => false]);
        Tache::factory()->create(['titre' => 'Fermer le dossier', 'echeance_at' => today()->setTime(23, 45)]);
        Tache::factory()->create(['titre' => 'Relire la note', 'echeance_at' => today()->addDay()->setTime(10, 15)]);

        $rappels = collect($this->withToken($jeton)->getJson(route('api.v1.alertes'))->assertOk()->json('a_programmer'))
            ->mapWithKeys(fn (array $r): array => [str($r['titre'])->afterLast(' : ')->toString() => $r['silencieux']]);

        $this->assertFalse($rappels['Vol']);
        $this->assertTrue($rappels['Fermer le dossier']);
        $this->assertFalse($rappels['Relire la note']);
    }

    public function test_la_page_dit_si_donald_travaille_seule(): void
    {
        $proprietaire = User::factory()->create();
        $this->actingAs($proprietaire)->get(route('core.alertes'))->assertOk()->assertSee('Donalde ne tourne pas seule');

        $this->artisan('donald:notifications:verifier');
        $this->get(route('core.alertes'))->assertOk()->assertSee('Donalde veille')->assertDontSee('Donalde ne tourne pas seule');

        $this->travel(1)->hours();
        $this->get(route('core.alertes'))->assertSee('Donalde ne tourne pas seule');
        $this->assertNotNull(Cache::get('donald.veille.dernier_passage'));
        $this->assertStringNotContainsString('PRIVATE KEY', json_encode(Setting::lire('alertes.vapid')));
    }

    public function test_deconnecter_les_autres_appareils_coupe_aussi_leurs_alertes(): void
    {
        $proprietaire = User::factory()->create();
        AppareilAlerte::emettrePourAndroid($proprietaire, 'Téléphone perdu');

        $this->actingAs($proprietaire)->withSession([ExigerConfirmationRecente::CLE => now()->timestamp])->delete(route('core.securite.sessions'));

        $this->assertDatabaseCount('appareils_alertes', 0);
    }
}
