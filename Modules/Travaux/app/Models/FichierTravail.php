<?php

namespace Modules\Travaux\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Assistant\Services\VueFichier;
use Modules\Assistant\Support\TypeFichier;

/**
 * Fichier d'un travail, conservé sur le disque privé : déposé par l'utilisateur
 * (entrée) ou produit par Donalde (sortie).
 *
 * @property int $id
 * @property int $travail_id
 * @property string $sens
 * @property string $nom
 * @property string $chemin
 * @property ?string $mime
 * @property int $taille
 * @property ?string $fichier_distant
 */
class FichierTravail extends Model
{
    public const ENTREE = 'entree';

    public const SORTIE = 'sortie';

    protected $table = 'fichiers_travail';

    protected $fillable = ['travail_id', 'sens', 'nom', 'chemin', 'mime', 'taille', 'fichier_distant'];

    protected $hidden = ['chemin', 'fichier_distant'];

    protected function casts(): array
    {
        return ['taille' => 'integer'];
    }

    /**
     * @return BelongsTo<Travail, $this>
     */
    public function travail(): BelongsTo
    {
        return $this->belongsTo(Travail::class);
    }

    /**
     * Ce qu'il faut au volet de la discussion pour montrer ce fichier, ou null s'il se télécharge seulement.
     *
     * @return array{nom: string, vue: string, url: string, voir: string, page: ?string}|null
     */
    public function pourLeVolet(): ?array
    {
        $vue = VueFichier::de($this->nom, (string) $this->mime, $this->taille);
        $voir = route('travaux.fichier', ['travail' => $this->travail_id, 'fichier' => $this->id, 'apercu' => 1]);

        return $vue === null ? null : [
            'nom' => $this->nom,
            'vue' => $vue,
            'url' => route('travaux.fichier', ['travail' => $this->travail_id, 'fichier' => $this->id]),
            'voir' => $voir,
            'page' => TypeFichier::estPage($this->nom) ? $voir : null,
        ];
    }

    public function tailleAffichee(): string
    {
        return match (true) {
            $this->taille >= 1048576 => number_format($this->taille / 1048576, 1, ',', ' ').' Mo',
            $this->taille >= 1024 => number_format($this->taille / 1024, 0, ',', ' ').' Ko',
            default => $this->taille.' o',
        };
    }
}
