<?php

namespace Modules\Courriels\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * Configuration d'une boîte mail IMAP (Mail DCK ou Mail Google).
 */
#[Hidden(['mot_de_passe', 'oauth_refresh_token'])]
class BoiteMailConfig extends Model
{
    public const LIMITE = 50;

    protected $table = 'boites_mail';

    protected $fillable = [
        'fournisseur',
        'libelle',
        'serveur',
        'port',
        'identifiant',
        'mot_de_passe',
        'oauth_refresh_token',
        'dossier',
        'actif',
        'derniere_releve_at',
    ];

    protected function casts(): array
    {
        return [
            'mot_de_passe' => 'encrypted',
            'oauth_refresh_token' => 'encrypted',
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
     * @return array{serveur: string, port: int, identifiant: string, mot_de_passe: ?string, oauth_refresh_token: ?string, dossier: string, delai: int}
     */
    public function versConfigImap(): array
    {
        return [
            'serveur' => $this->serveur,
            'port' => $this->port ?: 993,
            'identifiant' => $this->identifiant,
            'mot_de_passe' => $this->mot_de_passe,
            'oauth_refresh_token' => $this->oauth_refresh_token,
            'dossier' => $this->dossier ?: 'INBOX',
            'delai' => 15,
        ];
    }
}
