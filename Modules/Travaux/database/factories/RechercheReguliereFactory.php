<?php

namespace Modules\Travaux\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Travaux\Enums\TypeRecherche;
use Modules\Travaux\Models\RechercheReguliere;

/**
 * @extends Factory<RechercheReguliere>
 */
class RechercheReguliereFactory extends Factory
{
    protected $model = RechercheReguliere::class;

    public function definition(): array
    {
        return ['question' => 'Nouvelles notes de la DGI', 'type' => TypeRecherche::Fiscal, 'jours' => [1], 'heure' => '08:00', 'actif' => true, 'prochaine_le' => now()->addDay()];
    }
}
