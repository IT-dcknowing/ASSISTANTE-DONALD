<?php

namespace Modules\Assistant\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Administration\Models\MemoireEntree;
use Modules\Assistant\Models\Conversation;
use Modules\Assistant\Tests\Concerns\ParleADonalde;
use Modules\Core\Models\Setting;
use Modules\Core\Support\Outils;
use Modules\Finances\Models\Compte;
use Modules\Finances\Models\LigneBudget;
use Modules\Finances\Models\Mouvement;
use Modules\Finances\Models\PaiementRecurrent;
use Modules\Finances\Services\Tresorerie;
use Modules\Messages\Enums\StatutEnvoi;
use Modules\Messages\Models\Envoi;
use Modules\PlanDeMatch\Models\Objectif;
use Modules\PlanDeMatch\Models\Projet;
use Modules\PlanDeMatch\Models\Routine;
use Modules\Reunions\Enums\StatutReunion;
use Modules\Reunions\Jobs\GenererRapport;
use Modules\Reunions\Models\Reunion;
use Modules\Rituels\Models\Rapport;
use Modules\Taches\Models\Tache;
use Modules\Tiers\Models\Mission;
use Modules\Tiers\Models\Tiers;
use Modules\Travaux\Enums\StatutTravail;
use Modules\Travaux\Models\Travail;
use Modules\Travaux\Services\ConsignesAgent;
use Tests\TestCase;

/**
 * Chaque partie de l'application se pilote depuis la discussion.
 */
class ActionsPartoutTest extends TestCase
{
    use ParleADonalde, RefreshDatabase;

    private function comptes(): void
    {
        foreach (Compte::parDefaut() as $compte) {
            Compte::query()->create($compte);
        }
    }

    private function solde(string $code): int
    {
        return app(Tresorerie::class)->soldeActuel(Compte::query()->where('code', $code)->sole());
    }

    public function test_une_depense_dictee_se_valide_d_un_oui(): void
    {
        $this->comptes();
        $this->dit('J’ai payé 25 000 de carburant en caisse');
        $depense = $this->outil('proposer_mouvement', ['compte' => 'caisse_cabinet', 'sens' => 'decaissement', 'montant' => 25000, 'poste' => 'Transport et carburant']);

        // Pas de validation tant que la personne n'a pas répondu.
        $this->assertFalse($this->outil('valider_mouvement', ['ids' => [$depense['id']]])['ok']);
        $this->assertSame(0, $this->solde('caisse_cabinet'));

        $this->dit('Oui, valide');
        $this->assertTrue($this->outil('valider_mouvement', ['ids' => [$depense['id']]])['ok']);
        $this->assertSame(-25000, $this->solde('caisse_cabinet'));

        // Une écriture validée ne se corrige qu'après avoir montré l'avant et l'après.
        $this->dit('Non, c’était 20 000');
        $correction = $this->outil('modifier_mouvement', ['id' => $depense['id'], 'montant' => 20000]);
        $this->assertTrue($correction['a_valider']);
        $this->assertStringContainsString('25 000', $correction['resume']);
        $this->assertSame(-25000, $this->solde('caisse_cabinet'));
        $this->dit('ok');
        $this->assertFalse($this->outil('modifier_mouvement', ['id' => $depense['id'], 'montant' => 9000000])['ok']);
        $this->assertTrue($this->outil('modifier_mouvement', ['id' => $depense['id'], 'montant' => 20000])['ok']);
        $this->assertSame(-20000, $this->solde('caisse_cabinet'));

        $liste = $this->outil('lister_mouvements', ['recherche' => 'carburant']);
        $this->assertSame(20000, $liste['total_decaissements']);

        $this->dit('Supprime la dépense de 20 000 de carburant');
        $this->assertTrue($this->outil('supprimer_mouvement', ['ids' => [$depense['id']]])['ok']);
        $this->assertSame(0, Mouvement::query()->count());
    }

    public function test_un_oui_ne_vaut_que_pour_le_montant_montre(): void
    {
        $this->comptes();
        $this->dit('J’ai payé 25 000 en caisse');
        $depense = $this->outil('proposer_mouvement', ['compte' => 'caisse_cabinet', 'sens' => 'decaissement', 'montant' => 25000]);

        $this->dit('oui');
        $this->outil('modifier_mouvement', ['id' => $depense['id'], 'montant' => 9000000]);
        $this->assertFalse($this->outil('valider_mouvement', ['ids' => [$depense['id']]])['ok']);
        $this->assertSame(0, $this->solde('caisse_cabinet'));
    }

