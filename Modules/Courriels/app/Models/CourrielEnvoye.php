<?php

namespace Modules\Courriels\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * En-têtes d'un message parti d'une boîte du propriétaire (jamais son texte) :
 * sert seulement à savoir à quels courriels il a déjà répondu.
 *
 * @property int $id
 * @property string $dossier
 * @property int $uid
 * @property ?string $en_reponse_a
 * @property ?string $destinataires
 * @property ?string $sujet
 * @property ?Carbon $envoye_le
 */
class CourrielEnvoye extends Model
{
    protected $table = 'courriels_envoyes';

    protected $fillable = ['dossier', 'uid', 'en_reponse_a', 'destinataires', 'sujet', 'envoye_le'];

    protected function casts(): array
    {
        return ['uid' => 'integer', 'envoye_le' => 'datetime'];
    }

    /**
     * Ce message répond-il au courriel ? Un transfert (TR:, Fwd:) n'est pas une réponse.
     */
    public function repondA(Courriel $courriel): bool
    {
        if ($this->envoye_le === null || $courriel->recu_le === null || $this->envoye_le->lte($courriel->recu_le)) {
            return false;
        }
        if (preg_match('/^\s*(tr|fwd?|wg)\s*:/i', (string) $this->sujet)) {
            return false;
        }
        if (filled($courriel->message_id) && str_contains((string) $this->en_reponse_a, $courriel->message_id)) {
            return true;
        }

        $sujet = Courriel::normaliserSujet($courriel->sujet);

        return $sujet !== ''
            && $sujet === Courriel::normaliserSujet($this->sujet)
            && Str::contains(mb_strtolower((string) $this->destinataires), [mb_strtolower($courriel->expediteur_email), mb_strtolower($courriel->adresseDeReponse())]);
    }
}
