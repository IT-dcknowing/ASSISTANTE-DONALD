<?php

namespace Modules\Travaux\Tests\Feature;

use Anthropic\Client;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Travaux\Enums\NiveauPreuve;
use Modules\Travaux\Enums\TypeRecherche;
use Modules\Travaux\Services\ControleSources;
use Modules\Travaux\Services\RechercheWeb;
use Modules\Travaux\Support\FaitsCites;
use Modules\Travaux\Support\TrouvaillesWeb;
use PHPUnit\Framework\Attributes\DataProvider;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tests\TestCase;

/**
 * Ce qui part vers l'API, ce qui en revient, et le contrôle de chaque élément contre sa source.
 */
class RechercheWebTest extends TestCase
{
    use RefreshDatabase;

    private const NOTE = 'https://www.dgi.gouv.ci/assets/note-fictive.html';

    private const TEXTE = "DIRECTION GENERALE DES IMPOTS\nNote de service n° 0099 du 8 décembre 2026.\nLe taux de la retenue fictive passe de 5 % à 7,5 %, conformément à l'article 36 du Code.\nLes entreprises relevant du réel déposent leur état avant le 15 janvier 2027.";

    /** @var list<array<string, mixed>> */
    public array $requetes = [];

    /** @var list<array<string, mixed>> */
    public array $reponses = [];

    private function moteur(): RechercheWeb
    {
        $transport = new class($this) implements ClientInterface
        {
            public function __construct(private RechercheWebTest $test) {}

            public function sendRequest(RequestInterface $request): ResponseInterface
            {
                $this->test->requetes[] = json_decode((string) $request->getBody(), true);
                $reponse = array_shift($this->test->reponses);

                return new Response($reponse['statut'] ?? 200, ['Content-Type' => 'application/json'], (string) json_encode($reponse['corps']));
            }
        };

        return new RechercheWeb(['cle_api' => 'cle-de-test', 'modele' => 'claude-opus-5-5'], new Client(apiKey: 'cle-de-test', requestOptions: ['transporter' => $transport, 'maxRetries' => 0]));
    }