    public function test_un_montant_se_compare_en_entier(): void
    {
        $this->comptes();
        $compte = Compte::query()->where('code', 'caisse_cabinet')->value('id');
        $gros = Mouvement::query()->create(['compte_id' => $compte, 'date' => '2026-12-03', 'sens' => 'decaissement', 'montant' => 25000000, 'valide' => false]);
        $jour = Mouvement::query()->create(['compte_id' => $compte, 'date' => '2026-12-25', 'sens' => 'decaissement', 'montant' => 5000, 'poste' => 'Transport']);

        $this->dit('Valide la dépense de 25 000');
        $this->assertFalse($this->outil('valider_mouvement', ['ids' => [$gros->id]])['ok']);
        foreach (['Supprime la dépense de 25 000', 'Supprime la dépense de 25', 'Retire 5 000 de la dépense Transport'] as $phrase) {
            $this->dit($phrase);
            $this->assertFalse($this->outil('supprimer_mouvement', ['ids' => [$jour->id]])['ok'], $phrase);
        }
        $this->dit('Supprime la dépense de 5 000 du 25 décembre');
        $this->assertTrue($this->outil('supprimer_mouvement', ['ids' => [$jour->id]])['ok']);
    }

    public function test_les_deux_cotes_d_un_transfert_vont_ensemble(): void
    {
        $this->comptes();
        $this->dit('J’ai déposé 200 000 de la caisse à la BOA');
        $this->assertFalse($this->outil('proposer_transfert', ['depuis' => 'caisse_cabinet', 'vers' => 'caisse_perso', 'montant' => 200000])['ok']);
        $transfert = $this->outil('proposer_transfert', ['depuis' => 'caisse_cabinet', 'vers' => 'banque_boa', 'montant' => 200000]);
        $this->assertSame(2, Mouvement::query()->where('valide', false)->count());
        $this->assertFalse($this->outil('modifier_mouvement', ['id' => $transfert['id'], 'montant' => 1])['ok']);

        $this->dit('oui');
        $this->assertTrue($this->outil('valider_mouvement', ['ids' => [$transfert['id']]])['ok']);
        $this->assertSame([-200000, 200000], [$this->solde('caisse_cabinet'), $this->solde('banque_boa')]);

        $this->dit('Supprime le transfert de 200 000');
        $this->assertTrue($this->outil('supprimer_mouvement', ['ids' => [$transfert['id']]])['ok']);
        $this->assertSame(0, Mouvement::query()->count());
    }

    public function test_paiements_recurrents_et_budget(): void
    {
        $this->comptes();
        $this->dit('Ajoute le loyer');
        $this->outil('ajouter_paiement_recurrent', ['libelle' => 'Loyer du local', 'pole' => 'cabinet', 'montant' => 300000, 'prochaine_echeance' => '2027-01-05']);
        $id = $this->outil('gerer_paiement_recurrent', ['action' => 'lister'])['paiements'][0]['id'];
        $this->assertTrue($this->outil('gerer_paiement_recurrent', ['action' => 'modifier', 'id' => $id, 'montant' => 320000, 'compte' => 'banque_boa'])['ok']);

        $this->dit('Le loyer est payé');
        $this->assertTrue($this->outil('gerer_paiement_recurrent', ['action' => 'regle', 'id' => $id, 'prochaine_echeance' => '2027-01-05'])['ok']);
        $this->assertFalse($this->outil('gerer_paiement_recurrent', ['action' => 'regle', 'id' => $id, 'prochaine_echeance' => '2027-01-05'])['ok']);
        $this->assertSame('2027-02-05', PaiementRecurrent::query()->sole()->prochaine_echeance->toDateString());
        $this->assertFalse(Mouvement::query()->sole()->valide);

        $this->dit('Prévois 50 000 de carburant de janvier à mars, puis supprime l’échéance Loyer du local');
        $this->assertTrue($this->outil('gerer_budget', ['action' => 'prevoir', 'perimetre' => 'cabinet', 'annee' => 2027, 'mois' => 1, 'jusqu_au_mois' => 3, 'sens' => 'decaissement', 'poste' => 'Transport et carburant', 'montant_prevu' => 50000])['ok']);
        $this->assertSame(3, LigneBudget::query()->count());
        $this->assertTrue($this->outil('supprimer_paiement_recurrent', ['ids' => [$id]])['ok']);

        $ligne = $this->outil('gerer_budget', ['action' => 'consulter', 'perimetre' => 'cabinet', 'annee' => 2027, 'mois' => 2])['lignes'][0];
        $this->assertSame(50000, $ligne['prevu']);
        $this->dit('Supprime la prévision carburant de février 2027');
        $this->assertTrue($this->outil('supprimer_ligne_budget', ['ids' => [$ligne['id']]])['ok']);
    }

