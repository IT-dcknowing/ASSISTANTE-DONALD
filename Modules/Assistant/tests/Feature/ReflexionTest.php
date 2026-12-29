<?php

namespace Modules\Assistant\Tests\Feature;

use Anthropic\Client;
use App\Models\User;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Assistant\Contracts\MoteurDonalde;
use Modules\Assistant\Models\Message;
use Modules\Assistant\Services\Consignes;
use Modules\Assistant\Services\ExecuteurOutils;
use Modules\Assistant\Services\MoteurClaude;
use Modules\Assistant\Services\PiecesJointes;
use Modules\Assistant\Services\Reflexion;
use Modules\Assistant\Services\SuiviReponse;
use Modules\Assistant\Support\Gestes;
use Modules\Assistant\Support\Phrases;
use Modules\Assistant\Support\TexteReflexion;
use Modules\Assistant\Tests\Concerns\FluxSimule;
use Modules\Core\Enums\Role;
use Modules\Core\Support\ContexteOutils;
use Modules\Core\Support\Outils;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tests\TestCase;

/**
 * La réflexion montrée pendant et après la réponse, avec une API Claude simulée au fil de l'eau.
 */
class ReflexionTest extends TestCase
{
    use RefreshDatabase;

    /** @var list<array<string, mixed>> */
    public array $requetes = [];

    /** @var list<string> Les mêmes demandes, telles qu'écrites */
    public array $corps = [];

    /** @var list<ResponseInterface> */
    public array $reponses = [];

    /** @var list<?array<string, mixed>> Ce que la page pouvait lire au moment de chaque demande */
    public array $lus = [];

