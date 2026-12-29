<?php

namespace Modules\Core\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Réglages modifiables depuis l'application (heures des rituels, seuils…).
 *
 * @property string $cle
 * @property mixed $valeur
 */
class Setting extends Model
{
    protected $table = 'reglages';

    protected $primaryKey = 'cle';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['cle', 'valeur'];

    protected function casts(): array
    {
        return ['valeur' => 'json'];
    }

    public static function lire(string $cle, mixed $defaut = null): mixed
    {
        try {
            $valeurs = Cache::rememberForever('donalde.reglages', fn () => static::query()->pluck('valeur', 'cle')->all());
        } catch (\Throwable) {
            return $defaut;
        }

        return array_key_exists($cle, $valeurs) ? $valeurs[$cle] : $defaut;
    }

    public static function ecrire(string $cle, mixed $valeur): void
    {
        static::query()->updateOrCreate(['cle' => $cle], ['valeur' => $valeur]);
        self::oublierCache();
    }

    /** Après un changement fait sans passer par ecrire(). */
    public static function oublierCache(): void
    {
        Cache::forget('donalde.reglages');
    }
}
