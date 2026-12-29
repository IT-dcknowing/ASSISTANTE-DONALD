<?php

namespace Modules\Courriels\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Autre exemplaire d'un message déjà rangé, reçu dans une seconde boîte. Sert
 * à ne pas le perdre quand la première boîte est effacée.
 *
 * @property int $id
 * @property int $courriel_id
 * @property int $boite_mail_id
 * @property string $dossier
 * @property int $uid
 */
class CopieCourriel extends Model
{
    protected $table = 'courriels_copies';

    protected $fillable = ['courriel_id', 'boite_mail_id', 'dossier', 'uid'];
}