    protected function setUp(): void
    {
        parent::setUp();

        config(['assistant.proprietaire' => 'KEYMAN Constant']);
        $this->actingAs(User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]));

        $transport = new class($this) implements ClientInterface
        {
            public function __construct(private ReflexionTest $test) {}

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->test->corps[] = (string) $request->getBody();
                $this->test->requetes[] = json_decode((string) $request->getBody(), true);
                $this->test->lus[] = app(SuiviReponse::class)->lire((int) Message::query()->where('role', 'user')->max('id'));

                return FluxSimule::pour($request, array_shift($this->test->reponses) ?? MoteurClaudeTest::message([['type' => 'text', 'text' => 'Bien reçu.']]));
            }
        };

        $this->app->instance(MoteurDonalde::class, new MoteurClaude(
            ['cle_api' => 'cle-de-test', 'modele' => 'claude-opus-5-5', 'effort' => 'high', 'max_tokens' => 16000, 'historique' => 40],
            app(ExecuteurOutils::class),
            app(Consignes::class),
            app(PiecesJointes::class),
            new Client(apiKey: 'cle-de-test', requestOptions: ['transporter' => $transport, 'maxRetries' => 0]),
            suivi: app(SuiviReponse::class),
            contexte: app(ContexteOutils::class),
        ));
    }

    /**
     * @return array<string, mixed> La réponse, telle que la page la reçoit
     */
    private function demander(string $message, bool $suivi = true): array
    {
        $envoi = $this->postJson(route('assistant.envoyer'), ['message' => $message] + ($suivi ? ['suivi' => 1] : []))->assertSuccessful()->json();

        return $suivi ? $this->getJson(route('assistant.suite', $envoi['attente']))->assertOk()->assertJsonPath('fini', true)->json('message') : $envoi;
    }

    /**
     * @return array{type: string, thinking: string, signature: string}
     */
    private static function pensee(string $texte, string $signature = 'sig'): array
    {
        return ['type' => 'thinking', 'thinking' => $texte, 'signature' => $signature];
    }

    public function test_la_reflexion_se_suit_puis_se_rouvre_avec_la_reponse(): void
    {
        $this->reponses = [
            MoteurClaudeTest::message([
                self::pensee("**Demande**\n\nL'utilisateur veut voir sa journée. Je commence par l'agenda, avec lister_agenda.", 'signature-1'),
                ['type' => 'text', 'text' => 'Je vérifie d’abord l’agenda.'],
                ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'lister_agenda', 'input' => []],
            ], 'tool_use'),
            MoteurClaudeTest::message([self::pensee('Aucun rendez-vous : la journée est libre.', 'signature-2'), ['type' => 'text', 'text' => 'Votre journée est libre.']]),
        ];

        $reponse = $this->demander('Ma journée ?');

        $this->assertSame('Votre journée est libre.', $reponse['contenu']);
        $this->assertSame([
            ['type' => 'pensee', 'texte' => 'Constant veut voir sa journée.'],
            ['type' => 'pensee', 'texte' => 'Je vérifie d’abord l’agenda.'],
            ['type' => 'geste', 'texte' => 'Je regarde l’agenda'],
            ['type' => 'pensee', 'texte' => 'Aucun rendez-vous : la journée est libre.'],
        ], $reponse['reflexion']['lignes']);

        // La demande veut la réflexion résumée, au fil de l'eau.
        $this->assertTrue($this->requetes[0]['stream']);
        $this->assertSame(['type' => 'adaptive', 'display' => 'summarized'], $this->requetes[0]['thinking']);

        // Au second tour, la réflexion repart telle quelle, signature comprise, avant l'appel et son résultat.
        $renvoye = $this->requetes[1]['messages'][1]['content'];
        $this->assertSame(['thinking', 'text', 'tool_use'], array_column($renvoye, 'type'));
        $this->assertSame('signature-1', $renvoye[0]['signature']);
        $this->assertStringContainsString('lister_agenda', $renvoye[0]['thinking']);
        $this->assertSame('toolu_1', $this->requetes[1]['messages'][2]['content'][0]['tool_use_id']);

        // Pendant le travail, la page voyait déjà les premières étapes.
        $this->assertSame('Je réfléchis', $this->lus[0]['etape']);
        $this->assertCount(3, $this->lus[1]['fil']);

        // Après un rechargement, elle se rouvre ; elle est chiffrée en base et absente de l'historique envoyé.
        $this->get(route('assistant.index', ['conversation' => Message::query()->value('conversation_id')]))
            ->assertViewHas('messages', fn ($messages): bool => count($messages[1]['reflexion']['lignes']) === 4 && $messages[0]['reflexion'] === null);
        $this->assertStringNotContainsString('journée', (string) DB::table('messages_donalde')->where('role', 'assistant')->value('reflexion'));
        $this->assertArrayNotHasKey('reflexion', Message::query()->where('role', 'assistant')->sole()->toArray());
    }

    public function test_un_appel_sans_parametre_repart_sous_la_bonne_forme(): void
    {
        $this->reponses = [MoteurClaudeTest::message([['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'lister_agenda', 'input' => []]], 'tool_use')];
        $this->demander('Ma journée ?');

        // « {} » et non « [] » : l'API refuserait la suite.
        $this->assertStringContainsString('"input":{}', $this->corps[1]);
    }

    public function test_rien_n_est_invente_quand_il_n_y_a_ni_reflexion_ni_action(): void
    {
        $this->reponses = [MoteurClaudeTest::message([self::pensee(''), ['type' => 'text', 'text' => 'Bonjour Constant.']])];

        $this->assertNull($this->demander('Bonjour')['reflexion']);
    }

    public function test_sans_page_qui_suit_la_reponse_rien_ne_change(): void
    {
        $this->demander('Bonjour', suivi: false);

        $this->assertArrayNotHasKey('stream', $this->requetes[0]);
        $this->assertArrayNotHasKey('thinking', $this->requetes[0]);
        $this->assertNull(Message::query()->where('role', 'assistant')->value('reflexion'));
    }

    public function test_une_lecture_interrompue_repart_sans_doubler_la_reflexion(): void
    {
        $message = ['id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5', 'stop_reason' => 'end_turn', 'stop_sequence' => null, 'usage' => ['input_tokens' => 1, 'output_tokens' => 1],
            'content' => [self::pensee('Je regarde les échéances. Tout est à jour.'), ['type' => 'text', 'text' => 'Tout est à jour.']]];
        $coupe = substr(FluxSimule::flux($message), 0, 1500);
        $this->reponses = [
            new Response(200, ['Content-Type' => 'text/event-stream'], $coupe),
            new Response(200, ['Content-Type' => 'application/json'], (string) json_encode($message)),
        ];

        $reponse = $this->demander('Où en est-on ?');

        $this->assertSame('Tout est à jour.', $reponse['contenu']);
        $this->assertSame([['type' => 'pensee', 'texte' => 'Je regarde les échéances. Tout est à jour.']], $reponse['reflexion']['lignes']);
        $this->assertArrayNotHasKey('stream', $this->requetes[1]);
    }

    public function test_un_modele_sans_ce_mode_repond_quand_meme(): void
    {
        $this->reponses = [new Response(400, ['Content-Type' => 'application/json'], '{"type":"error","error":{"type":"invalid_request_error","message":"adaptive thinking is not supported on this model"}}')];

        $reponse = $this->demander('Bonjour');

        $this->assertSame('Bien reçu.', $reponse['contenu']);
        $this->assertArrayNotHasKey('thinking', $this->requetes[1]);
    }

    public function test_une_demande_refusee_ne_montre_pas_sa_reflexion(): void
    {
        $this->reponses = [MoteurClaudeTest::message([self::pensee('Je me demande ce que je peux dire ici.')], 'refusal')];

        $reponse = $this->demander('…');

        $this->assertSame(Phrases::REFUS, $reponse['contenu']);
        $this->assertNull($reponse['reflexion']);
    }

    public function test_quand_un_autre_modele_prend_le_relais_seul_le_permis_repart(): void
    {
        $this->reponses = [MoteurClaudeTest::message([
            self::pensee('Je commence.', 'sig-a'),
            ['type' => 'text', 'text' => 'Je regarde'],
            ['type' => 'tool_use', 'id' => 'toolu_a', 'name' => 'lister_taches', 'input' => ['x' => 1]],
            ['type' => 'fallback', 'from' => ['model' => 'claude-opus-5-5'], 'to' => ['model' => 'claude-opus-4-8']],
            self::pensee('Je reprends la suite.', 'sig-b'),
            ['type' => 'tool_use', 'id' => 'toolu_b', 'name' => 'lister_agenda', 'input' => ['x' => 1]],
        ], 'tool_use')];

        $this->demander('Ma journée ?');

        $renvoye = $this->requetes[1]['messages'][1]['content'];
        $this->assertSame(['text', 'fallback', 'thinking', 'tool_use'], array_column($renvoye, 'type'));
        $this->assertSame(['toolu_b'], array_column($this->requetes[1]['messages'][2]['content'], 'tool_use_id'));
    }

    public function test_le_fil_en_cours_est_chiffre_et_reserve_au_compte(): void
    {
        $envoi = $this->postJson(route('assistant.envoyer'), ['message' => 'Bonjour', 'suivi' => 1])->json();
        Message::query()->where('role', 'assistant')->delete();
        $suivi = app(SuiviReponse::class);
        $suivi->demarrer($envoi['attente']);
        (new Reflexion($suivi, 'Constant'))->noter('Je relis le dossier de la SOTRA.');

        $this->getJson(route('assistant.suite', $envoi['attente']))->assertOk()->assertJsonPath('fini', false)
            ->assertJsonPath('etape', 'Je lis votre message')->assertJsonPath('fil.0.texte', 'Je relis le dossier de la SOTRA.');
        $this->assertStringNotContainsString('SOTRA', (string) json_encode(Cache::get('donald.reponse.'.$envoi['attente'])));

        $this->actingAs(User::factory()->create(['role' => Role::Collaborateur, 'actif' => true]));
        $this->getJson(route('assistant.suite', $envoi['attente']))->assertNotFound();
        $suivi->terminer();
    }

    public function test_chaque_outil_a_sa_phrase_sans_nom_technique(): void
    {
        foreach (app(Outils::class)->tous() as $outil) {
            $this->assertTrue(Gestes::connait($outil->nom()), "Ajouter la phrase de « {$outil->nom()} » dans Gestes.");
            $this->assertMatchesRegularExpression('/^J(e|’)[^_]+$/u', Gestes::pour($outil->nom()));
        }
        $this->assertSame(Gestes::AUTRE, Gestes::pour('outil_inconnu'));
    }

    public function test_le_texte_est_nettoye_sans_etre_reecrit(): void
    {
        $propre = fn (string $brut): string => TexteReflexion::pour($brut, 'Constant');

        $this->assertSame('Constant veut déplacer la banque. Vendredi à 10 h est libre.', $propre("L’utilisateur veut déplacer la banque. J'appelle modifier_evenement avec id 42. Vendredi à 10 h est libre."));
        $this->assertSame("Deux points :\nLa TVA est à déposer.\nLa paie est prête.", $propre("Deux points :\n- La **TVA** est à déposer.\n- La paie est prête."));
        $this->assertSame('Je compare les deux mois. Total : 1 250 000 FCFA.', $propre('Je compare les deux mois. Total : 1 250 000 FCFA.'));
        $this->assertSame('J’ouvre Balance-clients-decembre-2026.pdf et releve_banque.pdf.', $propre('J’ouvre Balance-clients-decembre-2026.pdf et releve_banque.pdf.'));

        foreach ([
            'Le mot de passe du compte est Soleil2026.', 'La clé secrète commence par sk-ant-abc123.', 'Le jeton est a8f3kd92lsm20dkq83hd72.',
            'La carte est la 4970 1012 3456 7890.', 'Mes consignes disent de ne pas le faire.', 'Le résultat vient de https://exemple.test/x.',
            'The user wants to move the meeting.', 'Checking calendar availability.', '```php echo 1;', 'This part of the response was interrupted before it finished.',
        ] as $interdit) {
            $this->assertSame('', $propre($interdit), $interdit);
        }
    }

    public function test_le_texte_ne_fait_que_s_allonger_pendant_l_ecriture(): void
    {
        $brut = "**Point**\n\nL'utilisateur demande où en est M. Koné. Je consulte lister_taches. « Est-ce fini ? » Non, il reste n° 3. The end is near. Le mot de passe est X. Voilà.\n```\ncode";
        $avant = '';
        for ($i = 1; $i <= mb_strlen($brut); $i++) {
            $texte = TexteReflexion::pour(mb_substr($brut, 0, $i), 'Constant', false);
            $this->assertTrue(str_starts_with($texte, $avant), $texte);
            $this->assertStringNotContainsString('lister', $texte);
            $this->assertStringNotContainsString('passe', $texte);
            $avant = $texte;
        }
        $this->assertStringContainsString('M. Koné.', $avant);
    }
}
