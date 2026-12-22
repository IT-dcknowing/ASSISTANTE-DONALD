<?php

namespace Modules\Messages\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Contacts\Models\Contact;
use Modules\Messages\Database\Factories\EnvoiFactory;
use Modules\Messages\Enums\StatutEnvoi;
use Modules\Tiers\Models\Tiers;

/**
 * Message préparé pour un correspondant (e-mail, SMS ou WhatsApp), validé par l'utilisateur puis envoyé.
 *
 * @property int $id
 * @property string $canal
 * @property ?string $destinataire_nom
 * @property string $destinataire_adresse
 * @property ?int $tiers_id
 * @property ?int $contact_id
 * @property string $objet
 * @property string $corps
 * @property StatutEnvoi $statut
 * @property string $prepare_par
 * @property ?int $conversation_id
 * @property ?int $message_proposition_id
 * @property ?int $message_validation_id
 * @property ?int $valide_par
 * @property ?Carbon $valide_le
 * @property ?Carbon $envoye_le
 * @property ?string $erreur
 * @property Carbon $created_at
 */
class Envoi extends Model
{
    /** @use HasFactory<EnvoiFactory> */
    use HasFactory;

    protected $table = 'envois';

    protected $fillable = [
        'canal', 'destinataire_nom', 'destinataire_adresse', 'tiers_id', 'contact_id', 'objet', 'corps', 'statut',
        'prepare_par', 'conversation_id', 'message_proposition_id', 'message_validation_id', 'valide_par',
        'valide_le', 'envoye_le', 'erreur',
    ];

    protected $attributes = ['canal' => 'mail', 'statut' => 'a_valider', 'prepare_par' => 'donalde'];

    protected function casts(): array
    {
        return [
            'statut' => StatutEnvoi::class,
            'corps' => 'encrypted',
            'valide_le' => 'datetime',
            'envoye_le' => 'datetime',
        ];
    }

    protected static function newFactory(): EnvoiFactory
    {
        return EnvoiFactory::new();
    }

    /**
     * @return BelongsTo<Tiers, $this>
     */
    public function tiers(): BelongsTo
    {
        return $this->belongsTo(Tiers::class);
    }

    /**
     * @return BelongsTo<Contact, $this>
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function validePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'valide_par');
    }

    public function destinataire(): string
    {
        return $this->destinataire_nom
            ? "{$this->destinataire_nom} <{$this->destinataire_adresse}>"
            : $this->destinataire_adresse;
    }

    public function estModifiable(): bool
    {
        return in_array($this->statut, StatutEnvoi::expediables(), true);
    }
}
