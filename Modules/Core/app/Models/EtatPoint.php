<?php

namespace Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Mémoire d'un point à suivre : rappels déjà faits, report demandé, mise de côté.
 *
 * @property string $cle
 * @property int $rappels
 * @property ?Carbon $dernier_rappel_le
 * @property ?Carbon $reporte_au
 * @property ?Carbon $clos_le
 */
class EtatPoint extends Model
{
    protected $table = 'points_suivis';

    protected $fillable = ['cle', 'rappels', 'dernier_rappel_le', 'reporte_au', 'clos_le'];

    protected $attributes = ['rappels' => 0];

    protected function casts(): array
    {
        return [
            'rappels' => 'integer',
            'dernier_rappel_le' => 'datetime',
            'reporte_au' => 'datetime',
            'clos_le' => 'datetime',
        ];
    }
}
