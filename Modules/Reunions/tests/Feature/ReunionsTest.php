<?php

namespace Modules\Reunions\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Modules\Assistant\Contracts\MoteurDonalde;
use Modules\Assistant\Contracts\Transcription;
use Modules\Assistant\Models\Conversation;
use Modules\Assistant\Support\Reponse;
use Modules\Core\Models\AuditLog;
use Modules\Core\Support\Outils;
use Modules\Reunions\Contracts\RedacteurRapport;
use Modules\Reunions\Enums\StatutReunion;
use Modules\Reunions\Models\Reunion;
use Modules\Reunions\Models\SegmentReunion;
use Modules\Reunions\Services\RedacteurClaude;
use Modules\Taches\Models\Tache;
use Tests\TestCase;

class ReunionsTest extends TestCase
{
    use RefreshDatabase;

    /** @var object{disponible: bool, parties: int, matieres: list<string>, notes: list<bool>} */
    private object $redacteur;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create());
        $this->redacteur();
    }

    private function redacteur(bool $disponible = true): void
    {
        $this->redacteur = new class($disponible) implements RedacteurRapport
        {
            public int $parties = 0;

            /** @var list<string> */
            public array $matieres = [];

            /** @var list<bool> */
            public array $notes = [];

            public function __construct(public bool $disponible) {}

            public function estDisponible(): bool
            {
                return $this->disponible;
            }

            public function resumerPartie(string $titre, string $extrait, int $numero, int $total): ?string
            {
                $this->parties++;

                return "Notes de la partie {$numero}.";
            }

            public function rediger(array $reunion, string $matiere, bool $notes): ?array
            {
                $this->matieres[] = $matiere;
                $this->notes[] = $notes;

                return [
                    'contexte' => 'Point sur les clients.',
                    'participants' => ['Constant', 'Awa'],
                    'points' => ['Dossier SOTRA'],
                    'decisions' => ['Relancer SOTRA'],
                    'actions' => [
                        ['qui' => 'Awa', 'quoi' => 'Envoyer la relance SOTRA', 'echeance' => '2026-12-15'],
                        ['qui' => null, 'quoi' => 'Préparer le budget', 'echeance' => 'fin du mois'],
                    ],
                    'suspens' => ['Honoraires 2027'],
                    'prochaine_etape' => 'Point lundi.',
                ];
            }
        };
        $this->app->instance(RedacteurRapport::class, $this->redacteur);
    }

    private function transcriptionServeur(bool $configuree = true): void
    {
        $this->app->instance(Transcription::class, new class($configuree) implements Transcription
        {
            public function __construct(private bool $configuree) {}

            public function estConfiguree(): bool
            {
                return $this->configuree;
            }

            public function transcrire(string $cheminAudio, string $langue = 'fr'): string
            {
                return 'Texte transcrit par le serveur.';
            }
        });
    }

    public function test_une_reunion_commence_et_s_affiche_en_direct(): void
    {
        $this->transcriptionServeur(false);

        $this->get(route('reunions.index'))->assertOk()->assertSee('Démarrer l’enregistrement');

        $reponse = $this->post(route('reunions.store'), ['titre' => 'Point mensuel', 'pole' => 'cabinet', 'participants' => 'Constant, Awa']);

        $reunion = Reunion::query()->sole();
        $reponse->assertRedirect(route('reunions.show', $reunion))->assertSessionHas('demarrer', true);
        $this->assertSame(StatutReunion::EnCours, $reunion->statut);
        $this->assertSame('navigateur', $reunion->mode_transcription);
        $this->get(route('reunions.show', $reunion))->assertOk()
            ->assertSee('reunionDirecte', false)
            ->assertSee('Point mensuel')
            ->assertSee('Terminer la réunion')
            ->assertSee('urlSegments', false);

        // Pastille « Réunion en cours » sur les autres pages : l'enregistreur y retrouve la réunion.
        $this->get(route('reunions.index'))->assertOk()
            ->assertSee('Réunion en cours')
            ->assertSee('urlTerminer', false);

        $this->post(route('reunions.store'), ['titre' => 'Autre', 'pole' => 'cabinet'])
            ->assertRedirect(route('reunions.show', $reunion))
            ->assertSessionHas('alerte');
        $this->assertSame(1, Reunion::query()->count());
    }

    public function test_les_phrases_envoyees_deux_fois_ne_sont_enregistrees_qu_une_fois(): void
    {
        $reunion = Reunion::factory()->create();
        $lot = ['segments' => [
            ['sequence' => 1, 'debut' => 5, 'texte' => 'Bonjour à tous.'],
            ['sequence' => 2, 'debut' => 9, 'texte' => 'Premier point : SOTRA.'],
        ]];

        $this->postJson(route('reunions.segments', $reunion), $lot)->assertOk()->assertJson(['ok' => true]);
        $this->postJson(route('reunions.segments', $reunion), $lot)->assertOk();

        $this->assertSame(2, $reunion->segments()->count());

        $reunion->update(['statut' => StatutReunion::Terminee]);
        $this->postJson(route('reunions.segments', $reunion), $lot)->assertStatus(409);
    }

    public function test_l_audio_est_transcrit_par_le_serveur_puis_archive(): void
    {
        Storage::fake('local');
        $this->transcriptionServeur();
        $reunion = Reunion::factory()->create(['mode_transcription' => 'serveur']);

        $this->post(route('reunions.audio', $reunion), [
            'audio' => UploadedFile::fake()->create('morceau.webm', 200, 'audio/webm'),
            'debut' => 60,
            'duree' => 60,
        ], ['Accept' => 'application/json'])->assertOk();

        $segment = $reunion->segments()->sole();
        $this->assertSame(SegmentReunion::SERVEUR, $segment->source);
        $this->assertSame('Texte transcrit par le serveur.', $segment->texte);
        $this->assertSame([], Storage::disk('local')->files($reunion->dossierAudio()));
        $this->assertCount(1, $reunion->fichiersAudio());
    }

    public function test_l_audio_est_refuse_sans_transcription_serveur_ou_si_ce_n_est_pas_de_l_audio(): void
    {
        Storage::fake('local');
        $this->transcriptionServeur(false);
        $reunion = Reunion::factory()->create(['mode_transcription' => 'serveur']);

        $this->post(route('reunions.audio', $reunion), ['audio' => UploadedFile::fake()->create('m.webm', 10, 'audio/webm'), 'debut' => 0, 'duree' => 60], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $this->transcriptionServeur();
        $this->post(route('reunions.audio', $reunion), ['audio' => UploadedFile::fake()->create('script.php', 10, 'text/x-php'), 'debut' => 0, 'duree' => 60], ['Accept' => 'application/json'])
            ->assertStatus(422)->assertJsonValidationErrors('audio');
    }

    public function test_le_compte_rendu_prefere_la_transcription_serveur_et_comble_les_trous(): void
    {
        $reunion = Reunion::factory()->create();
        $reunion->segments()->createMany([
            ['source' => 'navigateur', 'sequence' => 1, 'debut_seconde' => 10, 'texte' => 'phrase navigateur couverte'],
            ['source' => 'serveur', 'sequence' => 1, 'debut_seconde' => 0, 'duree_seconde' => 60, 'texte' => 'minute un transcrite par le serveur'],
            ['source' => 'navigateur', 'sequence' => 2, 'debut_seconde' => 75, 'texte' => 'phrase navigateur hors audio'],
        ]);

        $this->post(route('reunions.terminer', $reunion))->assertRedirect(route('reunions.show', $reunion));

        $reunion->refresh();
        $this->assertSame(StatutReunion::Terminee, $reunion->statut);
        $this->assertSame('Point sur les clients.', $reunion->rapport['contexte']);
        $matiere = $this->redacteur->matieres[0];
        $this->assertStringContainsString('minute un transcrite par le serveur', $matiere);
        $this->assertStringContainsString('[0:01:15] phrase navigateur hors audio', $matiere);
        $this->assertStringNotContainsString('phrase navigateur couverte', $matiere);

        $this->get(route('reunions.show', $reunion))->assertOk()->assertSee('Envoyer la relance SOTRA')->assertSee('Honoraires 2027');
        $this->get(route('reunions.transcription', $reunion))->assertOk()->assertSee('phrase navigateur couverte');
    }

    public function test_une_longue_reunion_est_resumee_par_parties(): void
    {
        config(['reunions.rapport.caracteres_par_partie' => 5000]);
        $reunion = Reunion::factory()->create(['debut_at' => now()->subHours(8)]);
        $reunion->segments()->createMany(collect(range(1, 400))->map(fn (int $i): array => [
            'source' => 'navigateur', 'sequence' => $i, 'debut_seconde' => $i * 70, 'texte' => "Intervention numéro {$i} sur les dossiers du cabinet et les échéances fiscales.",
        ])->all());

        $this->post(route('reunions.terminer', $reunion));

        $this->assertGreaterThan(1, $this->redacteur->parties);
        $this->assertSame([true], $this->redacteur->notes);
        $this->assertStringContainsString('Notes de la partie 1.', $this->redacteur->matieres[0]);
        $this->assertSame(StatutReunion::Terminee, $reunion->fresh()->statut);
    }

    public function test_sans_moteur_le_rapport_attend_puis_peut_etre_relance(): void
    {
        $this->redacteur(false);
        $reunion = Reunion::factory()->create();
        $reunion->segments()->create(['source' => 'navigateur', 'sequence' => 1, 'debut_seconde' => 3, 'texte' => 'Ordre du jour.']);

        $this->post(route('reunions.terminer', $reunion));

        $this->assertSame(StatutReunion::EnAttenteMoteur, $reunion->fresh()->statut);
        $this->get(route('reunions.show', $reunion))->assertSee('Rapport en attente du moteur')->assertSee('Relancer la rédaction');

        $this->redacteur();
        $this->post(route('reunions.regenerer', $reunion));
        $this->assertSame(StatutReunion::Terminee, $reunion->fresh()->statut);
    }

    public function test_le_filet_de_securite_redige_les_rapports_en_attente_quand_le_moteur_revient(): void
    {
        $reunion = Reunion::factory()->create(['statut' => StatutReunion::EnAttenteMoteur, 'fin_at' => now()]);
        $reunion->segments()->create(['source' => 'navigateur', 'sequence' => 1, 'debut_seconde' => 3, 'texte' => 'Ordre du jour.']);

        $this->artisan('donald:reunions:finaliser')->assertSuccessful();

        $this->assertSame(StatutReunion::Terminee, $reunion->fresh()->statut);
    }

    public function test_la_verification_chaque_minute_ne_multiplie_pas_les_appels(): void
    {
        $redacteur = Mockery::mock(RedacteurRapport::class);
        $redacteur->shouldReceive('estDisponible')->andReturn(true);
        $redacteur->shouldReceive('rediger')->twice()->andReturn(null);
        $this->app->instance(RedacteurRapport::class, $redacteur);
        $reunion = Reunion::factory()->create(['statut' => StatutReunion::Redaction, 'fin_at' => now()->subMinutes(3)]);
        $reunion->segments()->create(['source' => 'navigateur', 'sequence' => 1, 'debut_seconde' => 3, 'texte' => 'Ordre du jour.']);

        for ($minute = 0; $minute < 7; $minute++) {
            $this->artisan('donald:reunions:finaliser')->assertSuccessful();
            $this->travel(1)->minutes();
        }

        $this->assertSame(StatutReunion::EnAttenteMoteur, $reunion->fresh()->statut);
    }

    public function test_les_actions_deviennent_des_taches_une_seule_fois(): void
    {
        $reunion = Reunion::factory()->terminee()->create(['titre' => 'Point clients']);

        $this->post(route('reunions.taches', $reunion))->assertSessionHas('succes');
        $this->post(route('reunions.taches', $reunion))->assertSessionHas('alerte');

        $tache = Tache::query()->sole();
        $this->assertSame('Relancer SOTRA', $tache->titre);
        $this->assertSame('Awa', $tache->interlocuteur);
        $this->assertSame('reunion', $tache->source);
        $this->assertSame($reunion->pole, $tache->pole);
        $this->assertSame(now()->addDays(3)->toDateString(), $tache->echeance_at->toDateString());
    }

    public function test_donald_retrouve_les_decisions_d_une_reunion(): void
    {
        Reunion::factory()->terminee()->create(['titre' => 'Point clients', 'debut_at' => now()->startOfDay()->addHours(9)]);

        $resultat = $this->app->make(Outils::class)->get('lire_reunions')->executer(['periode' => 'jour']);

        $this->assertTrue($resultat['ok']);
        $this->assertSame('Point clients', $resultat['reunions'][0]['titre']);
        $this->assertSame(['Relancer SOTRA pour les pièces manquantes'], $resultat['reunions'][0]['compte_rendu']['decisions']);
    }

    public function test_la_reponse_du_moteur_est_lue_meme_entouree_de_texte(): void
    {
        $rapport = RedacteurClaude::decoder("Voici le compte rendu :\n{\"contexte\": \"Réunion budget\", \"decisions\": [\"Valider\", 3], \"actions\": [{\"qui\": \"Awa\", \"quoi\": \"Envoyer\"}, {\"qui\": \"X\"}]}\nFin.");

        $this->assertSame('Réunion budget', $rapport['contexte']);
        $this->assertSame(['Valider', '3'], $rapport['decisions']);
        $this->assertSame([['qui' => 'Awa', 'quoi' => 'Envoyer', 'echeance' => null]], $rapport['actions']);
        $this->assertSame('Texte libre', RedacteurClaude::decoder('Texte libre')['contexte']);
    }

    public function test_supprimer_une_reunion_efface_sa_transcription(): void
    {
        $reunion = Reunion::factory()->terminee()->create();
        $reunion->segments()->create(['source' => 'navigateur', 'sequence' => 1, 'debut_seconde' => 1, 'texte' => 'x']);

        $this->delete(route('reunions.destroy', $reunion))->assertRedirect(route('reunions.index'));

        $this->assertSame(0, Reunion::query()->count());
        $this->assertSame(0, SegmentReunion::query()->count());
    }

    public function test_on_demande_a_donald_de_travailler_sur_une_reunion(): void
    {
        $reunion = Reunion::factory()->terminee()->create(['titre' => 'Point clients']);
        $moteur = new class implements MoteurDonalde
        {
            public ?string $message = null;

            public function estConfigure(): bool
            {
                return true;
            }

            public function repondre(Conversation $conversation, string $message, ?string $consigne = null): Reponse
            {
                $this->message = $message;

                return new Reponse('Voici le compte rendu.');
            }
        };
        $this->app->instance(MoteurDonalde::class, $moteur);

        $reponse = $this->post(route('reunions.demander', $reunion), ['demande' => 'Fais un compte rendu pour les participants']);

        $conversation = Conversation::query()->sole();
        $reponse->assertRedirect(route('assistant.index', ['conversation' => $conversation->id]));
        $this->assertStringContainsString('Point clients', $moteur->message);
        $this->assertStringContainsString('lire_reunions (identifiant '.$reunion->id.')', $moteur->message);
        $this->assertStringContainsString('Fais un compte rendu pour les participants', $moteur->message);
        $this->assertStringStartsWith('Réunion « Point clients »', $conversation->titre);
        $this->assertSame(2, $conversation->messages()->count());
        $this->assertTrue(AuditLog::query()->where('action', 'reunion.demande_donald')->exists());

        $this->post(route('reunions.demander', $reunion), ['demande' => ''])->assertSessionHasErrors('demande');
        $this->get(route('reunions.show', $reunion))->assertSee('Demander à Donalde de travailler sur cette réunion');
    }

    public function test_donald_lit_une_reunion_precise_avec_sa_transcription(): void
    {
        $reunion = Reunion::factory()->terminee()->create(['titre' => 'Ancienne réunion', 'debut_at' => now()->subMonths(3)]);
        $reunion->segments()->create(['source' => 'navigateur', 'sequence' => 1, 'debut_seconde' => 5, 'texte' => 'On valide le budget.']);

        $outil = $this->app->make(Outils::class)->get('lire_reunions');
        $resultat = $outil->executer(['id' => $reunion->id]);

        $this->assertTrue($resultat['ok']);
        $this->assertSame('Ancienne réunion', $resultat['reunions'][0]['titre']);
        $this->assertStringContainsString('On valide le budget.', $resultat['reunions'][0]['transcription']);
        $this->assertFalse($outil->executer(['id' => 999999])['ok']);
    }
}
