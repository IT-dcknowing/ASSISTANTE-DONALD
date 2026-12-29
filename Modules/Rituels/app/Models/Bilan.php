<?php

namespace Modules\Rituels\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Bilan d'un mois, tel qu'il était quand il a été fait.
 *
 * @property int $id
 * @property string $mois AAAA-MM
 * @property string $origine
 * @property array<string, mixed> $contenu
 * @property Carbon $fait_le
 * @property ?Carbon $vu_le
 * @property ?string $envoye_a
 * @property ?Carbon $envoye_le
 * @property ?string $erreur_envoi
 */
class Bilan extends Model
{
    public const PREMIER = 'premier';

    public const FIN_DE_MOIS = 'fin_de_mois';

    public const DEMANDE = 'demande';

    protected $table = 'bilans';

    protected $fillable = ['mois', 'origine', 'contenu', 'fait_le', 'vu_le', 'envoye_a', 'envoye_le', 'erreur_envoi'];

    protected function casts(): array
    {
        return ['contenu' => 'encrypted:array', 'fait_le' => 'datetime', 'vu_le' => 'datetime', 'envoye_le' => 'datetime'];
    }

    public function debut(): Carbon
    {
        return Carbon::createFromFormat('!Y-m', $this->mois);
    }

    /**
     * « décembre 2026 »
     */
    public function moisEnClair(): string
    {
        return $this->debut()->translatedFormat('F Y');
    }

    public function titre(): string
    {
        $mois = $this->moisEnClair();

        return 'Bilan '.(preg_match('/^[aeiouyéèêâîôûh]/iu', $mois) === 1 ? 'd’' : 'de ').$mois;
    }

    /**
     * Fait avant la fin du mois : la suite n'y est pas.
     */
    public function enCoursDeMois(): bool
    {
        return $this->fait_le->lt($this->debut()->endOfMonth());
    }

    public function periodeEnClair(): string
    {
        $fin = $this->enCoursDeMois() ? $this->fait_le : $this->debut()->endOfMonth();

        return 'du 1er au '.$fin->translatedFormat('j F Y');
    }

    public function nomDuFichier(): string
    {
        return "Bilan-{$this->mois}.pdf";
    }

    /**
     * La synthèse se rédige encore ; au-delà de cinq minutes, elle ne viendra plus.
     */
    public function seRedige(): bool
    {
        return ($this->contenu['redaction'] ?? null) === 'en_cours' && $this->fait_le->gt(now()->subMinutes(5));
    }
}
