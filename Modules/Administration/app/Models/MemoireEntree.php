<?php

namespace Modules\Administration\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * @property ?string $cle_base
 * @property ?string $empreinte_base
 * @property string $titre
 * @property string $contenu
 *
 * Entrée de mémoire cloisonnée par catégorie et par source (compte WhatsApp, client, etc.),
 * synchronisée en fichier texte pour consultation par Donalde.
 */
class MemoireEntree extends Model
{
    protected $table = 'memoire_entrees';

    protected $fillable = ['categorie_id', 'identifiant', 'cle_base', 'empreinte_base', 'source', 'titre', 'contenu', 'fichier_txt', 'actif'];

    protected $casts = [
        'actif' => 'boolean',
    ];

    public function categorie(): BelongsTo
    {
        return $this->belongsTo(MemoireCategorie::class, 'categorie_id');
    }

    /**
     * Début du texte, sur une ligne, pour la liste.
     */
    public function extrait(): string
    {
        return Str::limit((string) preg_replace('/\s+/u', ' ', mb_substr($this->contenu, 0, 400)), 150);
    }

    /**
     * Vient du document de base, telle quelle ou corrigée depuis.
     */
    public function estDeBase(): bool
    {
        return $this->cle_base !== null;
    }

    public function estCorrigee(): bool
    {
        return $this->estDeBase() && self::empreinteDe($this->titre, $this->contenu, (string) $this->source) !== $this->empreinte_base;
    }

    public static function empreinteDe(string $titre, string $contenu, string $source): string
    {
        // Un formulaire renvoie des fins de ligne « \r\n » : ce n'est pas une correction.
        return hash('sha256', $titre."\n".$source."\n".str_replace("\r\n", "\n", trim($contenu)));
    }
}
