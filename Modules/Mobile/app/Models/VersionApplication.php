<?php

namespace Modules\Mobile\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Version de l'application Android déposée par le super administrateur.
 *
 * @property int $id
 * @property string $version
 * @property int $code_version
 * @property ?string $notes
 * @property string $fichier
 * @property int $taille
 * @property string $sha256
 * @property bool $publiee
 * @property bool $obligatoire
 * @property int $telechargements
 */
class VersionApplication extends Model
{
    protected $table = 'versions_application';

    protected $fillable = ['version', 'code_version', 'notes', 'fichier', 'taille', 'sha256', 'publiee', 'obligatoire', 'publie_par'];

    protected function casts(): array
    {
        return ['publiee' => 'boolean', 'obligatoire' => 'boolean', 'code_version' => 'integer', 'taille' => 'integer', 'telechargements' => 'integer'];
    }

    public static function courante(): ?self
    {
        return self::query()->where('publiee', true)->orderByDesc('code_version')->first();
    }

    /**
     * @param  Builder<self>  $requete
     */
    public function scopePubliees(Builder $requete): void
    {
        $requete->where('publiee', true);
    }

    public function nomFichier(): string
    {
        return 'assistante-donalde-'.preg_replace('/[^0-9A-Za-z.\-]/', '', $this->version).'.apk';
    }

    public function tailleLisible(): string
    {
        return number_format($this->taille / 1048576, 1, ',', ' ').' Mo';
    }
}
