<?php

namespace Modules\Courriels\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Courriels\Enums\AttenduCourriel;
use Modules\Courriels\Enums\CategorieCourriel;
use Modules\Courriels\Enums\SuiviCourriel;
use Modules\Courriels\Enums\UrgenceCourriel;
use Modules\Courriels\Models\Courriel;

/**
 * @extends Factory<Courriel>
 */
class CourrielFactory extends Factory
{
    protected $model = Courriel::class;

    public function definition(): array
    {
        $corps = fake()->paragraph();

        return [
            'dossier' => 'INBOX',
            'uid' => fake()->unique()->numberBetween(1, 1_000_000),
            'message_id' => '<'.fake()->uuid().'@exemple.test>',
            'expediteur_nom' => fake()->name(),
            'expediteur_email' => fake()->safeEmail(),
            'destinataires' => 'proprietaire@exemple.test',
            'sujet' => fake()->sentence(5),
            'recu_le' => now()->subHour()->max(today()),
            'extrait' => mb_substr($corps, 0, 300),
            'corps' => $corps,
            'resume' => null,
        ];
    }

    /**
     * Courriel déjà analysé, dont l'expéditeur attend quelque chose.
     */
    public function aTraiter(AttenduCourriel $attendu = AttenduCourriel::Reponse, UrgenceCourriel $urgence = UrgenceCourriel::Normale): static
    {
        return $this->state([
            'resume' => 'Demande un retour.',
            'categorie' => CategorieCourriel::Client,
            'urgence' => $urgence,
            'attendu' => $attendu,
            'action' => 'Confirmer la date de remise',
            'suivi' => SuiviCourriel::ATraiter,
            'analyse_le' => now(),
        ]);
    }
}
