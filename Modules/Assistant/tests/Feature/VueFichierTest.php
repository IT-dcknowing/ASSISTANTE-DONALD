<?php

namespace Modules\Assistant\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Assistant\Models\Conversation;
use Modules\Assistant\Models\Message;
use Modules\Assistant\Services\VueFichier;
use Modules\Assistant\Support\Presentation;
use Modules\Core\Enums\Role;
use Modules\Travaux\Models\FichierTravail;
use Modules\Travaux\Models\Travail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;
use ZipArchive;

/**
 * Fichiers ouverts dans le volet de droite, à côté de la discussion.
 */
class VueFichierTest extends TestCase
{
    use RefreshDatabase;

    private const W = 'xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"';

    private const S = 'xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"';

    private const A = 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"';

    private User $proprietaire;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->actingAs($this->proprietaire = User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]));
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: ?string}>
     */
    public static function vues(): array
    {
        return [
            'image' => ['photo.png', 'image/png', 'image'],
            'pdf' => ['Rapport.PDF', 'application/pdf', 'pdf'],
            'word' => ['a.docx', 'application/zip', 'page'],
            'excel' => ['a.xlsx', 'application/zip', 'page'],
            'page web' => ['a.html', 'text/html', 'page'],
            'son' => ['a.mp3', 'audio/mpeg', 'media'],
            'ancien Excel' => ['a.xls', 'application/vnd.ms-excel', null],
            'image au type inconnu' => ['scan.JPG', 'application/octet-stream', 'image'],
            'dessin SVG' => ['a.svg', 'image/svg+xml', 'page'],
            'archive' => ['a.zip', 'application/zip', 'page'],
            'message Outlook' => ['a.msg', 'application/vnd.ms-outlook', null],
        ];
    }

    #[DataProvider('vues')]
    public function test_chaque_type_s_ouvre_a_sa_facon_ou_se_telecharge(string $nom, string $mime, ?string $vue): void
    {
        $this->assertSame($vue, VueFichier::de($nom, $mime, 1000));
    }

    public function test_un_document_trop_lourd_se_telecharge_seulement(): void
    {
        $this->assertNull(VueFichier::de('a.xlsx', 'application/zip', 20_000_000));
    }

    public function test_un_document_word_s_affiche_coupe_de_l_application(): void
    {
        $corps = '<w:p><w:pPr><w:pStyle w:val="Heading1"/></w:pPr><w:r><w:t>Synthèse</w:t></w:r></w:p>'
            .'<w:p><w:r><w:rPr><w:b/></w:rPr><w:t>&lt;script&gt;alert(1)&lt;/script&gt;</w:t></w:r></w:p>'
            .'<w:tbl><w:tr><w:tc><w:p><w:r><w:t>SOTRA</w:t></w:r></w:p></w:tc></w:tr></w:tbl>';

        $page = $this->apercu('Rapport.docx', $this->archive(['word/document.xml' => '<w:document '.self::W.'><w:body>'.$corps.'</w:body></w:document>']));

        $page->assertOk()->assertSee('Synthèse')->assertSee('SOTRA')->assertSee('<script>alert(1)</script>')->assertDontSee('<script', false);
        $this->isolee($page);
    }

    public function test_un_classeur_excel_montre_feuilles_dates_et_montants(): void
    {
        $page = $this->apercu('Balance.xlsx', $this->archive([
            'xl/workbook.xml' => '<workbook '.self::S.' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Balance &amp; soldes" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Target="worksheets/sheet1.xml"/></Relationships>',
            'xl/styles.xml' => '<styleSheet '.self::S.'><cellXfs><xf numFmtId="0"/><xf numFmtId="14" applyNumberFormat="1"/></cellXfs></styleSheet>',
            'xl/sharedStrings.xml' => '<sst '.self::S.'><si><t>Client &lt;b&gt;</t></si></sst>',
            'xl/worksheets/sheet1.xml' => '<worksheet '.self::S.'><sheetData><row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" s="1"><v>46380</v></c><c r="C1"><v>1500000</v></c></row></sheetData></worksheet>',
        ]));

        $page->assertOk()->assertSee('Balance & soldes')->assertSee('Client <b>')->assertSee('24/12/2026')->assertDontSee('Client <b>', false);
        $this->assertMatchesRegularExpression('/1\D{0,12}500\D{0,12}000/u', (string) $page->getContent());
        $this->isolee($page);
    }

    public function test_une_presentation_montre_son_texte_et_le_dit(): void
    {
        $page = $this->apercu('Offre.pptx', $this->archive([
            'ppt/slides/slide1.xml' => '<p:sld '.self::A.'><p:cSld><p:spTree><p:sp><p:txBody><a:p><a:r><a:t>Offre 2027</a:t></a:r></a:p></p:txBody></p:sp></p:spTree></p:cSld></p:sld>',
        ]));

        $page->assertOk()->assertSee('Offre 2027')->assertSee('Seul le texte');
    }

    public function test_un_csv_et_un_texte_s_affichent_sans_rien_executer(): void
    {
        $this->apercu('clients.csv', "Client;Ville\n<img src=x onerror=alert(1)>;Abidjan\n")
            ->assertOk()->assertSee('Abidjan')->assertSee('<img src=x onerror=alert(1)>')->assertDontSee('<img src=x', false);

        $this->isolee($this->apercu('notes.txt', "Rappel : é\n<script>alert(1)</script>")
            ->assertOk()->assertSee('Rappel : é')->assertDontSee('<script', false));
    }

    public function test_un_fichier_abime_ou_piege_le_dit_au_lieu_d_echouer(): void
    {
        $piege = '<!DOCTYPE w [<!ENTITY x SYSTEM "file:///etc/passwd">]><w:document '.self::W.'><w:body><w:p><w:r><w:t>&x;</w:t></w:r></w:p></w:body></w:document>';

        foreach (['pas une archive', $this->archive(['word/document.xml' => $piege]), $this->archive(['autre.xml' => '<a/>'])] as $contenu) {
            $this->apercu('casse.docx', $contenu)->assertOk()->assertSee('ne se lit pas ici')->assertDontSee('root:');
        }
    }

    public function test_un_fichier_sans_apercu_se_telecharge(): void
    {
        $this->apercu('ancien.xls', 'xxx')->assertDownload('ancien.xls');
        $this->apercu('Rapport.pdf', '%PDF-1.4')->assertDownload('Rapport.pdf');
    }

    public function test_l_apercu_reste_reserve_au_compte_de_la_discussion(): void
    {
        $message = $this->message('notes.txt', 'confidentiel');
        $this->assertSame('page', Presentation::message($message)['fichiers'][0]['vue']);

        $this->actingAs(User::factory()->create(['role' => Role::Collaborateur, 'actif' => true]));
        $this->get(route('assistant.fichier', [$message, 0, 'apercu' => 1]))->assertNotFound()->assertDontSee('confidentiel');
    }

    public function test_le_fichier_d_un_agent_s_ouvre_aussi_pour_son_seul_compte(): void
    {
        $collaborateur = User::factory()->create(['role' => Role::Collaborateur, 'actif' => true]);
        $travail = Travail::factory()->termine()->create(['user_id' => $collaborateur->id]);
        Storage::disk('local')->put($chemin = "travaux/{$travail->id}/sorties/x.csv", "Client;Solde\nSOTRA;12\n");
        $fichier = $travail->fichiers()->create(['sens' => FichierTravail::SORTIE, 'nom' => 'x.csv', 'chemin' => $chemin, 'mime' => 'text/csv', 'taille' => 24]);
        $voir = $fichier->pourLeVolet()['voir'];

        $this->isolee($this->actingAs($collaborateur)->get($voir)->assertOk()->assertSee('SOTRA'));
        $this->get(route('travaux.fichier', [$travail, $fichier]))->assertDownload('x.csv');

        $this->actingAs(User::factory()->create(['role' => Role::Collaborateur, 'actif' => true]))->get($voir)->assertNotFound();
    }

    private function isolee(TestResponse $page): void
    {
        $politique = (string) $page->headers->get('Content-Security-Policy');
        $this->assertStringStartsWith('sandbox ', $politique);
        $this->assertStringContainsString("default-src 'none'", $politique);
        $this->assertStringNotContainsString('allow-scripts', $politique);
        $this->assertStringNotContainsString('allow-same-origin', $politique);
    }

    private function apercu(string $nom, string $contenu): TestResponse
    {
        return $this->get(route('assistant.fichier', [$this->message($nom, $contenu), 0, 'apercu' => 1]));
    }

    private function message(string $nom, string $contenu): Message
    {
        $chemin = 'pieces-jointes/'.md5($nom.$contenu);
        Storage::disk('local')->put($chemin, $contenu);

        return Conversation::query()->create(['titre' => 'Essai', 'user_id' => $this->proprietaire->id])->messages()->create([
            'role' => 'user', 'contenu' => 'Voici', 'pieces' => [['nom' => $nom, 'mime' => 'application/octet-stream', 'taille' => strlen($contenu), 'chemin' => $chemin]],
        ]);
    }

    /**
     * @param  array<string, string>  $parties
     */
    private function archive(array $parties): string
    {
        $chemin = (string) tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;
        $zip->open($chemin, ZipArchive::OVERWRITE);
        foreach ($parties as $nom => $contenu) {
            $zip->addFromString($nom, $contenu);
        }
        $zip->close();

        return tap((string) file_get_contents($chemin), fn () => unlink($chemin));
    }
}
