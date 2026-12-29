<?php

namespace Modules\Courriels\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Modules\Core\Enums\Role;
use Modules\Core\Support\Outils;
use Modules\Core\Support\Rubriques;
use Modules\Courriels\Contracts\BoiteMail;
use Modules\Courriels\Contracts\Resumeur;
use Modules\Courriels\Models\Courriel;
use Tests\TestCase;

class CourrielsTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array{dernierUid: ?int}> */
    private array $appels = [];

    /**
     * @param  list<array{uid: int, brut: string}>  $messages
     */
    private function boite(array $messages, bool $configuree = true): void
    {
        $test = $this;
        $this->app->instance(BoiteMail::class, new class($messages, $configuree, $test) implements BoiteMail
        {
            /** @param list<array{uid: int, brut: string}> $messages */
            public function __construct(private array $messages, private bool $configuree, private CourrielsTest $test) {}

            public function estConfiguree(): bool
            {
                return $this->configuree;
            }

            public function dossier(): string
            {
                return 'INBOX';
            }

            public function relever(?int $dernierUid, Carbon $depuis, int $maximum): array
            {
                $this->test->noterAppel($dernierUid);

                return array_values(array_filter($this->messages, fn (array $m): bool => $dernierUid === null || $m['uid'] > $dernierUid));
            }
        });
    }

    public function noterAppel(?int $dernierUid): void
    {
        $this->appels[] = ['dernierUid' => $dernierUid];
    }

    private function resumeur(bool $disponible = true): void
    {
        $this->app->instance(Resumeur::class, new class($disponible) implements Resumeur
        {
            public function __construct(private bool $disponible) {}

            public function estDisponible(): bool
            {
                return $this->disponible;
            }

            public function analyser(array $courriel, array $reperes = [], array $documents = []): ?array
            {
                return ['resume' => "Résumé : {$courriel['sujet']}"];
            }

            public function detailler(string $expediteur, string $sujet, string $corps, ?string $question = null, array $documents = []): ?string
            {
                return null;
            }

            public function lireEnsemble(array $courriels): ?array
            {
                return null;
            }

            public function resumerEnsemble(string $periode, array $messages): ?array
            {
                return null;
            }

            public function synthetiser(string $expediteur, array $messages): ?string
            {
                return "Synthèse de {$expediteur} : ".count($messages).' message(s).';
            }
        });
    }

    private function brut(string $expediteur, string $sujet, string $corps): string
    {
        return "From: {$expediteur}\r\nSubject: {$sujet}\r\nDate: ".now()->subMinutes(5)->toRfc2822String()."\r\nMessage-ID: <".md5($sujet)."@exemple.test>\r\n\r\n{$corps}\r\n";
    }

    private function proprietaire(): User
    {
        return User::factory()->create(['role' => Role::Proprietaire]);
    }

    public function test_la_releve_range_les_nouveaux_courriels_et_les_fait_resumer(): void
    {
        $this->resumeur();
        $this->boite([
            ['uid' => 41, 'brut' => $this->brut('DGI <dgi@exemple.test>', 'Avis TVA', 'Déclaration attendue.')],
            ['uid' => 42, 'brut' => $this->brut('Banque <banque@exemple.test>', 'Relevé', 'Votre relevé est disponible.')],
        ]);

        // Boîte déjà reliée : ce qui arrive ensuite est expliqué message par message.
        Courriel::factory()->create(['uid' => 40, 'analyse_le' => now()]);

        $this->artisan('donald:courriels:relever')->assertSuccessful();
        $this->artisan('donald:courriels:relever')->assertSuccessful();

        $this->assertSame(3, Courriel::query()->count());
        $this->assertSame([40, 42], array_column($this->appels, 'dernierUid'));

        $avis = Courriel::query()->where('uid', 41)->sole();
        $this->assertSame('dgi@exemple.test', $avis->expediteur_email);
        $this->assertSame('Résumé : Avis TVA', $avis->resume);
        $this->assertSame('Déclaration attendue.', $avis->corps);
        $this->assertArrayNotHasKey('corps', $avis->toArray());
    }

    public function test_sans_moteur_les_courriels_sont_ranges_sans_resume(): void
    {
        $this->resumeur(disponible: false);
        $this->boite([['uid' => 7, 'brut' => $this->brut('client@exemple.test', 'Facture', 'Ci-joint la facture.')]]);

        $this->artisan('donald:courriels:relever')->assertSuccessful();

        $this->assertNull(Courriel::query()->sole()->resume);
        $this->assertSame('Ci-joint la facture.', Courriel::query()->sole()->apercu());
    }

    public function test_une_boite_non_configuree_ne_fait_rien(): void
    {
        $this->boite([], configuree: false);

        $this->artisan('donald:courriels:relever')->assertSuccessful();

        $this->assertSame([], $this->appels);
    }

    public function test_le_proprietaire_voit_ses_courriels_par_expediteur_et_demande_une_synthese(): void
    {
        $this->resumeur();
        $this->boite([]);
        Courriel::factory()->count(2)->create(['expediteur_nom' => 'Cabinet Konan', 'expediteur_email' => 'konan@exemple.test', 'resume' => 'Demande de devis.']);
        Courriel::factory()->create(['expediteur_email' => 'ancien@exemple.test', 'recu_le' => now()->subDays(40)]);

        $this->actingAs($this->proprietaire());

        $this->get(route('courriels.index'))
            ->assertOk()
            ->assertSee('Cabinet Konan')
            ->assertSee('Demande de devis.')
            ->assertDontSee('ancien@exemple.test');

        $this->post(route('courriels.synthese'), ['expediteur' => 'konan@exemple.test', 'periode' => 'semaine'])
            ->assertRedirect(route('courriels.index', ['expediteur' => 'konan@exemple.test', 'periode' => 'semaine']));

        $this->get(route('courriels.index', ['expediteur' => 'konan@exemple.test']))->assertSee('Synthèse de Cabinet Konan : 2 message(s).');
    }

    public function test_le_super_administrateur_ne_lit_pas_la_boite_du_proprietaire(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::SuperAdmin]));

        $this->get(route('courriels.index'))->assertRedirect(route('admin.index'));
    }

    public function test_donald_liste_les_courriels_du_jour_par_expediteur(): void
    {
        Courriel::factory()->create(['expediteur_nom' => 'DGI', 'expediteur_email' => 'dgi@exemple.test', 'sujet' => 'Avis TVA', 'resume' => 'TVA à déclarer avant le 15.', 'recu_le' => now()]);
        Courriel::factory()->create(['expediteur_email' => 'autre@exemple.test', 'recu_le' => now()->subDays(3)]);

        $resultat = $this->app->make(Outils::class)->get('lire_courriels')->executer(['periode' => 'jour']);

        $this->assertTrue($resultat['ok']);
        $this->assertCount(1, $resultat['expediteurs']);
        $this->assertSame('DGI', $resultat['expediteurs'][0]['expediteur']);
        $this->assertSame('TVA à déclarer avant le 15.', $resultat['expediteurs'][0]['courriels'][0]['resume']);

        $parExpediteur = $this->app->make(Outils::class)->get('lire_courriels')->executer(['periode' => 'semaine', 'expediteur' => 'autre']);
        $this->assertSame('autre@exemple.test', $parExpediteur['expediteurs'][0]['adresse']);
    }

    public function test_le_briefing_annonce_les_courriels_recus(): void
    {
        Courriel::factory()->create(['expediteur_nom' => 'DGI', 'resume' => 'TVA à déclarer.']);

        $rubriques = $this->app->make(Rubriques::class)->pour('briefing', now());
        $courriels = collect($rubriques)->firstWhere('cle', 'courriels');

        $this->assertSame('Courriels reçus (1)', $courriels['titre']);
        $this->assertSame(['DGI : TVA à déclarer.'], $courriels['lignes']);
    }

    public function test_la_boite_mail_se_regle_depuis_la_console(): void
    {
        $champs = config('administration.catalogue.boite_mail.champs');

        $this->assertTrue($champs['courriels.imap.mot_de_passe']['secret']);
        $this->assertArrayHasKey('courriels.imap.serveur', $champs);
        $this->assertFalse($this->app->make(BoiteMail::class)->estConfiguree());
    }
}
