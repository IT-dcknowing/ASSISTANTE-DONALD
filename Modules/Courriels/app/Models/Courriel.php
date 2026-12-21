<?php

namespace Modules\Courriels\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Courriels\Database\Factories\CourrielFactory;

/**
 * Message reçu dans la boîte mail du propriétaire (copie en lecture seule).
 *
 * @property int $id
 * @property string $dossier
 * @property int $uid
 * @property ?string $message_id
 * @property ?string $expediteur_nom
 * @property string $expediteur_email
 * @property ?string $destinataires
 * @property ?string $sujet
 * @property ?Carbon $recu_le
 * @property ?string $extrait
 * @property ?string $corps
 * @property ?string $resume
 */
#[Hidden(['corps'])]
class Courriel extends Model
{
    /** @use HasFactory<CourrielFactory> */
    use HasFactory;

    /** Périodes proposées à l'écran et à Donald (clé => nombre de jours). */
    public const PERIODES = ['jour' => 0, 'semaine' => 7, 'mois' => 30];

    protected $fillable = [
        'boite_mail_id', 'dossier', 'uid', 'message_id', 'expediteur_nom', 'expediteur_email', 'destinataires',
        'sujet', 'recu_le', 'extrait', 'corps', 'resume', 'pieces_jointes',
    ];

    protected function casts(): array
    {
        return [
            'uid' => 'integer',
            'recu_le' => 'datetime',
            'corps' => 'encrypted',
            'pieces_jointes' => 'array',
        ];
    }

    protected static function newFactory(): CourrielFactory
    {
        return CourrielFactory::new();
    }

    /**
     * Messages reçus depuis le début du jour, il y a N jours (0 = aujourd'hui).
     *
     * @param  Builder<self>  $requete
     */
    public function scopeRecusDepuis(Builder $requete, int $jours): void
    {
        $requete->where('recu_le', '>=', today()->subDays($jours));
    }

    public function expediteur(): string
    {
        return $this->expediteur_nom ?: $this->expediteur_email;
    }

    /**
     * Résumé de Donald, ou à défaut le début du message.
     */
    public function apercu(): string
    {
        return (string) ($this->resume ?: $this->extrait);
    }
}
