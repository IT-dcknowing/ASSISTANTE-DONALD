<?php

namespace Modules\Administration\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Administration\Models\MemoireCategorie;
use Modules\Administration\Models\MemoireEntree;
use Modules\Administration\Outils\ConsulterMemoire;
use Modules\Core\Enums\Role;
use Modules\Core\Http\Middleware\ExigerConfirmationRecente;
use Modules\Core\Support\Totp;
use Tests\TestCase;

class MemoireTest extends TestCase
{
    use RefreshDatabase;

    private function connecterSuperAdmin(): static
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => Role::SuperAdmin])->save();
        $secret = $admin->preparerDoubleAuth();
        $admin->confirmerDoubleAuth(Totp::code($secret, Totp::pasCourant()));

        return $this->actingAs($admin)->withSession([ExigerConfirmationRecente::CLE => time()]);
    }

    public function test_un_non_super_admin_recoit_404_sur_memoire(): void
    {
        $proprietaire = User::factory()->create(['role' => Role::Proprietaire]);

        $this->actingAs($proprietaire)
            ->get(route('admin.memoire.index'))
            ->assertNotFound();
    }

    public function test_proprietaire_administrateur_accede_et_injecte_dans_memoire(): void
    {
        Storage::fake('local');
        $proprietaire = User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]);

        $this->actingAs($proprietaire)
            ->get(route('memoire.index'))
            ->assertOk();

        $this->actingAs($proprietaire)
            ->post(route('memoire.categories.store'), ['nom' => 'Mémoire Clients'])
            ->assertRedirect();

        $categorie = MemoireCategorie::query()->where('slug', 'memoire-clients')->firstOrFail();

        $this->actingAs($proprietaire)
            ->post(route('memoire.entrees.store', $categorie), [
                'source' => 'Client 1',
                'titre' => 'Préférences',
                'contenu' => 'Appeler avant 10h.',
            ])
            ->assertRedirect(route('memoire.show', $categorie));

        $this->assertDatabaseHas('memoire_entrees', ['source' => 'Client 1', 'titre' => 'Préférences']);
    }

    public function test_super_admin_cree_categorie_et_entree_avec_fichier_txt_et_identifiant_auto(): void
    {
        Storage::fake('local');

        $this->connecterSuperAdmin()
            ->post(route('admin.memoire.categories.store'), [
                'nom' => 'Mémoire WhatsApp',
                'description' => 'Extractions par compte',
                'icone' => 'message',
            ])
            ->assertRedirect();

        $categorie = MemoireCategorie::query()->where('slug', 'memoire-whatsapp')->firstOrFail();

        $this->connecterSuperAdmin()
            ->post(route('admin.memoire.entrees.store', $categorie), [
                'source' => 'Compte 1 — Cabinet DCK',
                'titre' => 'Échanges Client Alpha',
                'contenu' => 'Le client Alpha préfère les points le mardi matin.',
            ])
            ->assertRedirect(route('admin.memoire.show', $categorie));

        $entree = MemoireEntree::query()->firstOrFail();
        $this->assertStringStartsWith('MEM-', $entree->identifiant);
        $this->assertNotNull($entree->fichier_txt);
        Storage::disk('local')->assertExists($entree->fichier_txt);
        $this->assertStringContainsString('Compte 1 — Cabinet DCK', Storage::disk('local')->get($entree->fichier_txt));

        // Vérification de l'outil IA consulter_memoire (sans mélanger les sources)
        $outil = app(ConsulterMemoire::class);
        $resultat = $outil->executer(['requete' => 'Alpha', 'source' => 'Compte 1']);
        $this->assertTrue($resultat['ok']);
        $this->assertCount(1, $resultat['resultats']);
        $this->assertSame($entree->identifiant, $resultat['resultats'][0]['identifiant']);
        $this->assertSame('Compte 1 — Cabinet DCK', $resultat['resultats'][0]['source']);
    }

    public function test_suppression_entree_supprime_aussi_son_fichier_txt(): void
    {
        Storage::fake('local');

        $categorie = MemoireCategorie::query()->create([
            'nom' => 'Mémoire Église',
            'slug' => 'memoire-eglise',
        ]);

        $this->connecterSuperAdmin()
            ->post(route('admin.memoire.entrees.store', $categorie), [
                'source' => 'CEDARS Attoban',
                'titre' => 'Programme dimanche',
                'contenu' => 'Culte à 9h00.',
            ])
            ->assertRedirect();

        $entree = MemoireEntree::query()->firstOrFail();
        $chemin = $entree->fichier_txt;
        Storage::disk('local')->assertExists($chemin);

        $this->connecterSuperAdmin()
            ->delete(route('admin.memoire.entrees.destroy', [$categorie, $entree]))
            ->assertRedirect(route('admin.memoire.show', $categorie));

        $this->assertDatabaseMissing('memoire_entrees', ['id' => $entree->id]);
        Storage::disk('local')->assertMissing($chemin);
    }

    public function test_la_recherche_trouve_par_le_nom_puis_par_le_texte(): void
    {
        $proprietaire = User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]);
        $categorie = MemoireCategorie::query()->create(['nom' => 'Cabinet', 'slug' => 'cabinet']);
        foreach (['Accueil' => 'Rappeler les échéances fiscales.', 'Échéances' => 'Le 15 du mois.', 'Voitures' => 'Rien à voir.'] as $titre => $contenu) {
            $categorie->entrees()->create(['identifiant' => 'MEM-'.$titre, 'source' => 'Notes', 'titre' => $titre, 'contenu' => $contenu]);
        }

        $this->actingAs($proprietaire)->get(route('memoire.index', ['q' => 'chéances']))
            ->assertOk()->assertSeeInOrder(['Échéances', 'Accueil'])->assertDontSee('Voitures');
    }

    public function test_une_entree_s_ouvre_et_se_corrige_sur_place(): void
    {
        Storage::fake('local');
        $proprietaire = User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]);
        $categorie = MemoireCategorie::query()->create(['nom' => 'Cabinet', 'slug' => 'cabinet']);
        $autre = MemoireCategorie::query()->create(['nom' => 'Autre', 'slug' => 'autre']);
        $entree = $categorie->entrees()->create(['identifiant' => 'MEM-1', 'source' => 'Notes', 'titre' => 'Horaires', 'contenu' => 'Ouvert à 8 h.']);

        $this->actingAs($proprietaire)->get(route('memoire.entrees.show', [$categorie, $entree]))->assertOk()->assertSee('Ouvert à 8 h.');
        $this->get(route('memoire.entrees.show', [$autre, $entree]))->assertNotFound();
        $this->putJson(route('memoire.entrees.update', [$categorie, $entree]), ['source' => 'Notes', 'titre' => 'Horaires', 'contenu' => 'Ouvert à 9 h.'])->assertOk();
        $this->assertSame('Ouvert à 9 h.', $entree->refresh()->contenu);
    }
}