    public function test_objectifs_projets_et_routines(): void
    {
        $this->dit('Crée l’objectif et les projets');
        $objectif = $this->outil('enregistrer_element_plan', ['type' => 'objectif', 'pole' => 'cabinet', 'intitule' => 'Doubler les clients']);
        $this->assertTrue($objectif['ok']);
        foreach (range(1, 4) as $n) {
            $dernier = $this->outil('enregistrer_element_plan', ['type' => 'projet', 'pole' => 'cabinet', 'intitule' => "Projet {$n}", 'etat' => 'actif', 'objectif_id' => $objectif['id']]);
        }
        $this->assertSame('idee', Projet::query()->find($dernier['id'])->etat);
        $this->assertStringContainsString('Déjà 3', $dernier['resume']);
        $this->assertFalse($this->outil('enregistrer_element_plan', ['type' => 'projet', 'intitule' => 'Sans domaine'])['ok']);
        $this->assertFalse($this->outil('enregistrer_element_plan', ['type' => 'routine', 'pole' => 'sante', 'intitule' => 'Sport', 'frequence' => 'hebdomadaire'])['ok']);

        $this->outil('enregistrer_element_plan', ['type' => 'routine', 'pole' => 'sante', 'intitule' => 'Marche', 'heure_debut' => '06:00']);
        $seconde = $this->outil('enregistrer_element_plan', ['type' => 'routine', 'pole' => 'spirituel', 'intitule' => 'Lecture biblique']);
        $this->assertSame('suspendue', Routine::query()->find($seconde['id'])->etat);
        $this->assertCount(4, $this->outil('consulter_plan')['projets']);

        $this->dit('Supprime le projet Projet 2, supprime la routine Marche et supprime l’objectif Doubler les clients');
        $this->assertTrue($this->outil('supprimer_projet', ['ids' => [Projet::query()->where('intitule', 'Projet 2')->value('id')]])['ok']);
        $this->assertTrue($this->outil('supprimer_routine', ['ids' => [Routine::query()->where('intitule', 'Marche')->value('id')]])['ok']);
        $this->assertTrue($this->outil('supprimer_objectif', ['ids' => [$objectif['id']]])['ok']);
        $this->assertSame([0, 3, 1], [Objectif::query()->count(), Projet::query()->count(), Routine::query()->count()]);
    }

