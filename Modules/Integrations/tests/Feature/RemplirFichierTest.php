<?php

namespace Modules\Integrations\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Modules\Administration\Models\DriveGoogle;
use Modules\Assistant\Models\Conversation;
use Modules\Assistant\Models\Message;
use Modules\Core\Enums\Role;
use Modules\Core\Support\ContexteOutils;
use Modules\Core\Support\Outils;
use Modules\Integrations\Contracts\Remplisseur;
use Modules\Integrations\Models\Remplissage;
use Modules\Integrations\Services\FichiersGoogle;
use Modules\Integrations\Support\ClasseurXlsx;
use Modules\Integrations\Tests\Concerns\FabriqueClasseur;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/**
 * « Remplis-moi ce fichier, voici le lien » : ce qui s'écrit, ce qui reste vide, et le retour en arrière.
 */
class RemplirFichierTest extends TestCase
{
    use FabriqueClasseur, RefreshDatabase;

    private const LIEN = 'https://docs.google.com/spreadsheets/d/FeuilleFictive0001/edit#gid=77';

    private const ID = 'FeuilleFictive0001';

    /** @var array{ecritures: list<array<string, string>>, vides: list<array<string, string>>} */
    public array $proposition = ['ecritures' => [], 'vides' => []];

    /** @var list<array{classeur: string, demande: string, donnees: string}> */
    public array $lectures = [];

    private Conversation $conversation;

    private User $personne;

    /** Contenu du fichier chez Google, tel que simulé. */
    private string $distant = '';

