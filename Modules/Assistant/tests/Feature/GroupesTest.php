<?php

namespace Modules\Assistant\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Assistant\Models\Conversation;
use Modules\Assistant\Models\GroupeDiscussions;
use Modules\Core\Enums\Role;
use Modules\Core\Support\ContexteOutils;
use Modules\Core\Support\Outils;
use Tests\TestCase;

class GroupesTest extends TestCase
{
    use RefreshDatabase;

    private User $proprietaire;

    protected function setUp(): void
    {
        parent::setUp();
        $this->proprietaire = User::factory()->create(['role' => Role::Proprietaire]);
        $this->actingAs($this->proprietaire);
    }

    public function test_une_discussion_se_range_change_de_groupe_et_en_sort(): void
    {
        $discussion = Conversation::query()->create(['titre' => 'Balance SOTRA', 'user_id' => $this->proprietaire->id]);
        $avant = $discussion->fresh()->updated_at;
        $this->travel(5)->minutes();

        $html = $this->postJson(route('assistant.groupes.creer'), ['nom' => 'Clients', 'conversation' => $discussion->id])->assertOk()->json('html');
        $this->assertStringContainsString('Clients', $html);
        $clients = GroupeDiscussions::query()->sole();
        $this->assertSame($clients->id, $discussion->fresh()->groupe_id);

        $famille = GroupeDiscussions::nomme($this->proprietaire->id, 'Famille');
        $this->patchJson(route('assistant.groupes.ranger', $discussion->id), ['groupe' => $famille->id])->assertOk();
        $this->assertSame($famille->id, $discussion->fresh()->groupe_id);

        $this->patchJson(route('assistant.groupes.ranger', $discussion->id), ['groupe' => ''])->assertOk();
        $this->assertNull($discussion->fresh()->groupe_id);
        // Ranger n'est pas écrire : l'ordre des récentes ne bouge pas.
        $this->assertTrue($avant->equalTo($discussion->fresh()->updated_at));
    }

    public function test_le_meme_nom_ne_cree_pas_deux_groupes(): void
    {
        $this->postJson(route('assistant.groupes.creer'), ['nom' => 'Clients'])->assertOk();
        $this->postJson(route('assistant.groupes.creer'), ['nom' => 'clients '])->assertOk();
        $this->postJson(route('assistant.groupes.creer'), ['nom' => 'École'])->assertOk();
        $this->postJson(route('assistant.groupes.creer'), ['nom' => 'ecole'])->assertOk();
        $this->assertSame(2, GroupeDiscussions::query()->count());

        $autre = GroupeDiscussions::nomme($this->proprietaire->id, 'Famille');
        $this->patchJson(route('assistant.groupes.renommer', $autre->id), ['nom' => 'Clients'])->assertJsonValidationErrors('nom');
        $this->patchJson(route('assistant.groupes.renommer', $autre->id), ['nom' => 'Maison'])->assertOk();
        $this->assertSame('Maison', $autre->fresh()->nom);
    }

    public function test_supprimer_un_groupe_garde_ses_discussions(): void
    {
        $groupe = GroupeDiscussions::nomme($this->proprietaire->id, 'Clients');
        $discussion = Conversation::query()->create(['titre' => 'Balance SOTRA', 'groupe_id' => $groupe->id]);

        $this->deleteJson(route('assistant.groupes.supprimer', $groupe->id))->assertOk();

        $this->assertModelMissing($groupe);
        $this->assertNull($discussion->fresh()->groupe_id);
        $this->get(route('assistant.index'))->assertOk()->assertSee('Balance SOTRA');
    }

    public function test_les_groupes_sont_propres_a_chaque_compte(): void
    {
        $collaborateur = User::factory()->create(['role' => Role::Collaborateur]);
        $groupe = GroupeDiscussions::nomme($this->proprietaire->id, 'Dossiers sensibles');
        $sienne = Conversation::query()->create(['titre' => 'Ma discussion', 'user_id' => $collaborateur->id, 'groupe_id' => $groupe->id]);
        $autreProprietaire = User::factory()->create(['role' => Role::Proprietaire]);

        $this->actingAs($autreProprietaire)->patchJson(route('assistant.groupes.renommer', $groupe->id), ['nom' => 'X'])->assertNotFound();
        $this->patchJson(route('assistant.groupes.ranger', $sienne->id), ['groupe' => $groupe->id])->assertNotFound();

        $this->actingAs($collaborateur)->postJson(route('assistant.groupes.creer'), ['nom' => 'X'])->assertForbidden();
        $this->get(route('assistant.index'))->assertOk()->assertSee('Ma discussion')->assertDontSee('Dossiers sensibles');
        $this->assertStringContainsString('Ma discussion', $this->getJson(route('assistant.liste'))->assertOk()->json('html'));
    }

    public function test_donalde_range_une_discussion_sur_demande(): void
    {
        $discussion = Conversation::query()->create(['titre' => 'Balance SOTRA', 'user_id' => $this->proprietaire->id]);
        $this->app->make(ContexteOutils::class)->definir($discussion->id, 1, $this->proprietaire, 'range cette discussion dans Clients');
        $outil = $this->app->make(Outils::class)->get('gerer_discussions');

        $this->assertTrue($outil->executer(['action' => 'ranger', 'groupe' => 'Clients'])['ok']);
        $this->assertSame('Clients', $discussion->fresh()->groupe->nom);
        $this->assertSame('Clients', $outil->executer(['action' => 'lister'])['discussions'][0]['groupe']);

        $this->assertTrue($outil->executer(['action' => 'ranger'])['ok']);
        $this->assertNull($discussion->fresh()->groupe_id);
    }
}
