<?php

namespace Modules\Integrations\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Core\Casts\DateSimple;

/**
 * Photo hebdomadaire de l'équipe (tâches TASKFLOW, pointages GP-FLOW). Données de
 * personnes : chiffrées en base, propriétaire seul, effacées après la durée réglée.
 *
 * @property int $id
 * @property Carbon $semaine_du
 * @property array<string, mixed> $donnees
 * @property Carbon $releve_le
 * @property ?Carbon $envoye_le
 */
#[Hidden(['donnees'])]
class RapportEquipe extends Model
{
    use MassPrunable;

    protected $table = 'rapports_equipe';

    protected $fillable = ['semaine_du', 'donnees', 'releve_le', 'envoye_le'];

    protected function casts(): array
    {
        return [
            'semaine_du' => DateSimple::class,
            'donnees' => 'encrypted:array',
            'releve_le' => 'datetime',
            'envoye_le' => 'datetime',
        ];
    }

    /**
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return static::query()->where('semaine_du', '<', today()->subMonths(max(1, (int) config('integrations.equipe.conservation_mois', 12)))->toDateString());
    }
}
