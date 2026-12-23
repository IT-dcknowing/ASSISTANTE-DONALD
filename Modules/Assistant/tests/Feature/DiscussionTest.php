<?php

namespace Modules\Assistant\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Assistant\Contracts\MoteurDonalde;
use Modules\Assistant\Models\Conversation;
use Modules\Assistant\Services\ExecuteurOutils;
use Modules\Assistant\Support\Phrases;
use Modules\Assistant\Support\Reponse;
use Modules\Core\Enums\Role;
use Modules\Core\Models\AuditLog;
use Tests\TestCase;

class DiscussionTest extends TestCase
{
    use RefreshDatabase;

    public function test_sans_cle_api_donalde_explique_quoi_configurer(): void
    {
        config(['assistant.claude.cle_api' => null]);
        $this->actingAs(User::factory()->create());

        $this->postJson(route('assistant.envoyer'), ['message' => 'Bonjour'])
            ->assertOk()
            ->assertJsonPath('reponse', Phrases::MOTEUR_NON_BRANCHE);
    }

    public function test_la_conversation_garde_l_historique_et_les_actions(): void
    {
        $this->actingAs(User::factory()->create());
        $this->app->instance(MoteurDonalde::class, new class(app(ExecuteurOutils::class)) implements MoteurDonalde
        {
            public function __construct(private ExecuteurOutils $outils) {}

            public function estConfigure(): bool
            {
                return true;
            }

            public function repondre(Conversation $conversation, string $message, ?string $consigne = null): Reponse
            {
                $resultat = $this->outils->executer('creer_tache', ['titre' => $message, 'pole' => 'famille', 'priorite' => 2]);

                return new Reponse('C’est noté.', [ExecuteurOutils::trace('creer_tache', $resultat)]);
            }
        });

        $premiere = $this->postJson(route('assistant.envoyer'), ['message' => 'Acheter les fournitures'])->assertOk()->json();
        $this->postJson(route('assistant.envoyer'), ['message' => 'Réunion parents', 'conversation' => $premiere['conversation']])->assertOk();

        $this->assertSame('creer_tache', $premiere['actions'][0]['outil']);
        $this->assertSame(4, Conversation::query()->sole()->messages()->count());
        $this->assertDatabaseCount('taches', 2);
    }

    public function test_chaque_outil_a_un_schema_valide(): void
    {
        foreach (app(ExecuteurOutils::class)->definitions() as $definition) {
            $this->assertMatchesRegularExpression('/^[a-z_]{3,64}$/', $definition['name']);
            $this->assertSame('object', $definition['inputSchema']['type']);
        }
    }

    public function test_le_proprietaire_supprime_une_discussion_et_ses_messages(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::Proprietaire]));
        $gardee = Conversation::query()->create(['titre' => 'À garder']);
        $supprimee = Conversation::query()->create(['titre' => 'À supprimer']);
        $supprimee->ajouter('user', 'Bonjour');
        $supprimee->ajouter('assistant', 'Bonjour !');

        $this->get(route('assistant.index', ['conversation' => $gardee->id]))->assertOk()
            ->assertSee(route('assistant.conversations.supprimer.post', $supprimee), false)
            ->assertDontSee('data-confirmer', false);

        $this->delete(route('assistant.conversations.supprimer', $supprimee), ['ouverte' => $gardee->id])
            ->assertRedirect(route('assistant.index', ['conversation' => $gardee->id]))
            ->assertSessionHas('succes');

        $this->assertModelMissing($supprimee);
        $this->assertModelExists($gardee);
        $this->assertDatabaseMissing('messages_donalde', ['conversation_id' => $supprimee->id]);
        $this->assertTrue(AuditLog::query()->where('action', 'conversation.supprimee')->where('cible_id', $supprimee->id)->exists());

        // Supprimer la discussion ouverte ramène à une nouvelle discussion.
        $this->delete(route('assistant.conversations.supprimer', $gardee), ['ouverte' => $gardee->id])
            ->assertRedirect(route('assistant.index'));
    }

    public function test_le_proprietaire_renomme_une_discussion(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::Proprietaire]));
        $conversation = Conversation::query()->create(['titre' => 'Ancien titre']);

        $this->patch(route('assistant.conversations.renommer', $conversation), ['titre' => 'Banque NSIA'])
            ->assertRedirect(route('assistant.index'));

        $this->assertSame('Banque NSIA', $conversation->fresh()->titre);
        $this->patch(route('assistant.conversations.renommer', $conversation), ['titre' => ''])->assertSessionHasErrors('titre');
    }

    public function test_un_collaborateur_ne_peut_ni_supprimer_ni_renommer_une_discussion(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::Collaborateur]));
        $conversation = Conversation::query()->create(['titre' => 'Privée']);

        $this->delete(route('assistant.conversations.supprimer', $conversation))->assertForbidden();
        $this->patch(route('assistant.conversations.renommer', $conversation), ['titre' => 'X'])->assertForbidden();
        $this->get(route('assistant.index'))->assertOk()->assertDontSee(route('assistant.conversations.supprimer', $conversation), false);

        $this->assertModelExists($conversation);
        $this->assertSame('Privée', $conversation->fresh()->titre);
    }
}