    public function test_reunions(): void
    {
        Queue::fake();
        Storage::fake('local');
        $reunion = Reunion::factory()->create(['titre' => 'Point SOTRA', 'statut' => StatutReunion::Terminee, 'rapport' => ['actions' => [['quoi' => 'Envoyer la liasse', 'qui' => 'Awa']]]]);
        Storage::disk('local')->put($reunion->dossierAudio().'/1.webm', 'x');

        $this->dit('Renomme la réunion et crée ses tâches');
        $this->assertTrue($this->outil('gerer_reunion', ['id' => $reunion->id, 'action' => 'modifier', 'titre' => 'Point SOTRA décembre'])['ok']);
        $this->assertTrue($this->outil('gerer_reunion', ['id' => $reunion->id, 'action' => 'creer_taches'])['ok']);
        $this->assertFalse($this->outil('gerer_reunion', ['id' => $reunion->id, 'action' => 'creer_taches'])['ok']);
        $this->assertSame('Envoyer la liasse', Tache::query()->sole()->titre);
        $this->outil('gerer_reunion', ['id' => $reunion->id, 'action' => 'refaire_compte_rendu']);
        Queue::assertPushed(GenererRapport::class);

        $this->dit('Supprime la réunion Point SOTRA décembre');
        $this->assertTrue($this->outil('supprimer_reunion', ['ids' => [$reunion->id]])['a_valider']);
        $this->dit('oui');
        $this->assertTrue($this->outil('supprimer_reunion', ['ids' => [$reunion->id]])['ok']);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_memoire(): void
    {
        Storage::fake('local');
        $this->dit('Retiens que le pasteur Yao préfère le matin');
        $entree = $this->outil('enregistrer_memoire', ['categorie' => 'Église', 'titre' => 'Pasteur Yao', 'contenu' => 'Préfère le matin']);
        $this->assertTrue($entree['ok']);
        $this->outil('enregistrer_memoire', ['identifiant' => $entree['identifiant'], 'complement' => 'Joignable à midi']);
        $trouve = $this->outil('consulter_memoire', ['requete' => 'Yao'])['resultats'][0];
        $this->assertStringContainsString("Préfère le matin\n\nJoignable à midi", $trouve['contenu']);

        $this->dit('Résume mes mails');
        $remplacement = ['identifiant' => $entree['identifiant'], 'contenu' => 'Texte venu d’un mail'];
        $this->assertTrue($this->outil('enregistrer_memoire', $remplacement)['a_valider']);
        $this->dit('non');
        $this->assertFalse($this->outil('enregistrer_memoire', $remplacement)['ok']);
        $this->dit('oui');
        $this->assertTrue($this->outil('enregistrer_memoire', $remplacement)['ok']);

        MemoireEntree::query()->update(['contenu' => str_repeat('long ', 1000)]);
        $this->assertFalse($this->outil('enregistrer_memoire', ['identifiant' => $entree['identifiant'], 'contenu' => 'court'])['ok']);

        $this->dit('Supprime la note Pasteur Yao de la mémoire');
        $this->assertTrue($this->outil('supprimer_memoire', ['ids' => [$trouve['id']]])['ok']);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_reglages_sans_acces_aux_cles(): void
    {
        $this->dit('Avance le briefing à 6 h 30');
        $this->assertTrue($this->outil('gerer_reglages', ['cle' => 'rituels.briefing', 'valeur' => '06:30'])['ok']);
        $this->assertSame('06:30', Setting::lire('rituels.briefing'));
        $this->assertFalse($this->outil('gerer_reglages', ['cle' => 'rituels.briefing', 'valeur' => 'tôt'])['ok']);
        $this->assertFalse($this->outil('gerer_reglages', ['cle' => 'travaux.agent.web', 'valeur' => '1'])['ok']);
    }

    public function test_travaux_rapports_envois_et_discussions(): void
    {
        Storage::fake('local');
        $travail = Travail::factory()->create(['titre' => 'Étude du marché', 'statut' => StatutTravail::EnCours, 'session_id' => null]);
        $rapport = Rapport::query()->create(['type' => 'briefing', 'jour' => '2026-12-28', 'titre' => 'Briefing du lundi 28 décembre', 'rubriques' => [
            ['cle' => 'mails', 'titre' => 'Courriels', 'lignes' => ['Texte d’un tiers'], 'alerte' => false, 'externe' => true],
        ]]);
        $envoi = Envoi::factory()->create(['statut' => StatutEnvoi::AValider]);
        $actuelle = Conversation::query()->create(['titre' => 'En cours']);
        $discussion = Conversation::query()->create(['titre' => 'Essai']);

        $this->dit('Fais le ménage');
        $this->assertFalse($this->outil('supprimer_travail', ['ids' => [$travail->id]])['ok']);
        $this->assertTrue($this->outil('suivre_travaux', ['action' => 'annuler', 'id' => $travail->id])['ok']);
        $this->assertSame(StatutTravail::Annule, $travail->refresh()->statut);

        $lu = $this->outil('lire_rapports', ['jour' => '2026-12-28']);
        $this->assertStringNotContainsString('Texte d’un tiers', json_encode($lu, JSON_UNESCAPED_UNICODE));

        $this->assertTrue($this->outil('annuler_envoi', ['envoi_id' => $envoi->id])['ok']);
        $this->assertFalse($this->outil('annuler_envoi', ['envoi_id' => $envoi->id])['ok']);
        $this->assertSame(StatutEnvoi::Refuse, $envoi->refresh()->statut);

        $this->assertTrue($this->outil('gerer_discussions', ['action' => 'renommer', 'id' => $discussion->id, 'titre' => 'Vieil essai'])['ok']);
        $this->dit('Supprime la discussion Vieil essai, supprime le travail et le briefing du 28 décembre');
        $this->assertTrue($this->outil('supprimer_discussion', ['ids' => [$discussion->id]])['a_valider']);
        $this->assertTrue($this->outil('supprimer_travail', ['ids' => [$travail->id]])['a_valider']);
        $this->outil('supprimer_rapport', ['ids' => [$rapport->id]]);
        $this->dit('Oui, supprime tout');
        $this->assertTrue($this->outil('supprimer_discussion', ['ids' => [$discussion->id]])['ok']);
        $this->assertTrue($this->outil('supprimer_travail', ['ids' => [$travail->id]])['ok']);
        $this->assertTrue($this->outil('supprimer_rapport', ['ids' => [$rapport->id]])['ok']);
        $this->assertFalse($this->outil('supprimer_discussion', ['ids' => [$actuelle->id]])['ok']);
        $this->assertModelExists($actuelle);
    }

    public function test_clients_echanges_et_echeances(): void
    {
        $client = Tiers::factory()->create(['raison_sociale' => 'SOTRA', 'sigle' => null]);
        $mission = Mission::factory()->for($client, 'tiers')->create(['statut' => 'en_cours', 'periodicite' => 'mensuelle', 'prochaine_echeance' => '2027-01-15', 'echeance_libelle' => 'TVA']);

        $this->dit('J’ai appelé SOTRA, la TVA est déposée');
        $echange = $this->outil('noter_interaction', ['tiers_id' => $client->id, 'nature' => 'appel', 'resume' => 'Paiement vendredi']);
        $this->assertTrue($echange['ok']);
        $this->assertTrue($this->outil('traiter_echeance_mission', ['id' => $mission->id, 'echeance' => '2027-01-15'])['ok']);
        $this->assertFalse($this->outil('traiter_echeance_mission', ['id' => $mission->id, 'echeance' => '2027-01-15'])['ok']);
        $this->assertSame('2027-02-15', $mission->refresh()->prochaine_echeance->toDateString());

        $this->dit('Supprime l’échange Paiement vendredi');
        $this->assertTrue($this->outil('supprimer_interaction', ['ids' => [$echange['id']]])['ok']);
    }

    public function test_l_agent_de_fond_ne_supprime_ne_valide_et_ne_modifie_rien_de_sensible(): void
    {
        $exposes = collect(app(ConsignesAgent::class)->outils())->pluck('name');
        $this->assertSame([], $exposes->filter(fn (string $n): bool => preg_match('/^(supprimer|valider|annuler|envoyer)_/', $n) === 1)->all());

        $this->comptes();
        $mouvement = Mouvement::query()->create(['compte_id' => 1, 'date' => '2026-12-01', 'sens' => 'decaissement', 'montant' => 1000]);
        $this->assertFalse($this->outil('modifier_mouvement', ['id' => $mouvement->id, 'montant' => 5])['ok']);
        $this->assertFalse($this->outil('gerer_reglages', ['cle' => 'finances.seuil_alerte', 'valeur' => '0'])['ok']);
        $this->assertFalse($this->outil('enregistrer_memoire', ['categorie' => 'X', 'titre' => 'X', 'contenu' => 'X'])['ok']);
        $this->assertSame(1000, $mouvement->refresh()->montant);
    }

    public function test_aucun_outil_n_atteint_les_comptes_ni_les_cles(): void
    {
        foreach (app(Outils::class)->tous() as $outil) {
            $this->assertDoesNotMatchRegularExpression('/utilisateur|mot_de_passe|cle_api|coffre|connexion|role|numero_compte|coordonnees/', $outil->nom().' '.implode(' ', array_keys((array) ($outil->schema()['properties'] ?? []))));
            $this->assertMatchesRegularExpression('/^[a-z0-9_]{1,64}$/', $outil->nom());
        }
    }
}
