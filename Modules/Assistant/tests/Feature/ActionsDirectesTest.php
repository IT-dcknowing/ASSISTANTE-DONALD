<?php

namespace Modules\Assistant\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Modules\Agenda\Models\Evenement;
use Modules\Assistant\Tests\Concerns\ParleADonalde;
use Modules\Contacts\Models\Contact;
use Modules\Taches\Enums\StatutTache;
use Modules\Taches\Models\Tache;
use Modules\Tiers\Enums\StatutMission;
use Modules\Tiers\Models\Mission;
use Modules\Tiers\Models\Tiers;
use Tests\TestCase;

/**
 * Donalde agit directement : créer, modifier, supprimer, sans validation intermédiaire.
 */
class ActionsDirectesTest extends TestCase
{
    use ParleADonalde;
    use RefreshDatabase;

    public function test_elle_modifie_et_supprime_une_tache(): void
    {
        $tache = Tache::factory()->create(['titre' => 'Appeler la banque']);

        $resultat = $this->outil('mettre_a_jour_tache', ['id' => $tache->id, 'titre' => 'Appeler NSIA', 'pole' => 'finances', 'statut' => 'faite']);

        $this->assertTrue($resultat['ok']);
        $tache->refresh();
        $this->assertSame('Appeler NSIA', $tache->titre);
        $this->assertSame(StatutTache::Faite, $tache->statut);

        $this->dit('Supprime la tâche Appeler NSIA');
        $this->assertTrue($this->outil('supprimer_tache', ['id' => $tache->id])['ok']);
        $this->assertSoftDeleted($tache);
        $this->assertFalse($this->outil('supprimer_tache', ['id' => $tache->id])['ok']);
    }

    public function test_elle_deplace_un_rendez_vous_en_gardant_sa_duree_puis_l_annule(): void
    {
        $evenement = Evenement::factory()->create(['titre' => 'Visite banque', 'debut_at' => '2026-12-10 10:00', 'fin_at' => '2026-12-10 11:30']);

        $this->assertTrue($this->outil('modifier_evenement', ['id' => $evenement->id, 'debut' => '2026-12-11T15:00:00', 'lieu' => 'Plateau'])['ok']);

        $evenement->refresh();
        $this->assertSame('2026-12-11 15:00', $evenement->debut_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-11 16:30', $evenement->fin_at->format('Y-m-d H:i'));
        $this->assertSame('Plateau', $evenement->lieu);

        $this->travelTo('2026-12-09 09:00');
        $this->dit('Annule le rendez-vous de vendredi à 15h');
        $this->assertTrue($this->outil('supprimer_evenement', ['id' => $evenement->id])['ok']);
        $this->assertModelMissing($evenement);
    }

    public function test_elle_cree_un_client_et_sa_mission_puis_les_modifie_et_les_supprime(): void
    {
        $client = $this->outil('enregistrer_tiers', ['raison_sociale' => 'SOTRA Services', 'type' => 'client', 'ville' => 'Abidjan']);
        $this->assertTrue($client['ok']);

        $mission = $this->outil('enregistrer_mission', ['tiers_id' => $client['id'], 'type' => 'fiscalite', 'intitule' => 'Déclarations TVA', 'honoraires' => 150000]);
        $this->assertTrue($mission['ok']);

        $this->outil('enregistrer_tiers', ['id' => $client['id'], 'telephone' => '0700000000']);
        $this->outil('enregistrer_mission', ['id' => $mission['id'], 'statut' => 'terminee']);

        $this->assertSame('0700000000', Tiers::query()->find($client['id'])->telephone);
        $this->assertSame(StatutMission::Terminee, Mission::query()->find($mission['id'])->statut);

        $this->dit('Supprime la mission Déclarations TVA, et supprime le client SOTRA');
        $this->assertTrue($this->outil('supprimer_mission', ['id' => $mission['id']])['ok']);
        $this->assertTrue($this->outil('supprimer_tiers', ['id' => $client['id']])['ok']);
        $this->assertSame(0, Tiers::query()->count());
    }

    public function test_elle_gere_les_contacts(): void
    {
        $cree = $this->outil('enregistrer_contact', ['nom' => 'Pasteur Kouassi', 'relation' => 'eglise', 'telephone' => '0102030405']);
        $this->assertTrue($cree['ok']);

        $trouves = $this->outil('rechercher_contacts', ['recherche' => 'Kouassi']);
        $this->assertSame($cree['id'], $trouves['contacts'][0]['id']);

        $this->outil('enregistrer_contact', ['id' => $cree['id'], 'email' => 'pasteur@exemple.test']);
        $this->assertSame('pasteur@exemple.test', Contact::query()->find($cree['id'])->email);

        $this->dit('Supprime-moi le contact Kouassi');
        $this->assertTrue($this->outil('supprimer_contact', ['id' => $cree['id']])['ok']);
        $this->assertSame(0, Contact::query()->count());
    }

    public function test_une_creation_sans_nom_est_refusee(): void
    {
        $this->assertFalse($this->outil('enregistrer_tiers', ['ville' => 'Abidjan'])['ok']);
        $this->assertFalse($this->outil('enregistrer_contact', ['telephone' => '01'])['ok']);
        $this->assertFalse($this->outil('enregistrer_mission', ['tiers_id' => 999, 'intitule' => 'X'])['ok']);
    }
}
