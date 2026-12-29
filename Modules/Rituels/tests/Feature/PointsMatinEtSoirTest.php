<?php

namespace Modules\Rituels\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Modules\Agenda\Models\Evenement;
use Modules\Assistant\Contracts\MoteurDonalde;
use Modules\Assistant\Models\Conversation;
use Modules\Assistant\Support\Phrases;
use Modules\Assistant\Support\Reponse;
use Modules\Core\Enums\Role;
use Modules\Core\Models\AuditLog;
use Modules\Courriels\Models\Courriel;
use Modules\Reunions\Enums\StatutReunion;
use Modules\Reunions\Models\Reunion;
use Modules\Rituels\Models\Rapport;
use Modules\Rituels\Services\Rituel;
use Modules\Taches\Enums\StatutTache;
use Modules\Taches\Models\Tache;
use Tests\TestCase;

class PointsMatinEtSoirTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->travelTo('2026-12-29 07:00:00');
    }

    public function test_le_matin_dit_ce_qui_a_ete_fait_la_veille_puis_le_programme(): void
    {
        $this->terminee('Déposer la DSF de SOTRA', '2026-12-28 16:00');
        $this->terminee('Vieille tâche', '2026-12-27 16:00');
        Tache::factory()->create(['titre' => 'Relancer Koffi', 'pole' => 'cabinet', 'echeance_at' => '2026-12-28 12:00']);
        $this->rendezVous('Banque BOA', '2026-12-29 10:00');

        $rapport = $this->produire('briefing');

        $this->assertSame(['fait', 'agenda'], array_slice(array_column($rapport->rubriques, 'cle'), 0, 2));
        $this->assertSame(['Déposer la DSF de SOTRA [Cabinet]'], $this->lignes($rapport, 'fait'));
        $this->assertStringContainsString('Relancer Koffi', $rapport->enTexte());
        $this->assertStringNotContainsString('Vieille tâche', $rapport->enTexte());
        $this->assertSame('Hier : 1 tâche terminée. Aujourd’hui : 1 rendez-vous et 1 tâche dont 1 en retard.', $rapport->introduction);
    }

    public function test_les_reunions_d_hier_avec_leurs_decisions_sans_doublon_avec_l_agenda(): void
    {
        $this->reunion('Point SOTRA', '2026-12-28 10:05', ['Relancer SOTRA', 'Changer de banque', 'Recruter', 'Fermer le compte']);
        $this->rendezVous('SOTRA, point mensuel', '2026-12-28 10:00');
        $this->rendezVous('Déjeuner avec Awa', '2026-12-28 13:00');
        $tache = Tache::factory()->create();
        $this->rendezVous('Créneau de travail', '2026-12-28 15:00', ['tache_id' => $tache->id]);

        $this->assertSame([
            '10h05 · Point SOTRA — 1 h 00',
            'Décidé : Relancer SOTRA',
            'Décidé : Changer de banque',
            'Décidé : Recruter',
            'Et 1 autre(s) décision(s) dans le compte rendu.',
            '13h00 · Déjeuner avec Awa',
        ], $this->lignes($this->produire('briefing'), 'reunions'));
    }

    public function test_une_reunion_sans_compte_rendu_est_dite_telle_quelle(): void
    {
        Reunion::factory()->create(['titre' => 'Équipe', 'debut_at' => '2026-12-28 09:00', 'fin_at' => '2026-12-28 09:30', 'statut' => StatutReunion::EnAttenteMoteur]);
        Reunion::factory()->create(['titre' => 'Oubliée', 'debut_at' => '2026-12-28 17:00', 'statut' => StatutReunion::EnCours]);

        $this->assertSame([
            '09h00 · Équipe — 30 min, compte rendu pas encore rédigé',
            '17h00 · Oubliée — jamais arrêtée : à terminer dans Réunions',
        ], $this->lignes($this->produire('briefing'), 'reunions'));
    }

    public function test_le_soir_dit_ce_qui_est_fait_ouvert_et_reporte(): void
    {
        $this->travelTo('2026-12-29 18:30:00');
        $this->terminee('Payer la CNPS', '2026-12-29 11:00');
        Tache::factory()->create(['titre' => 'Appeler la BOA', 'pole' => 'cabinet', 'echeance_at' => '2026-12-29 17:00']);
        $reportee = Tache::factory()->create(['titre' => 'Bilan Koffi', 'pole' => 'cabinet', 'echeance_at' => '2026-12-29 15:00']);
        $this->actingAs(User::factory()->create(['role' => Role::Proprietaire]))
            ->post(route('taches.reporter', $reportee), ['echeance_at' => '2026-12-31 15:00'])->assertRedirect();
        $this->rendezVous('Visite client', '2026-12-29 09:00');
        $this->rendezVous('Dîner', '2026-12-29 20:00');

        $rapport = $this->produire('rapport');

        $this->assertSame('Payer la CNPS [Cabinet]', $this->lignes($rapport, 'fait')[0]);
        $this->assertSame(['09h00 · Visite client'], $this->lignes($rapport, 'reunions'));
        $this->assertSame(['Bilan Koffi [Cabinet] — au jeudi 31 décembre'], $this->lignes($rapport, 'reporte'));
        $this->assertStringContainsString('Appeler la BOA', implode($this->lignes($rapport, 'taches')));
        $this->assertStringNotContainsString('Bilan Koffi', implode($this->lignes($rapport, 'taches')));
        $this->assertSame('Aujourd’hui : 1 tâche terminée et 1 réunion ou rendez-vous. Reste ouvert : 1 tâche. Reporté : 1 tâche.', $rapport->introduction);
    }

    public function test_un_report_demande_dans_la_discussion_compte_aussi(): void
    {
        $tache = Tache::factory()->create(['titre' => 'Devis', 'pole' => 'cabinet', 'echeance_at' => '2027-01-02 12:00']);
        AuditLog::noter('tache.modifiee', $tache, ['id' => $tache->id, 'reporter_a' => '2027-01-02 12:00'], 'donalde');
        $corrigee = Tache::factory()->create(['titre' => 'Autre', 'echeance_at' => '2027-01-02 12:00']);
        AuditLog::noter('tache.modifiee', $corrigee, ['titre' => 'Autre'], 'donalde');

        $this->assertCount(1, $this->lignes($this->produire('rapport'), 'reporte'));
    }

    public function test_les_autres_gestes_sont_comptes_et_les_courriels_jamais_cites(): void
    {
        Courriel::factory()->create(['expediteur_nom' => 'Banque secrète', 'recu_le' => '2026-12-20 08:00', 'traite_le' => '2026-12-28 10:00']);
        $this->travelTo('2026-12-28 12:00:00');
        AuditLog::noter('evenement.cree', null, ['titre' => 'Visite'], 'donalde');
        AuditLog::noter('evenement.cree', null, ['titre' => 'Audit']);
        AuditLog::noter('paiement.paye');
        $this->travelTo('2026-12-29 07:00:00');

        $this->assertSame([
            '1 courriel traité.',
            'Dans l’application : 2 rendez-vous ajoutés, 1 paiement réglé, dont 1 par Donalde.',
        ], $this->lignes($this->produire('briefing'), 'fait'));
    }

    public function test_une_journee_vide_n_invente_rien(): void
    {
        $matin = $this->produire('briefing');
        $this->assertSame([], $matin->rubriques);
        $this->assertSame('Aujourd’hui : rien de prévu, avancez un projet important.', $matin->introduction);

        $soir = $this->produire('rapport');
        $this->assertSame([], array_intersect(['fait', 'reunions', 'reporte'], array_column($soir->rubriques, 'cle')));
        $this->assertSame('Rien n’est noté comme fait aujourd’hui. Aucune tâche du jour ne reste ouverte.', $soir->introduction);
    }

    public function test_les_decisions_ne_vont_ni_au_moteur_outille_ni_aux_collaborateurs(): void
    {
        $this->app->instance(MoteurDonalde::class, $moteur = $this->moteur('Bonne journée.'));
        $this->reunion('Conseil', '2026-12-28 10:00', ['Vendre le terrain']);

        $rapport = $this->produire('briefing');

        $this->assertSame('Bonne journée.', $rapport->introduction);
        $this->assertStringNotContainsString('Vendre le terrain', $moteur->recu);
        $this->assertStringNotContainsString('Conseil', $moteur->recu);
        $this->assertStringContainsString('1 réunion ou rendez-vous', $moteur->recu);
        $this->actingAs(User::factory()->create(['role' => Role::Proprietaire]))->get(route('rituels.show', $rapport))->assertSee('Vendre le terrain');
        $this->actingAs(User::factory()->create(['role' => Role::Collaborateur]))->get(route('rituels.show', $rapport))->assertOk()->assertDontSee('Vendre le terrain');
    }

    public function test_un_moteur_en_panne_laisse_la_place_au_point_en_chiffres(): void
    {
        $this->app->instance(MoteurDonalde::class, $this->moteur(Phrases::MOTEUR_INJOIGNABLE));
        $this->terminee('Payer la CNPS', '2026-12-28 11:00');

        $this->assertStringStartsWith('Hier : 1 tâche terminée.', $this->produire('briefing')->introduction);
    }

    private function produire(string $type): Rapport
    {
        return $this->app->make(Rituel::class)->produire($type);
    }

    /**
     * @return list<string>
     */
    private function lignes(Rapport $rapport, string $cle): array
    {
        return collect($rapport->rubriques)->firstWhere('cle', $cle)['lignes'] ?? [];
    }

    private function terminee(string $titre, string $le): void
    {
        Tache::factory()->create(['titre' => $titre, 'pole' => 'cabinet', 'statut' => StatutTache::Faite, 'terminee_at' => $le]);
    }

    /**
     * @param  array<string, mixed>  $plus
     */
    private function rendezVous(string $titre, string $debut, array $plus = []): void
    {
        Evenement::factory()->create(['titre' => $titre, 'debut_at' => $debut, 'fin_at' => now()->parse($debut)->addHour(), 'toute_journee' => false, 'source' => 'manuel'] + $plus);
    }

    /**
     * @param  list<string>  $decisions
     */
    private function reunion(string $titre, string $debut, array $decisions): void
    {
        Reunion::factory()->terminee()->create(['titre' => $titre, 'debut_at' => $debut, 'fin_at' => now()->parse($debut)->addHour(), 'rapport' => ['decisions' => $decisions]]);
    }

    private function moteur(string $reponse): MoteurDonalde
    {
        return new class($reponse) implements MoteurDonalde
        {
            public string $recu = '';

            public function __construct(private string $reponse) {}

            public function estConfigure(): bool
            {
                return true;
            }

            public function repondre(Conversation $conversation, string $message, ?string $consigne = null): Reponse
            {
                $this->recu = $message;

                return new Reponse($this->reponse);
            }
        };
    }
}
