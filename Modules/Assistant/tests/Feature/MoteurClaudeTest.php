<?php

namespace Modules\Assistant\Tests\Feature;

use Anthropic\Client;
use App\Models\User;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\Assistant\Contracts\MoteurDonalde;
use Modules\Assistant\Models\Conversation;
use Modules\Assistant\Models\Message;
use Modules\Assistant\Services\Consignes;
use Modules\Assistant\Services\ExecuteurOutils;
use Modules\Assistant\Services\MoteurClaude;
use Modules\Assistant\Services\PiecesJointes;
use Modules\Assistant\Support\Phrases;
use Modules\Assistant\Tests\Concerns\FichierDEssai;
use Modules\Core\Enums\Role;
use Modules\Core\Support\Outils;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tests\TestCase;

/**
 * Vérifie, sans réseau, ce qui est réellement envoyé à Claude.
 */
class MoteurClaudeTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array<string, mixed>> */
    public array $requetes = [];

    /** @var list<ResponseInterface> */
    public array $reponses = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->actingAs(User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]));

        $transport = new class($this) implements ClientInterface
        {
            public function __construct(private MoteurClaudeTest $test) {}

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->test->requetes[] = json_decode((string) $request->getBody(), true);

                return array_shift($this->test->reponses) ?? MoteurClaudeTest::message([['type' => 'text', 'text' => 'Bien reçu.']]);
            }
        };
        $client = new Client(apiKey: 'cle-de-test', requestOptions: ['transporter' => $transport, 'maxRetries' => 0]);

        $this->app->instance(MoteurDonalde::class, new MoteurClaude(
            ['cle_api' => 'cle-de-test', 'modele' => 'claude-opus-5-5', 'effort' => 'high', 'max_tokens' => 16000, 'historique' => 40],
            app(ExecuteurOutils::class),
            app(Consignes::class),
            app(PiecesJointes::class),
            $client,
        ));
    }

    /**
     * @param  list<array<string, mixed>>  $contenu
     */
    public static function message(array $contenu, string $motif = 'end_turn'): ResponseInterface
    {
        return new Response(200, ['Content-Type' => 'application/json'], (string) json_encode([
            'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5', 'content' => $contenu,
            'stop_reason' => $motif, 'stop_sequence' => null, 'usage' => ['input_tokens' => 1, 'output_tokens' => 1],
        ]));
    }

    public function test_le_dernier_message_ne_part_qu_une_fois(): void
    {
        $this->postJson(route('assistant.envoyer'), ['message' => 'Question unique'])->assertOk()->assertJsonPath('reponse', 'Bien reçu.');

        $this->assertCount(1, $this->requetes);
        $this->assertSame(1, substr_count((string) json_encode($this->requetes[0]['messages']), 'Question unique'));
        $this->assertCount(1, $this->requetes[0]['messages']);
    }

    public function test_les_pdf_et_les_images_joints_sont_transmis_avant_le_texte(): void
    {
        $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF";
        $this->post(route('assistant.envoyer'), [
            'message' => 'Que dit ce contrat ?',
            'fichiers' => [
                UploadedFile::fake()->createWithContent('contrat.pdf', $pdf),
                UploadedFile::fake()->image('photo.jpg', 3000, 1500),
            ],
        ], ['Accept' => 'application/json'])->assertOk();

        $contenu = $this->requetes[0]['messages'][0]['content'];
        [$document, $image] = $contenu;
        $texte = end($contenu);
        $this->assertSame('document', $document['type']);
        $this->assertSame('application/pdf', $document['source']['media_type']);
        $this->assertSame($pdf, base64_decode($document['source']['data']));
        $this->assertSame('contrat.pdf', $document['title']);
        $this->assertSame('image', $image['type']);
        $this->assertSame([2000, 1000], array_slice((array) getimagesizefromstring(base64_decode($image['source']['data'])), 0, 2));
        $this->assertStringContainsString('Que dit ce contrat ?', $texte['text']);
        $this->assertStringNotContainsString('pieces-jointes', (string) json_encode(array_slice($contenu, 2)));

        // Le fichier reste lisible pour la question suivante.
        $this->postJson(route('assistant.envoyer'), ['message' => 'Et la durée ?', 'conversation' => Conversation::query()->value('id')])->assertOk();
        $this->assertSame('document', $this->requetes[1]['messages'][0]['content'][0]['type']);
    }

    public function test_un_fichier_illisible_est_annonce(): void
    {
        $this->post(route('assistant.envoyer'), ['message' => 'Regarde', 'fichiers' => [UploadedFile::fake()->createWithContent('archive.bin', "\x00\x01\x02")]], ['Accept' => 'application/json'])->assertOk();

        $this->assertStringContainsString('NON LU', (string) json_encode($this->requetes[0]['messages']));
    }

    public function test_un_pdf_refuse_par_l_api_ne_bloque_pas_la_discussion(): void
    {
        $this->reponses = [new Response(400, ['Content-Type' => 'application/json'], '{"type":"error","error":{"type":"invalid_request_error","message":"The PDF is password protected"}}')];

        $this->post(route('assistant.envoyer'), ['message' => 'Lis', 'fichiers' => [UploadedFile::fake()->createWithContent('protege.pdf', "%PDF-1.4\n%%EOF")]], ['Accept' => 'application/json'])
            ->assertOk()->assertJsonPath('reponse', 'Bien reçu.');

        $this->assertCount(2, $this->requetes);
        $this->assertStringContainsString('protege.pdf', $this->requetes[1]['messages'][0]['content'][0]['text']);
    }

    public function test_un_fichier_prepare_par_un_outil_est_remis_sans_montrer_son_emplacement(): void
    {
        app(Outils::class)->enregistrer(FichierDEssai::class);
        $this->reponses = [
            self::message([['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'fichier_d_essai', 'input' => new \stdClass]], 'tool_use'),
            self::message([['type' => 'text', 'text' => 'Voici la fiche.']]),
        ];
        $this->postJson(route('assistant.envoyer'), ['message' => 'Remplis la fiche'])->assertOk();

        $this->assertSame('fiche rempli.xlsx', Message::query()->where('role', 'assistant')->sole()->pieces[0]['nom']);
        $resultat = $this->requetes[1]['messages'][2]['content'][0]['content'];
        $this->assertStringContainsString('fiche rempli.xlsx', $resultat);
        $this->assertStringNotContainsString('pieces-jointes', $resultat);
    }

    public function test_les_actions_passees_sont_dans_un_journal_et_les_pannes_retirees(): void
    {
        $conversation = Conversation::query()->create(['titre' => 'Test']);
        $conversation->ajouter('assistant', 'Voici votre journée.');
        $conversation->ajouter('user', 'Écris à Koné');
        $conversation->ajouter('assistant', 'Je l’envoie ?', [['outil' => 'envoyer_sms', 'resume' => 'À confirmer', 'ok' => false, 'reference' => 7]]);
        $conversation->ajouter('user', 'Oui');
        $conversation->ajouter('assistant', Phrases::MOTEUR_INJOIGNABLE);

        $this->postJson(route('assistant.envoyer'), ['message' => 'Alors ?', 'conversation' => $conversation->id])->assertOk();

        $messages = $this->requetes[0]['messages'];
        $this->assertSame('user', $messages[0]['role']);
        $this->assertSame('Voici votre journée.', $messages[1]['content']);
        $this->assertSame('Je l’envoie ?', $messages[3]['content']);
        $this->assertStringContainsString('envoi_id 7', $messages[4]['content'][0]['text']);
        $this->assertStringNotContainsString('joindre mon moteur', (string) json_encode($messages, JSON_UNESCAPED_UNICODE));
    }

    public function test_les_outils_sont_executes_et_le_dernier_tour_oblige_a_conclure(): void
    {
        $this->reponses = array_map(fn (): ResponseInterface => self::message([['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'inconnu', 'input' => ['a' => 1]]], 'tool_use'), range(1, 19));

        $this->postJson(route('assistant.envoyer'), ['message' => 'Analyse tout'])->assertOk()->assertJsonPath('reponse', 'Bien reçu.');

        $this->assertCount(20, $this->requetes);
        $this->assertArrayNotHasKey('tool_choice', $this->requetes[0]);
        $this->assertSame('none', $this->requetes[19]['tool_choice']['type']);
        $this->assertSame('toolu_1', $this->requetes[1]['messages'][2]['content'][0]['tool_use_id']);
    }

    public function test_une_reponse_coupee_ou_vide_est_dite_clairement(): void
    {
        $this->reponses = [self::message([['type' => 'text', 'text' => 'Début']], 'max_tokens'), self::message([])];

        $this->postJson(route('assistant.envoyer'), ['message' => 'Long'])->assertOk();
        $this->postJson(route('assistant.envoyer'), ['message' => 'Vide'])->assertOk()->assertJsonPath('reponse', Phrases::SANS_REPONSE);

        $this->assertStringContainsString('continue', Message::query()->where('role', 'assistant')->oldest('id')->value('contenu'));
    }

    public function test_un_texte_ponctuel_se_redige_sans_outil(): void
    {
        app(MoteurDonalde::class)->repondre(new Conversation, 'Trois rendez-vous', 'Deux phrases maximum.');

        $this->assertArrayNotHasKey('tools', $this->requetes[0]);
        $this->assertStringContainsString('Deux phrases maximum.', $this->requetes[0]['system'][1]['text']);
        $this->assertSame('Trois rendez-vous', $this->requetes[0]['messages'][0]['content'][0]['text']);
    }
}