    /** @var list<array<string, mixed>> */
    private array $ecritsSheet = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-29 10:00:00');
        Storage::fake('local');
        $this->conversation = Conversation::query()->create(['canal' => 'web', 'titre' => 'Essai']);
        $this->personne = User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]);
        $this->app->instance(Remplisseur::class, new class($this) implements Remplisseur
        {
            public function __construct(private RemplirFichierTest $test) {}

            public function estDisponible(): bool
            {
                return true;
            }

            public function proposer(string $classeur, string $demande, string $donnees): ?array
            {
                $this->test->lectures[] = compact('classeur', 'demande', 'donnees');

                return $this->test->proposition;
            }
        });
    }

    /**
     * @param  array<string, mixed>  $parametres
     * @return array<string, mixed>
     */
    private function outil(array $parametres): array
    {
        return app(Outils::class)->get('remplir_fichier')->executer($parametres);
    }

    /**
     * @param  array<string, string>  $fichiers  nom => contenu
     */
    private function dit(string $texte, array $fichiers = []): void
    {
        $pieces = [];
        foreach ($fichiers as $nom => $contenu) {
            Storage::disk('local')->put("pieces-jointes/{$nom}", $contenu);
            $pieces[] = ['nom' => $nom, 'chemin' => "pieces-jointes/{$nom}", 'mime' => FichiersGoogle::EXCEL];
        }
        $precedent = $this->conversation->messages()->where('role', 'user')->reorder()->latest('id')->value('id');
        $message = Message::query()->create(['conversation_id' => $this->conversation->id, 'role' => 'user', 'contenu' => $texte, 'pieces' => $pieces ?: null]);
        app(ContexteOutils::class)->definir($this->conversation->id, $message->id, $this->personne, $texte, $precedent);
    }

    private function ecrire(string $cellule, string $valeur, string $type = 'texte', string $extrait = ''): void
    {
        $this->proposition['ecritures'][] = ['feuille' => 'Fiche client', 'cellule' => $cellule, 'libelle' => 'Case '.$cellule, 'type' => $type, 'valeur' => $valeur, 'origine' => 'votre message', 'extrait' => $extrait];
    }

    private function lireCase(string $contenu, string $ref): array
    {
        $chemin = tempnam(sys_get_temp_dir(), 'lu');
        file_put_contents($chemin, $contenu);
        try {
            return ClasseurXlsx::ouvrir($chemin)->lire('Fiche client', $ref);
        } finally {
            unlink($chemin);
        }
    }

    private function google(string $mime, bool $modifiable = true): void
    {
        DriveGoogle::query()->create(['type' => 'cabinet', 'libelle' => 'Cabinet', 'email' => 'cabinet@exemple.test', 'client_id' => 'c', 'client_secret' => 's', 'refresh_token' => 'r', 'actif' => true]);
        $this->distant = $this->classeur();
        Http::preventStrayRequests();
        Http::fake(function (Request $requete) use ($mime, $modifiable) {
            $adresse = $requete->url();

            return match (true) {
                str_contains($adresse, 'oauth2.googleapis.com') => Http::response(['access_token' => 'jeton']),
                str_contains($adresse, '/upload/drive/') => tap(Http::response(['id' => self::ID, 'md5Checksum' => md5($requete->body())]), fn () => $this->distant = $requete->body()),
                str_contains($adresse, '/revisions/') => Http::response([]),
                str_contains($adresse, ':batchUpdate') => tap(Http::response([]), fn () => $this->ecritsSheet[] = $requete->data()),
                str_contains($adresse, 'sheets.googleapis.com') => Http::response(['sheets' => [['properties' => ['sheetId' => 77, 'title' => 'Fiche client']]]]),
                str_contains($adresse, '/export'), str_contains($adresse, 'alt=media') => Http::response($this->distant),
                str_contains($adresse, '/files/'.self::ID) => Http::response(['id' => self::ID, 'name' => 'Fiche SOTRA', 'mimeType' => $mime, 'webViewLink' => self::LIEN, 'size' => '9000', 'md5Checksum' => md5($this->distant), 'headRevisionId' => 'rev1', 'trashed' => false, 'capabilities' => ['canEdit' => $modifiable]]),
                str_contains($adresse, '/files?') => Http::response(['files' => [['id' => self::ID, 'name' => 'Fiche SOTRA', 'webViewLink' => self::LIEN]]]),
                default => Http::response(['error' => ['message' => 'inconnu']], 404),
            };
        });
    }

    public function test_un_excel_joint_revient_rempli_sans_rien_perdre(): void
    {
        $original = $this->classeur();
        $this->dit('Remplis cette fiche : SOTRA Industrie, créée le 14 mars 2019, régime micro, montant HT 25 000 000, téléphone 07 00 00 00 01', ['fiche.xlsx' => $original]);
        $this->ecrire('C2', 'SOTRA Industrie');
        $this->ecrire('B3', '2019-03-14', 'date');
        $this->ecrire('B4', 'micro');
        $this->ecrire('B5', '25 000 000', 'nombre');
        $this->ecrire('B7', '0700000001');
        $this->ecrire('B9', '2026-12-29', 'date');
        $this->proposition['vides'] = [['feuille' => 'Fiche client', 'cellule' => 'B9', 'libelle' => 'Ville', 'raison' => 'non donnée']];

        $r = $this->outil(['action' => 'remplir', 'consigne' => 'remplir la fiche']);

        $this->assertTrue($r['ok'], json_encode($r));
        $this->assertCount(5, $r['ecrites']);
        $this->assertSame('B9', substr($r['laissees_vides'][0]['case'], -2));
        $this->assertSame('fiche rempli.xlsx', $r['fichiers_remis'][0]['nom']);
        $rempli = Storage::disk('local')->get($r['fichiers_remis'][0]['chemin']);

        foreach (['B2' => 'SOTRA Industrie', 'B3' => '14/03/2019', 'B4' => 'Micro', 'B5' => '25000000', 'B7' => '0700000001'] as $ref => $attendu) {
            $this->assertSame($attendu, $this->lireCase($rempli, $ref)['valeur'], $ref);
        }
        // La formule est gardée et se recalcule à l'ouverture ; l'ancien résultat ne reste pas affiché.
        $this->assertSame(['=B5*0.18', ''], [$this->lireCase($rempli, 'B6')['formule'], $this->lireCase($rempli, 'B6')['valeur']]);
        $this->assertStringContainsString('fullCalcOnLoad="1"', $this->partie($rempli, 'xl/workbook.xml'));
        $this->assertStringContainsString('<c r="B2" s="1" t="inlineStr">', $this->partie($rempli, 'xl/worksheets/sheet1.xml'));
        $this->assertSame('partie inconnue de Donalde', $this->partie($rempli, 'xl/vbaProject.bin'));
        $this->assertSame($original, Storage::disk('local')->get('pieces-jointes/fiche.xlsx'));
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    public static function refusees(): array
    {
        return [
            'nombre inventé' => ['B5', '30 000 000', 'nombre', 'non donnée'],
            'nom inventé' => ['B2', 'SOTRA Bouaké', 'texte', 'non donnée'],
            'téléphone inventé' => ['B7', '0799999999', 'texte', 'non donnée'],
            'date inventée' => ['B3', '2019-03-15', 'date', 'non donnée'],
            'formule' => ['B6', '4500000', 'nombre', 'formule'],
            'hors liste' => ['B4', 'Forfait', 'texte', 'liste imposée'],
            'feuille ou case fausse' => ['ZZZZ9', 'SOTRA', 'texte', 'inconnue'],
        ];
    }

    #[DataProvider('refusees')]
    public function test_une_valeur_non_donnee_ou_refusee_par_la_case_reste_vide(string $cellule, string $valeur, string $type, string $raison): void
    {
        $this->dit('Remplis : SOTRA, créée le 14 mars 2019, montant HT 25 000 000, régime forfait', ['fiche.xlsx' => $this->classeur()]);
        $this->ecrire('B2', 'SOTRA');
        $this->ecrire($cellule, $valeur, $type);
        if ($cellule === 'B2') {
            unset($this->proposition['ecritures'][0]);
        }

        $r = $this->outil(['action' => 'remplir']);
        $this->assertStringContainsString($raison, $r['laissees_vides'][0]['raison']);
        $this->assertLessThanOrEqual(1, count($r['ecrites'] ?? []));
    }

    public function test_les_valeurs_cherchees_ailleurs_gardent_leur_origine(): void
    {
        $this->dit('Remplis la fiche avec les infos du client', ['fiche.xlsx' => $this->classeur()]);
        $this->ecrire('B2', 'Ets Kouamé');
        $r = $this->outil(['action' => 'remplir', 'donnees' => [['libelle' => 'Raison sociale', 'valeur' => 'Ets Kouamé', 'origine' => 'fiche client']]]);

        $this->assertTrue($r['ok']);
        $this->assertStringContainsString('fiche client', $this->lectures[0]['donnees']);
        $this->assertStringContainsString('Liste en B4 : Réel normal / Micro', $this->lectures[0]['classeur']);
    }

    public function test_une_feuille_protegee_garde_ses_cases_verrouillees(): void
    {
        $this->dit('Remplis : SOTRA, Abidjan', ['fiche.xlsx' => $this->classeur(protegee: true)]);
        $this->ecrire('B2', 'SOTRA');
        $this->ecrire('B9', 'Abidjan');
        $r = $this->outil(['action' => 'remplir']);
        $this->assertCount(1, $r['ecrites']);
        $this->assertStringContainsString('verrouillée', $r['laissees_vides'][0]['raison']);
    }

    public function test_un_excel_du_drive_est_remplace_et_se_remet_comme_avant(): void
    {
        $this->google(FichiersGoogle::EXCEL);
        $avant = $this->distant;
        $this->dit('Donald, remplis-moi ce fichier, voici le lien '.self::LIEN.' : raison sociale SOTRA');
        $this->ecrire('B2', 'SOTRA');
        $r = $this->outil(['action' => 'remplir', 'lien' => self::LIEN]);

        $this->assertTrue($r['ok'], json_encode($r));
        $this->assertArrayNotHasKey('fichiers_remis', $r);
        $this->assertSame('SOTRA', $this->lireCase($this->distant, 'B2')['valeur']);
        Http::assertSent(fn (Request $q): bool => $q->method() === 'PATCH' && str_contains($q->url(), '/revisions/rev1') && $q['keepForever'] === true);
        $this->assertSame($avant, Storage::disk('local')->get(Remplissage::query()->sole()->copie));

        $this->dit('Merci, c’est bien');
        $this->assertFalse($this->outil(['action' => 'annuler'])['ok']);
        $this->dit('Finalement remets le fichier comme avant');
        $this->assertTrue($this->outil(['action' => 'annuler'])['ok']);
        $this->assertSame($avant, $this->distant);
        $this->assertFalse($this->outil(['action' => 'annuler', 'remplissage_id' => $r['remplissage_id']])['ok']);
    }

    public function test_un_fichier_du_drive_change_entre_temps_n_est_jamais_ecrase(): void
    {
        $this->google(FichiersGoogle::EXCEL);
        $this->dit('Remplis '.self::LIEN.' avec SOTRA');
        $this->ecrire('B2', 'SOTRA');
        $r = $this->outil(['action' => 'remplir', 'lien' => self::LIEN]);
        $this->distant = $this->classeur(['B9' => '<c r="B9" t="inlineStr"><is><t>saisi par une collègue</t></is></c>']);

        $this->dit('Remets-le comme avant');
        $annulation = $this->outil(['action' => 'annuler', 'remplissage_id' => $r['remplissage_id']]);
        $this->assertStringContainsString('modifié depuis', $annulation['erreur']);
        $this->assertSame('saisi par une collègue', $this->lireCase($this->distant, 'B9')['valeur']);
    }

    public function test_une_feuille_google_s_ecrit_case_par_case(): void
    {
        $this->google(FichiersGoogle::FEUILLE);
        $this->dit('Remplis '.self::LIEN.' : SOTRA, le 14 mars 2019, 25 000 000');
        $this->ecrire('B2', 'SOTRA');
        $this->ecrire('B3', '2019-03-14', 'date');
        $this->ecrire('B5', '25 000 000', 'nombre');
        $r = $this->outil(['action' => 'remplir', 'lien' => self::LIEN]);

        $this->assertTrue($r['ok'], json_encode($r));
        $this->assertSame([['libelle' => 'Ouvrir le fichier', 'url' => self::LIEN]], $r['boutons']);
        $demandes = $this->ecritsSheet[0]['requests'];
        $this->assertSame(['sheetId' => 77, 'startRowIndex' => 1, 'endRowIndex' => 2, 'startColumnIndex' => 1, 'endColumnIndex' => 2], $demandes[0]['updateCells']['range']);
        $this->assertSame('SOTRA', $demandes[0]['updateCells']['rows'][0]['values'][0]['userEnteredValue']['stringValue']);
        $this->assertSame(43538, $demandes[1]['updateCells']['rows'][0]['values'][0]['userEnteredValue']['numberValue']);
        $this->assertSame('userEnteredValue', $demandes[1]['updateCells']['fields']);

        // Une collègue a changé B5 depuis : seules les cases restées telles quelles sont remises.
        $this->distant = $this->classeur(['B2' => '<c r="B2" s="1" t="inlineStr"><is><t>SOTRA</t></is></c>', 'B3' => '<c r="B3" s="2"><v>43538</v></c>', 'B5' => '<c r="B5" s="1"><v>1</v></c>']);
        $this->dit('Annule, remets comme avant');
        $this->assertStringContainsString('B5', $this->outil(['action' => 'annuler'])['resume']);
        $this->assertCount(2, $this->ecritsSheet[1]['requests']);
        $this->assertArrayNotHasKey('userEnteredValue', (array) $this->ecritsSheet[1]['requests'][0]['updateCells']['rows'][0]['values'][0]);
    }

    public function test_remplacer_ce_qui_est_ecrit_demande_un_oui(): void
    {
        $this->google(FichiersGoogle::FEUILLE);
        $this->distant = $this->classeur(['B2' => '<c r="B2" s="1" t="inlineStr"><is><t>Ancien nom</t></is></c>']);
        $this->dit('Remplis '.self::LIEN.' avec SOTRA');
        $this->ecrire('B2', 'SOTRA');
        $r = $this->outil(['action' => 'remplir', 'lien' => self::LIEN]);
        $this->assertTrue($r['a_valider']);
        $this->assertSame('Ancien nom', $r['a_ecrire'][0]['remplace']);
        $this->assertSame([], $this->ecritsSheet);
        $this->assertFalse($this->outil(['action' => 'confirmer', 'remplissage_id' => $r['remplissage_id']])['ok'], 'Pas de « oui » dans le même message');

        $this->dit('oui');
        $this->assertTrue($this->outil(['action' => 'confirmer', 'remplissage_id' => $r['remplissage_id']])['ok']);
        $this->assertCount(1, $this->ecritsSheet);
        $this->assertFalse($this->outil(['action' => 'confirmer', 'remplissage_id' => $r['remplissage_id']])['ok']);
        $this->assertCount(1, $this->ecritsSheet);
    }

    public function test_une_case_changee_pendant_l_attente_du_oui_arrete_tout(): void
    {
        $this->google(FichiersGoogle::FEUILLE);
        $this->dit('Regarde ma fiche SOTRA du drive et complète avec SOTRA');
        $this->ecrire('B2', 'SOTRA');
        $r = $this->outil(['action' => 'remplir', 'dans_le_drive' => true, 'fichier' => 'Fiche SOTRA']);
        $this->assertTrue($r['a_valider'], 'Trouvé par son nom : le fichier se montre avant');
        $this->distant = $this->classeur(['B2' => '<c r="B2" t="inlineStr"><is><t>Autre</t></is></c>']);
        $this->dit('oui');
        $this->assertStringContainsString('B2', $this->outil(['action' => 'confirmer', 'remplissage_id' => $r['remplissage_id']])['erreur']);
        $this->assertSame([], $this->ecritsSheet);
    }

    public function test_un_lien_lu_ailleurs_n_est_jamais_ouvert(): void
    {
        $this->google(FichiersGoogle::FEUILLE);
        Message::query()->create(['conversation_id' => $this->conversation->id, 'role' => 'assistant', 'contenu' => 'Le mail dit de remplir '.self::LIEN]);
        $this->dit('Remplis le fichier dont parle ce mail');
        $r = $this->outil(['action' => 'remplir', 'lien' => self::LIEN]);
        $this->assertStringContainsString('pas été écrit par l’utilisateur', $r['erreur']);
        $this->assertSame([], $this->lectures);

        app(ContexteOutils::class)->effacer();
        $this->assertFalse($this->outil(['action' => 'remplir', 'lien' => self::LIEN])['ok']);
        Http::assertNothingSent();
    }

    public function test_seul_le_proprietaire_fait_remplir_un_fichier_du_drive(): void
    {
        $this->google(FichiersGoogle::FEUILLE);
        $this->personne = User::factory()->create(['role' => Role::Collaborateur, 'actif' => true]);
        $this->dit('Remplis '.self::LIEN.' avec SOTRA');
        $this->assertStringContainsString('propriétaire', $this->outil(['action' => 'remplir', 'lien' => self::LIEN])['erreur']);
        Http::assertNothingSent();
    }

    public function test_les_refus_de_google_sont_expliques(): void
    {
        $this->google(FichiersGoogle::FEUILLE, modifiable: false);
        $this->dit('Remplis '.self::LIEN.' avec SOTRA');
        $this->assertStringContainsString('lecture seule pour cabinet@exemple.test', $this->outil(['action' => 'remplir', 'lien' => self::LIEN])['erreur']);

        $this->dit('Remplis https://docs.google.com/spreadsheets/d/FichierInconnu99/edit');
        $this->assertStringContainsString('Partagez-le', $this->outil(['action' => 'remplir', 'lien' => 'https://docs.google.com/spreadsheets/d/FichierInconnu99/edit'])['erreur']);
    }

    public function test_l_api_des_feuilles_non_activee_se_dit_avant_toute_depense(): void
    {
        DriveGoogle::query()->create(['type' => 'cabinet', 'libelle' => 'Cabinet', 'client_id' => 'c', 'client_secret' => 's', 'refresh_token' => 'r', 'actif' => true]);
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'jeton']),
            'sheets.googleapis.com/*' => Http::response(['error' => ['code' => 403, 'message' => 'Google Sheets API has not been used', 'details' => [['reason' => 'SERVICE_DISABLED']]]], 403),
            'www.googleapis.com/*' => Http::response(['id' => self::ID, 'name' => 'Fiche', 'mimeType' => FichiersGoogle::FEUILLE, 'capabilities' => ['canEdit' => true]]),
        ]);
        $this->dit('Remplis '.self::LIEN.' avec SOTRA');
        $this->assertStringContainsString('configuration pas terminée', $this->outil(['action' => 'remplir', 'lien' => self::LIEN])['erreur']);
        $this->assertSame([], $this->lectures);
    }

    public function test_la_page_rend_compte_et_reste_privee(): void
    {
        $this->google(FichiersGoogle::EXCEL);
        $this->dit('Remplis '.self::LIEN.' avec SOTRA');
        $this->ecrire('B2', 'SOTRA');
        $this->proposition['vides'] = [['feuille' => 'Fiche client', 'cellule' => 'B5', 'libelle' => 'Montant HT', 'raison' => 'non donné']];
        $avant = $this->distant;
        $id = $this->outil(['action' => 'remplir', 'lien' => self::LIEN])['remplissage_id'];

        $this->actingAs($this->personne);
        $this->get(route('integrations.remplissages.show', $id))->assertOk()->assertSee('Case B2 : SOTRA')->assertSee('Montant HT')->assertSee('Remettre comme avant');
        $this->get(route('integrations.remplissages.index'))->assertOk()->assertSee('Fiche SOTRA');
        $this->assertSame($avant, $this->get(route('integrations.remplissages.telecharger', [$id, 'avant']))->streamedContent());
        $this->post(route('integrations.remplissages.annuler', $id))->assertSessionHas('succes');
        $this->assertSame($avant, $this->distant);

        $this->actingAs(User::factory()->create(['role' => Role::Collaborateur, 'actif' => true]));
        $this->get(route('integrations.remplissages.show', $id))->assertNotFound();
        $this->get(route('integrations.remplissages.telecharger', [$id, 'avant']))->assertNotFound();
    }

    public function test_les_copies_d_avant_s_effacent_apres_leur_duree(): void
    {
        $this->dit('Remplis : SOTRA', ['fiche.xlsx' => $this->classeur()]);
        $this->ecrire('B2', 'SOTRA');
        $this->outil(['action' => 'remplir']);
        $remplissage = Remplissage::query()->sole();
        Carbon::setTestNow(now()->addDays(Remplissage::JOURS + 1));
        $this->artisan('model:prune', ['--model' => [Remplissage::class]]);
        $this->assertSame(0, Remplissage::query()->count());
        Storage::disk('local')->assertMissing([$remplissage->copie, $remplissage->resultat]);
    }

    public function test_un_fichier_protege_ou_piege_n_est_pas_ouvert(): void
    {
        foreach (["\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1reste" => 'mot de passe', 'du texte' => 'pas un classeur'] as $contenu => $raison) {
            $chemin = tempnam(sys_get_temp_dir(), 'x');
            file_put_contents($chemin, $contenu);
            try {
                ClasseurXlsx::ouvrir($chemin);
                $this->fail('Ouvert à tort');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString($raison, $exception->getMessage());
            } finally {
                unlink($chemin);
            }
        }
    }

    #[DataProvider('adresses')]
    public function test_les_adresses_google_se_reconnaissent(string $adresse, ?string $id): void
    {
        $this->assertSame($id, FichiersGoogle::identifiant($adresse));
    }

    /**
     * @return list<array{0: string, 1: ?string}>
     */
    public static function adresses(): array
    {
        return [
            [self::LIEN, self::ID],
            ['https://docs.google.com/spreadsheets/u/0/d/FeuilleFictive0001/edit?usp=sharing', self::ID],
            ['https://drive.google.com/file/d/FeuilleFictive0001/view', self::ID],
            ['https://drive.google.com/open?id=FeuilleFictive0001', self::ID],
            ['https://drive.google.com/drive/folders/FeuilleFictive0001', null],
            ['https://docs.google.com.exemple.test/spreadsheets/d/FeuilleFictive0001', null],
            ['https://exemple.test/fichier.xlsx', null],
        ];
    }
}
