<?php

namespace Modules\Courriels\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Core\Casts\DateSimple;

/**
 * Le seul résumé de tous les messages qui étaient déjà là quand les boîtes ont été reliées.
 *
 * @property int $id
 * @property Carbon $du
 * @property Carbon $au
 * @property int $nombre
 * @property array{synthese: string, fait: list<string>} $contenu
 * @property Carbon $fait_le
 * @property ?Carbon $vu_le
 */
class ResumeAnciens extends Model
{
    protected $table = 'resumes_anciens_courriels';

    protected $fillable = ['du', 'au', 'nombre', 'contenu', 'fait_le', 'vu_le'];

    protected function casts(): array
    {
        return ['du' => DateSimple::class, 'au' => DateSimple::class, 'nombre' => 'integer', 'contenu' => 'encrypted:array', 'fait_le' => 'datetime', 'vu_le' => 'datetime'];
    }

    public static function dernier(): ?self
    {
        return self::query()->latest('id')->first();
    }

    public function periodeEnClair(): string
    {
        $jour = fn (Carbon $d, string $format): string => (string) preg_replace('/^1 /', '1er ', $d->translatedFormat($format));

        return 'du '.$jour($this->du, $this->du->isSameMonth($this->au) ? 'j' : ($this->du->isSameYear($this->au) ? 'j F' : 'j F Y')).' au '.$jour($this->au, 'j F Y');
    }
}
