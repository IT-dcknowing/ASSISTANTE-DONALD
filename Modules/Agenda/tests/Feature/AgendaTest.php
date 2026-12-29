<?php

namespace Modules\Agenda\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Agenda\Models\Evenement;
use Tests\TestCase;

class AgendaTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_evenement_sur_un_creneau_protege_est_signale(): void
    {
        $this->actingAs(User::factory()->create());
        Evenement::factory()->protege()->create([
            'titre' => 'Culte',
            'debut_at' => today()->setTime(9, 0),
            'fin_at' => today()->setTime(11, 0),
        ]);

        $this->post(route('agenda.store'), [
            'titre' => 'Rendez-vous client',
            'pole' => 'cabinet',
            'debut_at' => today()->setTime(10, 0)->format('Y-m-d H:i'),
            'fin_at' => today()->setTime(10, 30)->format('Y-m-d H:i'),
        ])->assertSessionHas('alerte');

        $this->assertDatabaseCount('evenements', 2);
    }

    public function test_de_la_semaine_au_jour_puis_a_la_fiche(): void
    {
        $this->travelTo('2026-12-29 10:00:00');
        $this->actingAs(User::factory()->create());
        $seance = Evenement::factory()->create(['titre' => 'Séance en ligne – explication de l’installation et des premiers pas avec toute l’équipe', 'description' => 'Préparer les accès.', 'debut_at' => '2026-12-30 09:00:00', 'fin_at' => '2026-12-30 10:00:00']);
        Evenement::factory()->create(['titre' => 'Séminaire', 'debut_at' => '2026-12-31 08:00:00', 'fin_at' => '2027-01-02 00:00:00']);

        $semaine = $this->get(route('agenda.index'))->assertOk()->assertSee('Séance en ligne')->assertDontSee('premiers pas')->assertSee(route('agenda.jour', '2026-12-30'));
        // Deux jours de séminaire ; fini à minuit pile, il ne déborde pas sur le samedi.
        $this->assertSame(2, substr_count($semaine->getContent(), 'Séminaire'));

        $this->get(route('agenda.jour', '2026-12-30'))->assertOk()->assertSee('Préparer les accès.')->assertDontSee('Séminaire')->assertSee(route('agenda.show', $seance));
        $this->get(route('agenda.show', $seance))->assertOk()->assertSee('premiers pas')->assertSee('Mercredi 30 décembre, 09h00–10h00');

        $this->put(route('agenda.update', $seance), ['titre' => 'Séance', 'pole' => 'cabinet', 'debut_at' => '2026-12-30T11:00', 'fin_at' => '2026-12-30T12:00', 'description' => 'Préparer les accès.'])
            ->assertRedirect(route('agenda.show', $seance));
        $this->assertSame('11:00', $seance->refresh()->debut_at->format('H:i'));
        $this->from(route('agenda.show', $seance))->delete(route('agenda.destroy', $seance))->assertRedirect(route('agenda.jour', '2026-12-30'));
    }
}
