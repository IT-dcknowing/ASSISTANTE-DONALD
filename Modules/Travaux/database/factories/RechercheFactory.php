<?php

namespace Modules\Travaux\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Travaux\Enums\NiveauPreuve;
use Modules\Travaux\Enums\StatutRecherche;
use Modules\Travaux\Enums\TypeRecherche;
use Modules\Travaux\Models\Recherche;

/**
 * @extends Factory<Recherche>
 */
class RechercheFactory extends Factory
{
    protected $model = Recherche::class;

    public function definition(): array
    {
        return ['question' => 'Nouvelles notes de la DGI', 'type' => TypeRecherche::Fiscal];
    }

    /**
     * @param  array<string, mixed>  $fiche
     */
    public function terminee(array $fiche = []): static
    {
        return $this->state(fn (): array => [
            'statut' => StatutRecherche::Terminee,
            'fin_at' => now(),
            'cout_centimes' => 42,
            'fiches' => [$fiche + [
                'titre' => 'Note fictive sur la facture électronique', 'organisme' => 'DGI', 'nature' => 'Note de service',
                'date_publication' => '2026-12-10', 'date_effet' => null, 'echeance' => null,
                'ce_qui_change' => 'La déclaration se fait en ligne.', 'pour_qui' => 'Entreprises au réel', 'reserve' => null,
                'niveau' => NiveauPreuve::Officiel->value, 'motif' => null, 'passage' => 'la déclaration se fait désormais en ligne', 'a_controler' => [],
                'sources' => [['adresse' => 'https://www.dgi.gouv.ci/note-fictive.html', 'titre' => 'Note fictive', 'lue' => true, 'officielle' => true]],
            ]],
        ]);
    }
}
