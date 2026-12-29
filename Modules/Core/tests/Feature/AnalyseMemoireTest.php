<?php

namespace Modules\Core\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Administration\Models\MemoireCategorie;
use Modules\Administration\Models\MemoireEntree;
use Modules\Core\Services\AnalyseProactive;
use Modules\Taches\Enums\Priorite;
use Modules\Taches\Models\Tache;
use RuntimeException;
use Tests\TestCase;

class AnalyseMemoireTest extends TestCase
{
    use RefreshDatabase;

    public function test_une_urgence_en_memoire_previent_le_proprietaire_une_seule_fois(): void
    {
        $proprietaire = User::factory()->create();
        $categorie = MemoireCategorie::query()->firstOrCreate(['nom' => 'Notes', 'slug' => 'notes']);
        MemoireEntree::query()->create(['categorie_id' => $categorie->id, 'titre' => 'Loyer du local', 'contenu' => 'Échéance urgente le 5', 'source' => 'note', 'identifiant' => 'loyer', 'actif' => true]);

        $this->artisan('donald:notifications:verifier')->assertSuccessful();
        $this->artisan('donald:notifications:verifier')->assertSuccessful();

        $notification = $proprietaire->notifications()->sole();
        $this->assertSame('Analyse proactive · Mémoire Donalde', $notification->data['titre']);
        $this->assertStringContainsString('Loyer du local', $notification->data['resume']);
        $this->assertSame(route('memoire.index'), $notification->data['lien']);
    }

    public function test_une_panne_de_l_analyse_n_empeche_pas_les_rappels_groupes(): void
    {
        $proprietaire = User::factory()->create();
        Tache::factory()->create(['titre' => 'Relancer le fournisseur', 'echeance_at' => now()->subDays(2), 'priorite' => Priorite::Normale]);
        $this->mock(AnalyseProactive::class)->shouldReceive('analyserMemoire')->andThrow(new RuntimeException('panne'));

        $this->artisan('donald:notifications:verifier', ['--rappels' => true])->assertSuccessful();

        $this->assertSame('Relancer le fournisseur', $proprietaire->notifications()->sole()->data['titre']);
    }
}