    /**
     * @param  list<array<string, mixed>>  $contenu
     */
    private function repond(array $contenu, string $motif): void
    {
        $this->reponses[] = ['corps' => [
            'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5', 'content' => $contenu, 'stop_reason' => $motif, 'stop_sequence' => null,
            'usage' => ['input_tokens' => 10000, 'output_tokens' => 2000, 'cache_read_input_tokens' => 100000, 'cache_creation_input_tokens' => 20000, 'server_tool_use' => ['web_search_requests' => 2, 'web_fetch_requests' => 1]],
        ]];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function lecture(): array
    {
        return [
            ['type' => 'server_tool_use', 'id' => 'srv_1', 'name' => 'web_search', 'input' => ['query' => 'note de service DGI Côte d’Ivoire'], 'caller' => ['type' => 'direct']],
            ['type' => 'web_search_tool_result', 'tool_use_id' => 'srv_1', 'caller' => ['type' => 'direct'], 'content' => [
                ['type' => 'web_search_result', 'url' => self::NOTE, 'title' => 'Note de service', 'encrypted_content' => 'xx', 'page_age' => 'December 9, 2026'],
                ['type' => 'web_search_result', 'url' => 'https://presse.exemple.ci/article', 'title' => 'La retenue change', 'encrypted_content' => 'yy', 'page_age' => null],
            ]],
            ['type' => 'server_tool_use', 'id' => 'srv_2', 'name' => 'web_fetch', 'input' => ['url' => self::NOTE], 'caller' => ['type' => 'direct']],
            ['type' => 'web_fetch_tool_result', 'tool_use_id' => 'srv_2', 'caller' => ['type' => 'direct'], 'content' => ['type' => 'web_fetch_result', 'url' => self::NOTE, 'retrieved_at' => '2026-12-29T10:00:00Z', 'content' => ['type' => 'document', 'title' => 'Note', 'citations' => ['enabled' => true], 'source' => ['type' => 'text', 'media_type' => 'text/plain', 'data' => self::TEXTE]]]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function element(array $autres = []): array
    {
        return $autres + [
            'titre' => 'Retenue fictive à 7,5 %', 'organisme' => 'DGI', 'nature' => 'Note de service', 'date_publication' => '2026-12-08', 'date_effet' => null, 'echeance' => '2027-01-15',
            'ce_qui_change' => 'La retenue passe de 5 % à 7,5 % (article 36).', 'pour_qui' => 'Entreprises au réel', 'reserve' => null,
            'sources' => [['adresse' => self::NOTE, 'passage' => 'Le taux de la retenue fictive passe de 5 % à 7,5 %, conformément à l\'article 36 du Code.']],
        ];
    }

    public function test_une_recherche_part_sans_outil_de_l_application_et_reprend_apres_une_pause(): void
    {
        $this->repond($this->lecture(), 'pause_turn');
        $this->repond([['type' => 'tool_use', 'id' => 'tu_1', 'name' => 'rendre_fiches', 'input' => ['fiches' => [$this->element()], 'bilan' => 'Cherché sur le site de la DGI.'], 'caller' => ['type' => 'direct']]], 'tool_use');

        $trouvailles = $this->moteur()->chercher('Nouvelles notes de la DGI', TypeRecherche::Fiscal, now()->subDays(90), ['Ancienne note (https://x.ci)'], 100);

        $this->assertNull($trouvailles->erreur);
        $this->assertCount(1, $trouvailles->elements);
        $this->assertCount(2, $this->requetes);
        $this->assertSame(['web_search', 'web_fetch', 'rendre_fiches'], array_column($this->requetes[0]['tools'], 'name'));
        $this->assertSame(['direct'], $this->requetes[0]['tools'][1]['allowed_callers']);
        $this->assertContains('dgi.gouv.cd', $this->requetes[0]['tools'][0]['blocked_domains']);
        $this->assertSame([6, 8], [$this->requetes[0]['tools'][0]['max_uses'], $this->requetes[0]['tools'][1]['max_uses']]);
        $this->assertStringContainsString('Ancienne note', $this->requetes[0]['messages'][0]['content']);
        // La pause se reprend avec la réponse telle quelle, et les mêmes outils.
        $this->assertSame($this->requetes[0]['tools'], $this->requetes[1]['tools']);
        $this->assertCount(2, $this->requetes[1]['messages']);
        $this->assertSame('xx', $this->requetes[1]['messages'][1]['content'][1]['content'][0]['encrypted_content']);
        $this->assertSame(self::TEXTE, $this->requetes[1]['messages'][1]['content'][3]['content']['content']['source']['data']);
        // Deux passages : (10 000 × 4 + 20 000 × 5 + 100 000 × 0,2 + 2 000 × 20) / 1 M + 2 recherches à 1 cent.
        $this->assertEqualsWithDelta(0.44, $trouvailles->dollars, 0.001);

        ['fiches' => [$fiche]] = app(ControleSources::class)->controler($trouvailles, TypeRecherche::Fiscal);
        $this->assertSame(NiveauPreuve::Officiel->value, $fiche['niveau']);
        $this->assertSame(['2026-12-08', '2027-01-15'], [$fiche['date_publication'], $fiche['echeance']]);
        $this->assertSame('La retenue passe de 5 % à 7,5 % (article 36).', $fiche['ce_qui_change']);
    }

    public function test_les_fiches_oubliees_sont_reclamees_une_seule_fois(): void
    {
        $this->repond([['type' => 'text', 'text' => 'Voici ce que j’ai trouvé.']], 'end_turn');
        $this->repond([['type' => 'text', 'text' => 'Encore du texte.']], 'end_turn');

        $trouvailles = $this->moteur()->chercher('Notes', TypeRecherche::Fiscal, null, [], 100);

        $this->assertCount(2, $this->requetes);
        $this->assertStringContainsString('rendre_fiches', $this->requetes[1]['messages'][2]['content']);
        $this->assertNotNull($trouvailles->erreur);
    }

    public function test_un_petit_plafond_reduit_les_lectures_et_arrete_la_depense(): void
    {
        $this->repond($this->lecture(), 'pause_turn');

        $trouvailles = $this->moteur()->chercher('Notes', TypeRecherche::Libre, null, [], 10);

        $this->assertSame([2, 2], [$this->requetes[0]['tools'][0]['max_uses'], $this->requetes[0]['tools'][1]['max_uses']]);
        $this->assertArrayNotHasKey('blocked_domains', $this->requetes[0]['tools'][0]);
        $this->assertStringContainsString('plafond', (string) $trouvailles->erreur);
        $this->assertGreaterThan(0, $trouvailles->dollars);
    }

    public function test_la_recherche_web_coupee_chez_anthropic_se_dit_clairement(): void
    {
        $this->reponses = [['statut' => 400, 'corps' => ['type' => 'error', 'error' => ['type' => 'invalid_request_error', 'message' => 'Web search is not enabled for this organization.']]]];

        $this->assertStringContainsString('console Claude', (string) $this->moteur()->chercher('Notes', TypeRecherche::Fiscal, null, [], 100)->erreur);
    }

    /**
     * @param  array<string, mixed>  $autres
     * @return array{fiches: list<array<string, mixed>>, ecartees: int}
     */
    private function controle(array $autres, ?callable $pages = null, TypeRecherche $type = TypeRecherche::Fiscal): array
    {
        $trouvailles = new TrouvaillesWeb;
        $trouvailles->apercevoir(self::NOTE, 'Note de service', null);
        $trouvailles->lire(self::NOTE, 'Note', self::TEXTE, false);
        $trouvailles->apercevoir('https://presse.exemple.ci/article', 'La retenue change', null);
        $pages && $pages($trouvailles);
        $trouvailles->elements = [$this->element($autres)];

        return app(ControleSources::class)->controler($trouvailles, $type);
    }

    public function test_sans_source_vue_un_element_ne_passe_pas(): void
    {
        $resultat = $this->controle(['sources' => [['adresse' => 'https://www.dgi.gouv.ci/invente.pdf', 'passage' => 'texte']]]);

        $this->assertSame([[], 1], [$resultat['fiches'], $resultat['ecartees']]);
    }

    public function test_un_taux_un_article_ou_une_date_absents_de_la_source_sont_retires(): void
    {
        [$fiche] = $this->controle(['titre' => 'Retenue à 9 %', 'date_publication' => '2026-11-02', 'ce_qui_change' => 'Le taux passe à 7,5 % selon l’article 1145, dès le 1er mars 2027, sous 30 jours.'])['fiches'];

        $this->assertStringNotContainsString('9 %', $fiche['titre']);
        $this->assertNull($fiche['date_publication']);
        $this->assertStringContainsString('7,5 %', $fiche['ce_qui_change']);
        foreach (['1145', '1er mars', '30'] as $invente) {
            $this->assertStringNotContainsString($invente, $fiche['ce_qui_change']);
        }
        $this->assertStringContainsString('absent de la source', $fiche['motif']);
    }

    public function test_la_fiabilite_dit_ce_qui_a_vraiment_ete_lu(): void
    {
        $sansChiffre = ['titre' => 'La retenue change', 'ce_qui_change' => 'La retenue change.', 'date_publication' => null, 'echeance' => null];
        $niveau = fn (array $autres, ?callable $pages = null, TypeRecherche $type = TypeRecherche::Fiscal): string => $this->controle($autres + $sansChiffre, $pages, $type)['fiches'][0]['niveau'];

        // Page seulement aperçue dans les résultats, puis passage inventé, puis presse lue.
        $this->assertSame('a_verifier', $niveau(['sources' => [['adresse' => 'https://presse.exemple.ci/article', 'passage' => null]]]));
        $this->assertSame('a_verifier', $niveau(['sources' => [['adresse' => self::NOTE, 'passage' => 'Cette phrase ne figure nulle part dans la note.']]]));
        $presse = fn (TrouvaillesWeb $t) => $t->lire('https://presse.exemple.ci/article', 'Article', 'Selon nos informations, la retenue change bientôt pour tous.', false);
        $source = ['sources' => [['adresse' => 'http://www.presse.exemple.ci/article/', 'passage' => 'la retenue change bientôt pour tous']]];
        $this->assertSame('rapporte', $niveau($source, $presse));
        $this->assertSame('lu', $niveau($source, $presse, TypeRecherche::Concurrence));
    }

    public function test_un_pdf_lu_garde_ses_chiffres_mais_les_signale_a_controler(): void
    {
        $pdf = 'https://www.dgi.gouv.ci/assets/note.pdf';
        $resultat = $this->controle(['sources' => [['adresse' => $pdf, 'passage' => 'quelconque passage du document scanné']]], fn (TrouvaillesWeb $t) => $t->lire($pdf, 'Note scannée', '', true));
        [$fiche] = $resultat['fiches'];

        $this->assertSame('officiel', $fiche['niveau']);
        $this->assertStringContainsString('7,5 %', $fiche['ce_qui_change']);
        $this->assertContains('7,5 %', $fiche['a_controler']);
        $this->assertContains('08/12/2026', $fiche['a_controler']);
        $this->assertNull($fiche['passage']);
    }

    public function test_une_citation_rendue_par_l_api_vaut_texte_de_la_page(): void
    {
        $pdf = 'https://www.dgi.gouv.ci/assets/note.pdf';
        [$fiche] = $this->controle(['sources' => [['adresse' => $pdf, 'passage' => null]]], function (TrouvaillesWeb $t) use ($pdf): void {
            $t->lire($pdf, 'Note scannée', '', true);
            $t->citer(null, 'Note scannée', 'passe de 5 % à 7,5 % (art. 36)');
        })['fiches'];

        $this->assertNotContains('7,5 %', $fiche['a_controler']);
        $this->assertContains('08/12/2026', $fiche['a_controler']);
    }

    #[DataProvider('ecritures')]
    public function test_un_meme_fait_se_reconnait_sous_plusieurs_ecritures(string $fiche, string $source, bool $attendu): void
    {
        $connus = FaitsCites::dans($source);
        foreach (array_keys(FaitsCites::dans($fiche)) as $cle) {
            $this->assertSame($attendu, FaitsCites::confirme($cle, $connus), $cle);
        }
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function ecritures(): array
    {
        return [
            'date en lettres et en chiffres' => ['le 10/12/2026', 'jusqu’au 10 DÉCEMBRE 2026', true],
            'date sans année à la source' => ['le 10 décembre 2026', 'Exercice 2026 : au plus tard le 10 décembre', true],
            'autre jour' => ['le 11 décembre 2026', 'au plus tard le 10 décembre 2026', false],
            'autre année' => ['le 10 décembre 2027', 'au plus tard le 10 décembre 2026', false],
            'milliers' => ['200 000 000 FCFA', 'deux cents millions (200.000.000) de francs', true],
            'millions' => ['200 millions', '200 000 000 F', true],
            'taux' => ['2,5 %', '2.5%', true],
            'taux voisin' => ['25 %', '2,5 %', false],
            'petit nombre en lettres' => ['sous 15 jours', 'dans un délai de quinze jours', true],
            'petit nombre faux' => ['sous 5 jours', 'dans un délai de quinze jours', false],
            'articles' => ['article 36', 'Les articles 12 et 36 sont modifiés', true],
            'article absent' => ['article 37', 'Les articles 12 et 36 sont modifiés', false],
        ];
    }
}
