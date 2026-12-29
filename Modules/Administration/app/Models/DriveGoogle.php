<?php

namespace Modules\Administration\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;

/**
 * Compte Google Drive connecté (Cabinet, Personnel, etc.).
 */
#[Hidden(['client_secret', 'refresh_token'])]
class DriveGoogle extends Model
{
    protected $table = 'drives_google';

    protected $fillable = [
        'type',
        'libelle',
        'email',
        'client_id',
        'client_secret',
        'refresh_token',
        'dossier_id',
        'actif',
        'acces_refuse',
    ];

    protected function casts(): array
    {
        return [
            'client_secret' => 'encrypted',
            'refresh_token' => 'encrypted',
            'actif' => 'boolean',
            'acces_refuse' => 'boolean',
        ];
    }
}
