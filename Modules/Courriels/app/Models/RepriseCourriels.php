<?php

namespace Modules\Courriels\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Core\Casts\DateSimple;

/**
 * Où en est la relecture en arrière d'un dossier (messages reçus ou envoyés d'une boîte).
 *
 * @property int $id
 * @property ?int $boite_mail_id
 * @property string $dossier
 * @property Carbon $depuis
 * @property ?int $prochain_uid
 * @property int $total
 * @property int $restants
 * @property int $essais
 * @property int $sautes
 * @property ?Carbon $terminee_le
 * @property Carbon $created_at
 */
class RepriseCourriels extends Model
{
    public const ENVOYES = ':envoyes';

    protected $table = 'reprises_courriels';

    protected $fillable = ['boite_mail_id', 'dossier', 'depuis', 'prochain_uid', 'total', 'restants', 'essais', 'sautes', 'terminee_le'];

    protected $attributes = ['total' => 0, 'restants' => 0, 'essais' => 0, 'sautes' => 0];

    protected function casts(): array
    {
        return ['depuis' => DateSimple::class, 'prochain_uid' => 'integer', 'terminee_le' => 'datetime'];
    }

    public function concerneLesEnvoyes(): bool
    {
        return str_ends_with($this->dossier, self::ENVOYES);
    }
}
