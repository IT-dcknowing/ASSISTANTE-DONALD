<?php

namespace Modules\Courriels\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * Configuration d'une boîte mail IMAP (Mail DCK ou Mail Google).
 */
#[Hidden(['mot_de_passe'])]
class BoiteMailConfig extends Model
{
    public const LIMITE = 4;

    protected $table = 'boites_mail';

    protected $fillable = [
        'fournisseur',
        'libelle',
        'serveur',
        'port',
        'identifiant',
        'mot_de_passe',
        'dossier',
        'actif',
        'derniere_releve_at',
    ];

    protected function casts(): array
    {
        return [
            'mot_de_passe' => 'encrypted',
            'actif' => 'boolean',
            'port' => 'integer',
            'derniere_releve_at' => 'datetime',
        ];
    }

    public function dossierCle(): string
    {
        return 'b'.$this->id.':'.($this->dossier ?: 'INBOX');
    }

    /**
     * @return array{serveur: string, port: int, identifiant: string, mot_de_passe: string, dossier: string, delai: int}
     */
    public function versConfigImap(): array
    {
        return [
            'serveur' => $this->serveur,
            'port' => $this->port ?: 993,
            'identifiant' => $this->identifiant,
            'mot_de_passe' => (string) $this->mot_de_passe,
            'dossier' => $this->dossier ?: 'INBOX',
            'delai' => 15,
        ];
    }
}
