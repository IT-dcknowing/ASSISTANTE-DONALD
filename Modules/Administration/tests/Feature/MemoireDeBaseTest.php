<?php

namespace Modules\Administration\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Administration\Models\MemoireCategorie;
use Modules\Administration\Models\MemoireEntree;
use Modules\Administration\Outils\ConsulterMemoire;
use Modules\Administration\Services\MemoireDeBase;
use Modules\Core\Enums\Role;
use Modules\Core\Services\AnalyseProactive;
use Tests\TestCase;

class MemoireDeBaseTest extends TestCase
{
    use RefreshDatabase;

    private string $document;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->document = 'storage/framework/testing/cahier-'.getmypid().'.md';
    }

    protected function tearDown(): void
    {
        @unlink(base_path($this->document));
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $entree
     */
    private function document(string $texte, array $entree = []): void
    {
        file_put_contents(base_path($this->document), $texte);
        config(['administration.memoire_base' => ['fichier' => $this->document, 'categories' => [
            'regles' => ['nom' => 'Règles', 'description' => null, 'icone' => 'journal', 'entrees' => [
                $entree + ['cle' => 'relances', 'titre' => 'Relances', 'section' => 2, 'parties' => ['Relances']],
            ]],
        ]]]);
    }

    public function test_le_cahier_des_charges_entre_en_memoire_sans_perte_ni_partie_technique(): void
    {
        $bilan = app(MemoireDeBase::class)->charger();

        $this->assertSame([], $bilan['introuvables']);
        $this->assertGreaterThan(30, $bilan['creees']);
        $entrees = MemoireEntree::query()->get();
        $this->assertCount($bilan['creees'], $entrees);
        $this->assertLessThanOrEqual(ConsulterMemoire::EXTRAIT, $entrees->max(fn (MemoireEntree $e): int => mb_strlen($e->contenu)));
        $entrees->each(fn (MemoireEntree $e) => Storage::disk('local')->assertExists($e->fichier_txt));

        $texte = $entrees->pluck('contenu')->join("\n");
        $this->assertStringContainsString('Natation, basket, prière matinale', $texte);
        $this->assertStringContainsString('Première relance', $texte);
        foreach (['Claude Code', 'CLAUDE.md', 'Prompt', 'clé API', '```', '**', 'embedded content', 'Exécuter avec toi', 'Urgence en cours'] as $technique) {
            $this->assertStringNotContainsString($technique, $texte);
        }
    }

    public function test_recharger_ne_cree_pas_de_doublon_et_respecte_les_corrections(): void
    {
        $this->document("## 2. Suivi\n\n### Relances\n\n- **J+3** : rappel\n");
        $base = app(MemoireDeBase::class);
        $this->assertSame(1, $base->charger()['creees']);
        $this->assertSame(1, $base->charger()['inchangees']);
        $this->assertDatabaseCount('memoire_entrees', 1);

        $this->document("## 2. Suivi\n\n### Relances\n\n- **J+5** : rappel\n");
        $this->assertSame(1, $base->charger()['mises_a_jour']);
        $this->assertSame('- J+5 : rappel', MemoireEntree::query()->sole()->contenu);

        MemoireEntree::query()->sole()->update(['contenu' => 'Je relance moi-même.']);
        $this->document("## 2. Suivi\n\n### Relances\n\n- **J+8** : rappel\n");
        $this->assertSame(['Relances'], $base->charger()['corrigees']);
        $this->assertSame('Je relance moi-même.', MemoireEntree::query()->sole()->contenu);

        MemoireCategorie::query()->sole()->delete();
        $this->assertSame(['Relances'], $base->charger()['supprimees']);
        $this->assertDatabaseCount('memoire_entrees', 0);
    }

    public function test_un_titre_change_dans_le_document_ne_fait_rien_perdre(): void
    {
        $this->document("## 2. Suivi\n\n### Relances\n\nTexte.\n");
        app(MemoireDeBase::class)->charger();

        // Un passage retiré du plan part, et revient s'il y est remis.
        config(['administration.memoire_base.categories.regles.entrees' => []]);
        $this->assertSame(1, app(MemoireDeBase::class)->charger()['retirees']);
        $this->document("## 2. Suivi\n\n### Relances\n\nTexte.\n");
        $this->assertSame(1, app(MemoireDeBase::class)->charger()['creees']);

        $this->document("## 2. Suivi\n\n### Rappels\n\nTexte.\n");
        $this->artisan('donalde:memoire:charger')->expectsOutputToContain('partie 2, « Relances »')->assertSuccessful();
        $this->assertDatabaseCount('memoire_entrees', 1);

        config(['administration.memoire_base.fichier' => 'docs/absent.md']);
        $this->artisan('donalde:memoire:charger')->expectsOutputToContain('absent ou vide')->assertFailed();
    }

    public function test_tableaux_lignes_ecartees_et_longs_passages(): void
    {
        $long = implode("\n", array_map(fn (int $i): string => "- Règle {$i} ".str_repeat('mot ', 100), range(1, 20)));
        $this->document("## 2. Suivi\n\n### Relances\n\n| Quand | Action |\n| --- | --- |\n| J+3 | Appel |\n| J+9 | Lettre |\n\nÀ laisser ici.\n\n{$long}\n", ['sans' => ['À laisser']]);
        $passages = app(MemoireDeBase::class)->passages()['passages'];

        $this->assertStringStartsWith("- Quand : J+3 | Action : Appel\n- Quand : J+9 | Action : Lettre", $passages[0]['contenu']);
        $this->assertGreaterThan(2, count($passages));
        $this->assertSame(['relances', 'relances#2'], array_slice(array_column($passages, 'cle'), 0, 2));
        $tout = implode("\n", array_column($passages, 'contenu'));
        $this->assertStringContainsString('Règle 20', $tout);
        $this->assertStringNotContainsString('À laisser', $tout);
    }

    public function test_donalde_retrouve_une_regle_avec_plusieurs_mots_et_sait_d_ou_elle_vient(): void
    {
        app(MemoireDeBase::class)->charger();

        $resultat = app(ConsulterMemoire::class)->executer(['requete' => 'relances factures impayées']);
        $this->assertSame('Calendrier des relances pour factures impayées', $resultat['resultats'][0]['titre']);
        $this->assertStringContainsString('cahier des charges', $resultat['resultats'][0]['origine']);

        $rien = app(ConsulterMemoire::class)->executer(['requete' => 'zzz introuvable']);
        $this->assertSame([], $rien['resultats']);
        $this->assertContains('Comment nommer un fichier', $rien['titres_disponibles']);
    }

    public function test_la_memoire_de_base_ne_declenche_aucune_alerte(): void
    {
        User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]);
        app(MemoireDeBase::class)->charger();

        $this->assertSame(0, app(AnalyseProactive::class)->analyserMemoire());
        $this->assertDatabaseCount('notifications', 0);
    }
}
