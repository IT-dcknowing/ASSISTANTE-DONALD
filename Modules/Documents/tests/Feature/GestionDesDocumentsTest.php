<?php

namespace Modules\Documents\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Modules\Administration\Models\DriveGoogle;
use Modules\Assistant\Models\Conversation;
use Modules\Core\Enums\Role;
use Modules\Core\Support\ContexteOutils;
use Modules\Courriels\Enums\CategorieCourriel;
use Modules\Courriels\Enums\TypeProposition;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Models\PropositionCourriel;
use Modules\Documents\Enums\Espace;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\DossierDocuments;
use Modules\Documents\Outils\ChercherDocuments;
use Modules\Documents\Outils\RangerDocument;
use Modules\Documents\Services\LectureDrive;
use Modules\Documents\Services\Rangement;
use Modules\Integrations\Models\Remplissage;
use Modules\Taches\Models\Tache;
use Modules\Tiers\Enums\TypeTiers;
use Modules\Tiers\Models\Tiers;
use Modules\Travaux\Models\FichierTravail;
use Modules\Travaux\Models\Travail;
use Tests\TestCase;

class GestionDesDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private User $proprietaire;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->actingAs($this->proprietaire = User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]));
    }

    private function courriel(string $piece, array $valeurs = []): Courriel
    {
        $chemin = 'courriels/'.uniqid().'.pdf';
        Storage::disk('local')->put($chemin, '%PDF-1.4 '.$piece);

        return Courriel::factory()->create([
            'expediteur_nom' => 'Awa Exemple', 'expediteur_email' => 'awa@societe-alpha.test', 'sujet' => 'Pièce demandée', 'categorie' => CategorieCourriel::Client,
            'pieces_jointes' => [['nom' => $piece, 'type' => 'application/pdf', 'taille' => 20, 'chemin' => $chemin]], ...$valeurs,
        ]);
    }

    private function client(string $nom, array $valeurs = []): Tiers
    {
        return Tiers::factory()->create(['type' => TypeTiers::Client, 'raison_sociale' => $nom, 'sigle' => null, 'email' => null, 'site_web' => null, ...$valeurs]);
    }

    private function place(string $nom): string
    {
        return Document::query()->with('dossier')->where('nom', $nom)->sole()->emplacement();
    }

    public function test_une_piece_recue_se_range_seule_chez_le_bon_client(): void
    {
        $this->client('SARL Béta Transports', ['email' => 'compta@beta.test']);
        $this->client('Gamma', ['email' => 'contact@gamma.test']);

        // L'expéditeur, son entreprise, puis le nom écrit sur le fichier.
        $this->courriel('un.pdf', ['expediteur_email' => 'compta@beta.test']);
        $this->courriel('deux.pdf', ['expediteur_email' => 'directeur@gamma.test']);
        $this->courriel('Bilan béta transports 2026.pdf', ['expediteur_email' => 'quelqu-un@gmail.com', 'categorie' => null]);
        // Client pas encore dans l'application.
        $this->courriel('quatre.pdf', ['expediteur_email' => 'info@societe-alpha.test']);

        $this->assertSame('Clients › SARL Béta Transports', $this->place('un.pdf'));
        $this->assertSame('Clients › Gamma', $this->place('deux.pdf'));
        $this->assertSame('Clients › SARL Béta Transports', $this->place('Bilan béta transports 2026.pdf'));
        $this->assertSame('Clients › Societe alpha', $this->place('quatre.pdf'));
    }

    public function test_ce_qui_n_est_pas_un_client_a_sa_place(): void
    {
        $this->courriel('avis.pdf', ['expediteur_email' => 'ne-pas-repondre@cnps.ci', 'sujet' => 'Appel de cotisations', 'categorie' => CategorieCourriel::Administration]);
        $this->courriel('releve.pdf', ['categorie' => CategorieCourriel::Finances]);
        $this->courriel('photo-famille.pdf', ['categorie' => CategorieCourriel::Personnel]);
        $this->courriel('promo.pdf', ['categorie' => CategorieCourriel::Indesirable]);
        $this->courriel('piege.pdf', ['suspect' => true]);
        // Un message automatique ne crée jamais un faux client.
        $this->courriel('recu.pdf', ['expediteur_email' => 'no-reply@service-en-ligne.test', 'automatique' => true]);

        $this->assertSame('Administrations › CNPS', $this->place('avis.pdf'));
        $this->assertSame('Banque et factures', $this->place('releve.pdf'));
        $this->assertSame('Personnel', $this->place('photo-famille.pdf'));
        $this->assertSame('À classer', $this->place('promo.pdf'));
        $this->assertSame('À classer', $this->place('piege.pdf'));
        $this->assertSame('À classer', $this->place('recu.pdf'));
        $this->assertSame(0, DossierDocuments::query()->where('espace', Espace::Clients)->count());
    }

    public function test_deux_clients_cites_ensemble_vont_dans_a_classer(): void
    {
        $this->client('Béta');
        $this->client('Gamma');
        $this->courriel('Convention Béta et Gamma.pdf', ['categorie' => null]);

        $this->assertSame('À classer', $this->place('Convention Béta et Gamma.pdf'));
    }

    public function test_les_fichiers_donnes_et_crees_se_rangent_aussi(): void
    {
        $this->client('Gamma');
        $discussion = Conversation::query()->create(['user_id' => $this->proprietaire->id, 'titre' => 'Dossiers du jour']);
        Storage::disk('local')->put('p/1', 'x');
        $discussion->messages()->create(['role' => 'user', 'contenu' => 'Fais le bilan de Gamma', 'pieces' => [['nom' => 'balance.xlsx', 'mime' => null, 'taille' => 1, 'chemin' => 'p/1']]]);
        $discussion->messages()->create(['role' => 'assistant', 'contenu' => 'Voici.', 'pieces' => [['nom' => 'bilan.html', 'mime' => 'text/html', 'taille' => 1, 'chemin' => 'p/1']]]);
        $travail = Travail::factory()->create(['titre' => 'Rapport interne', 'consigne' => 'Rapport interne']);
        FichierTravail::query()->create(['travail_id' => $travail->id, 'sens' => FichierTravail::SORTIE, 'nom' => 'rapport.pdf', 'mime' => 'application/pdf', 'taille' => 1, 'chemin' => 'p/1']);

        $this->assertSame('Clients › Gamma', $this->place('balance.xlsx'));
        $this->assertSame('Clients › Gamma', $this->place('bilan.html'));
        $this->assertSame('À classer', $this->place('rapport.pdf'));
        $this->assertSame(['donne' => 1, 'cree' => 2], ['donne' => Document::query()->where('origine', 'donne')->count(), 'cree' => Document::query()->where('origine', 'cree')->count()]);
    }

    public function test_un_courriel_reclasse_emmene_ses_documents(): void
    {
        $this->courriel('un.pdf', ['categorie' => null]);
        $this->assertSame('À classer', $this->place('un.pdf'));

        Courriel::query()->select(['id', 'categorie'])->sole()->update(['categorie' => CategorieCourriel::Finances]);
        $this->assertSame('Banque et factures', $this->place('un.pdf'));
    }

    public function test_un_excel_rempli_sur_ordre_se_range_et_reste_apres_sa_duree_de_garde(): void
    {
        $this->client('Gamma');
        Storage::disk('local')->put('remplissages/a.xlsx', 'avant');
        Storage::disk('local')->put('remplissages/b.xlsx', 'rempli');
        $remplissage = Remplissage::query()->create(['user_id' => $this->proprietaire->id, 'source' => 'joint', 'nom' => 'Balance Gamma.xlsx', 'mime' => null, 'copie' => 'remplissages/a.xlsx', 'modifs' => [], 'vides' => []]);
        $this->assertSame(0, Document::query()->count());
        $remplissage->update(['resultat' => 'remplissages/b.xlsx', 'statut' => 'fait', 'fait_le' => now()]);

        $this->assertSame('Clients › Gamma', $this->place('Balance Gamma (rempli).xlsx'));
        $this->getJson(route('integrations.remplissages.telecharger', [$remplissage, 'apres', 'vue' => 1]))->assertOk()->assertJson(['vue' => 'page']);

        $this->travel(Remplissage::JOURS + 1)->days();
        $this->artisan('model:prune', ['--model' => [Remplissage::class]]);
        app(Rangement::class)->nettoyer();
        $document = Document::query()->sole();
        $this->assertSame(Document::GARDE, $document->source);
        $this->assertSame('rempli', Storage::disk('local')->get($document->chemin));
        Storage::disk('local')->assertMissing('remplissages/a.xlsx');
    }

    public function test_l_existant_se_range_sans_doublon_ni_copie(): void
    {
        $courriel = $this->courriel('un.pdf');
        Document::query()->delete();
        $avant = Storage::disk('local')->allFiles();

        $this->artisan('donalde:documents:ranger')->assertSuccessful();
        $this->artisan('donalde:documents:ranger')->assertSuccessful();

        $this->assertSame(1, Document::query()->count());
        $this->assertSame($avant, Storage::disk('local')->allFiles());

        $courriel->delete();
        $this->artisan('donalde:documents:ranger')->assertSuccessful();
        $this->assertSame(0, Document::query()->count());
    }

    public function test_un_document_deplace_a_la_main_ne_bouge_plus_et_montre_l_exemple(): void
    {
        foreach (['un.pdf', 'deux.pdf'] as $nom) {
            $this->courriel($nom, ['expediteur_email' => 'x@gmail.com', 'categorie' => null]);
        }
        $document = Document::query()->where('nom', 'un.pdf')->sole();

        $this->postJson(route('memoire.documents.deplacer'), ['documents' => [$document->id], 'cible' => 'clients', 'nouveau' => 'Delta'])
            ->assertOk()->assertJson(['ok' => true, 'message' => 'Document rangé dans Clients › Delta.']);

        app(Rangement::class)->toutRanger();
        $this->assertSame('Clients › Delta', $this->place('un.pdf'));
        $this->assertSame('Clients › Delta', $this->place('deux.pdf'));

        $this->courriel('trois.pdf', ['expediteur_email' => 'x@gmail.com', 'categorie' => null]);
        $this->assertSame('Clients › Delta', $this->place('trois.pdf'));

        // La fiche ajoutée ensuite reprend le dossier déjà ouvert.
        $this->client('Delta');
        $this->assertSame(1, DossierDocuments::query()->where('nom', 'Delta')->count());
    }

    public function test_une_fiche_client_ajoutee_apres_coup_reprend_ses_documents(): void
    {
        $this->courriel('un.pdf', ['expediteur_email' => 'chef@gmail.com', 'categorie' => null]);
        $this->assertSame('À classer', $this->place('un.pdf'));

        $client = $this->client('Epsilon', ['email' => 'chef@gmail.com']);
        $this->assertSame('Clients › Epsilon', $this->place('un.pdf'));

        $client->update(['raison_sociale' => 'Epsilon CI']);
        $this->assertSame('Clients › Epsilon CI', $this->place('un.pdf'));
    }

    public function test_la_page_montre_les_dossiers_et_retrouve_un_document(): void
    {
        $this->client('Gamma');
        $this->courriel('Gamma DSF 2025.pdf', ['recu_le' => '2026-11-03 09:00']);
        $this->courriel('Autre chose.pdf', ['expediteur_email' => 'b@societe-alpha.test']);
        $dossier = DossierDocuments::query()->where('nom', 'Gamma')->sole();

        $this->get(route('memoire.documents.index'))->assertOk()->assertSee('Gamma DSF 2025.pdf')->assertSee('Autre chose.pdf')->assertSee('Novembre 2026');
        $this->get(route('memoire.documents.index', ['espace' => 'clients']))->assertOk()->assertSee('?dossier='.$dossier->id, false);
        // Par client, puis par nom, sans tenir compte des accents ni des majuscules.
        $this->get(route('memoire.documents.index', ['q' => 'GAMMA dsf']))->assertOk()->assertSee('Gamma DSF 2025.pdf')->assertDontSee('Autre chose.pdf');
        $this->get(route('memoire.documents.index', ['dossier' => $dossier->id]))->assertOk()->assertSee('Renommer')->assertDontSee('Autre chose.pdf');
        $this->get(route('memoire.documents.index', ['origine' => 'cree']))->assertOk()->assertDontSee('Autre chose.pdf');
        $this->get(route('memoire.index'))->assertOk()->assertSee(route('memoire.documents.index'), false);
    }

    public function test_un_document_s_ouvre_a_droite_ou_se_telecharge(): void
    {
        $this->courriel('un.pdf');
        $document = Document::query()->sole();

        $this->getJson(route('memoire.documents.fichier', [$document, 'vue' => 1]))->assertOk()->assertJson(['nom' => 'un.pdf', 'vue' => 'pdf']);
        $this->get(route('memoire.documents.fichier', $document))->assertOk()->assertDownload('un.pdf');
    }

    public function test_une_page_d_un_message_suspect_s_ouvre_sans_programmes_ni_liens(): void
    {
        $courriel = $this->courriel('lot.html', ['suspect' => true]);
        Storage::disk('local')->put($courriel->pieces_jointes[0]['chemin'], '<html><head></head><body><script>1</script><a href="https://exemple.test">Lot</a></body></html>');

        foreach ([route('courriels.piece', [$courriel, 0]), route('memoire.documents.fichier', Document::query()->sole())] as $url) {
            $this->getJson($url.'?vue=1')->assertOk()->assertJson(['vue' => 'page', 'programmes' => false, 'suspect' => true]);
            $politique = (string) $this->get($url.'?apercu=1')->assertOk()->headers->get('Content-Security-Policy');
            $this->assertStringStartsWith('sandbox;', $politique);
            $this->assertStringNotContainsString('allow-scripts', $politique);
        }
    }

    public function test_la_fiche_d_une_tache_montre_les_documents_de_son_courriel(): void
    {
        $courriel = $this->courriel('Contrat.pdf', ['sujet' => 'Contrat à relire']);
        $tache = Tache::factory()->create();
        PropositionCourriel::factory()->create(['courriel_id' => $courriel->id, 'type' => TypeProposition::Tache, 'resultat_id' => $tache->id]);

        $this->get(route('taches.show', $tache))->assertOk()->assertSee('Contrat à relire')->assertSee(route('memoire.documents.fichier', Document::query()->sole()), false);
        $this->get(route('taches.show', Tache::factory()->create()))->assertOk()->assertDontSee('Contrat à relire');
    }

    public function test_les_documents_sont_reserves_au_proprietaire(): void
    {
        $this->courriel('un.pdf');
        $document = Document::query()->sole();
        $this->actingAs(User::factory()->create(['role' => Role::Collaborateur, 'actif' => true]));

        $this->assertGreaterThanOrEqual(403, $this->get(route('memoire.documents.index'))->status());
        $this->assertGreaterThanOrEqual(403, $this->get(route('memoire.documents.fichier', $document))->status());
        $this->assertGreaterThanOrEqual(403, $this->postJson(route('memoire.documents.deplacer'), ['documents' => [$document->id], 'cible' => 'personnel'])->status());
        $this->assertSame('Clients › Societe alpha', $this->place('un.pdf'));
    }

    public function test_renommer_un_dossier_comme_un_autre_les_reunit(): void
    {
        $this->courriel('un.pdf');
        $this->courriel('deux.pdf', ['expediteur_email' => 'y@alpha-groupe.test']);
        $dossier = Document::query()->where('nom', 'deux.pdf')->sole()->dossier;

        $this->patch(route('memoire.documents.dossiers.renommer', $dossier), ['nom' => 'Société Alpha'])->assertRedirect();

        $this->assertSame($this->place('un.pdf'), $this->place('deux.pdf'));
        $this->assertModelMissing($dossier);
    }

    public function test_supprimer_une_discussion_garde_ce_qui_est_range(): void
    {
        $this->client('Gamma');
        $discussion = Conversation::query()->create(['user_id' => $this->proprietaire->id, 'titre' => 'Divers']);
        foreach (['Contrat Gamma.pdf', 'brouillon.pdf'] as $i => $nom) {
            Storage::disk('local')->put("donalde/{$i}.pdf", $nom);
            $discussion->messages()->create(['role' => 'user', 'contenu' => 'Garde-le', 'pieces' => [['nom' => $nom, 'mime' => 'application/pdf', 'taille' => 1, 'chemin' => "donalde/{$i}.pdf"]]]);
        }

        $this->delete(route('assistant.conversations.supprimer', $discussion))->assertRedirect();

        $garde = Document::query()->sole();
        $this->assertSame(['Contrat Gamma.pdf', Document::GARDE], [$garde->nom, $garde->source]);
        $this->assertSame('Contrat Gamma.pdf', Storage::disk('local')->get($garde->chemin));

        $this->delete(route('memoire.documents.supprimer', $garde))->assertRedirect();
        Storage::disk('local')->assertMissing($garde->chemin);
        $this->assertModelMissing($garde);
    }

    public function test_un_document_recu_par_mail_ne_se_supprime_pas_ici(): void
    {
        $this->courriel('un.pdf');
        $this->delete(route('memoire.documents.supprimer', Document::query()->sole()))->assertStatus(409);
        $this->assertSame(1, Document::query()->count());
    }

    public function test_donalde_retrouve_et_range_sur_ordre(): void
    {
        $this->courriel('Contrat de bail.pdf', ['expediteur_email' => 'x@gmail.com', 'categorie' => null]);
        $contexte = app(ContexteOutils::class);

        $trouves = app(ChercherDocuments::class)->executer(['recherche' => 'bail']);
        $this->assertSame('À classer', $trouves['documents'][0]['rangement']);
        $id = $trouves['documents'][0]['document_id'];

        // Sans demande d'une personne, rien ne bouge.
        $this->assertFalse(app(RangerDocument::class)->executer(['document_ids' => [$id], 'espace' => 'personnel'])['ok']);

        $contexte->definir(1, 1, $this->proprietaire, 'Range le bail chez L2ISA');
        $this->assertFalse(app(RangerDocument::class)->executer(['document_ids' => [$id, 999], 'espace' => 'personnel'])['ok']);
        $range = app(RangerDocument::class)->executer(['document_ids' => [$id], 'espace' => 'clients', 'dossier' => 'L2ISA']);

        $this->assertTrue($range['ok']);
        $this->assertSame('Clients › L2ISA', $this->place('Contrat de bail.pdf'));
        $this->assertDatabaseHas('journal_audit', ['action' => 'document.range']);
    }

    public function test_un_document_google_drive_s_ouvre_sans_rester_ici(): void
    {
        $drive = DriveGoogle::query()->create(['type' => 'cabinet', 'libelle' => 'Drive du cabinet', 'email' => 'drive@exemple.test', 'client_id' => 'c', 'client_secret' => 's', 'refresh_token' => 'r', 'actif' => true]);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'jeton']),
            '*/files/doc-1/export*' => Http::response('%PDF-1.4 contrat'),
            '*/files/doc-1*' => Http::response(['id' => 'doc-1', 'name' => 'Contrat', 'mimeType' => 'application/vnd.google-apps.document']),
            '*/files?*' => Http::response(['files' => [['id' => 'doc-1', 'name' => 'Contrat', 'mimeType' => 'application/vnd.google-apps.document', 'modifiedTime' => '2026-12-18T10:00:00Z', 'webViewLink' => 'https://drive.google.com/file/d/doc-1']]]),
        ]);

        $this->get(route('memoire.documents.drive'))->assertOk()->assertSee('Contrat')->assertSee(route('memoire.documents.drive.fichier', [$drive, 'doc-1']), false);
        $this->getJson(route('memoire.documents.drive.fichier', [$drive, 'doc-1', 'vue' => 1]))->assertOk()->assertJson(['nom' => 'Contrat.pdf', 'vue' => 'pdf']);
        $this->assertCount(1, Storage::disk('local')->files('drive-lecture'));

        $this->travel(3)->hours();
        touch(Storage::disk('local')->path(Storage::disk('local')->files('drive-lecture')[0]), now()->subHours(3)->getTimestamp());
        app(LectureDrive::class)->oublierLesAnciens();
        $this->assertSame([], Storage::disk('local')->files('drive-lecture'));
    }
}
