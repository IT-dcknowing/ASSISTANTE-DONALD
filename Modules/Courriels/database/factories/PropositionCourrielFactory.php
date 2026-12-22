<?php

namespace Modules\Courriels\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Core\Enums\Pole;
use Modules\Courriels\Enums\TypeProposition;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Models\PropositionCourriel;

/**
 * @extends Factory<PropositionCourriel>
 */
class PropositionCourrielFactory extends Factory
{
    protected $model = PropositionCourriel::class;

    public function definition(): array
    {
        return [
            'courriel_id' => Courriel::factory()->aTraiter(),
            'type' => TypeProposition::Tache,
            'titre' => fake()->sentence(4),
            'pole' => Pole::Cabinet,
        ];
    }

    public function reponse(string $texte = 'Bonjour, bien reçu. Cordialement.'): static
    {
        return $this->state(['type' => TypeProposition::Reponse, 'titre' => 'Répondre', 'texte' => $texte]);
    }

    public function rendezVous(): static
    {
        return $this->state(['type' => TypeProposition::RendezVous, 'date_le' => now()->addDays(3)->setTime(10, 0)]);
    }
}
