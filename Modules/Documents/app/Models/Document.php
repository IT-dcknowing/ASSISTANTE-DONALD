<?php

namespace Modules\Documents\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Documents\Enums\Espace;
use Modules\Documents\Support\Texte;

/**
 * Fiche d'un document reçu, donné ou créé. Le fichier lui-même reste à sa place
 * d'arrivée (courriel, discussion, travail) : « chemin » le désigne, sans copie.
 *
 * @property int $id
 * @property Espace $espace
 * @property ?int $dossier_id
 * @property string $source
 * @property ?int $source_id
 * @property int $source_indice
 * @property string $origine
 * @property string $nom
 * @property ?string $mime
 * @property int $taille
 * @property string $chemin
 * @property ?string $auteur
 * @property ?string $auteur_email
 * @property ?string $objet
 * @property bool $suspect
 * @property bool $range_a_la_main
 * @property Carbon $arrive_le
 * @property-read ?DossierDocuments $dossier
 */
class Document extends Model
{
    public const COURRIEL = 'courriel';

    public const DISCUSSION = 'discussion';

    public const TRAVAIL = 'travail';

    /** Excel joint, puis rempli sur ordre. */
    public const REMPLI = 'rempli';

    /** Gardé après la suppression de la discussion ou du travail d'où il vient. */
    public const GARDE = 'garde';

    public const ORIGINES = ['recu' => 'Reçus par mail', 'donne' => 'Donnés à Donalde', 'cree' => 'Créés par Donalde'];

    protected $fillable = [
        'espace', 'dossier_id', 'source', 'source_id', 'source_indice', 'origine', 'nom', 'mime', 'taille', 'chemin',
        'auteur', 'auteur_email', 'objet', 'suspect', 'range_a_la_main', 'arrive_le',
    ];

    protected $hidden = ['chemin'];

    protected function casts(): array
    {
        return [
            'espace' => Espace::class,
            'source_indice' => 'integer',
            'taille' => 'integer',
            'suspect' => 'boolean',
            'range_a_la_main' => 'boolean',
            'arrive_le' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(fn (self $document) => $document->setAttribute('recherche', Texte::simplifier("{$document->nom} {$document->auteur} {$document->auteur_email} {$document->objet}")));
    }

    /**
     * @return BelongsTo<DossierDocuments, $this>
     */
    public function dossier(): BelongsTo
    {
        return $this->belongsTo(DossierDocuments::class, 'dossier_id');
    }

    /**
     * Chaque mot se trouve dans le nom du document, son expéditeur, son objet, ou le nom de son dossier.
     *
     * @param  Builder<self>  $requete
     */
    public function scopeQuiCitent(Builder $requete, string $texte): void
    {
        foreach (array_slice(array_filter(explode(' ', Texte::simplifier($texte)), fn (string $m): bool => $m !== ''), 0, 8) as $mot) {
            $requete->where(fn (Builder $q) => $q->where('recherche', 'like', "%{$mot}%")
                ->orWhereHas('dossier', fn (Builder $d) => $d->where('recherche', 'like', "%{$mot}%")));
        }
    }

    /**
     * « Clients › SOTRA »
     */
    public function emplacement(): string
    {
        return $this->espace->libelle().($this->dossier ? ' › '.$this->dossier->nom : '');
    }

    /**
     * « Awa Koné, par mail » ou « Créé par Donalde ».
     */
    public function provenance(): string
    {
        return match ($this->origine) {
            'recu' => 'De '.($this->auteur ?: $this->auteur_email ?: 'expéditeur inconnu'),
            'cree' => 'Créé par Donalde',
            default => 'Donné à Donalde',
        };
    }
}
