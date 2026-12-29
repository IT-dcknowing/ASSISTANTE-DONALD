<?php

namespace Modules\Courriels\Models;

use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Courriels\Database\Factories\CourrielFactory;
use Modules\Courriels\Enums\AttenduCourriel;
use Modules\Courriels\Enums\CategorieCourriel;
use Modules\Courriels\Enums\SignalCourriel;
use Modules\Courriels\Enums\SuiviCourriel;
use Modules\Courriels\Enums\UrgenceCourriel;

/**
 * Message reçu dans la boîte mail du propriétaire (copie en lecture seule).
 *
 * @property int $id
 * @property string $dossier
 * @property int $uid
 * @property ?string $message_id
 * @property ?string $expediteur_nom
 * @property string $expediteur_email
 * @property ?string $repondre_a
 * @property ?string $destinataires
 * @property ?string $sujet
 * @property ?Carbon $recu_le
 * @property ?string $extrait
 * @property ?string $corps
 * @property ?string $resume
 * @property bool $automatique
 * @property ?CategorieCourriel $categorie
 * @property bool $categorie_corrigee
 * @property ?UrgenceCourriel $urgence
 * @property ?AttenduCourriel $attendu
 * @property ?string $action
 * @property ?Carbon $echeance_le
 * @property ?SignalCourriel $signal
 * @property ?string $signal_extrait
 * @property bool $suspect
 * @property SuiviCourriel $suivi
 * @property ?Carbon $analyse_le
 * @property int $analyse_essais
 * @property ?Carbon $repondu_le
 * @property ?Carbon $traite_le
 */
#[Hidden(['corps'])]
class Courriel extends Model
{
    /** @use HasFactory<CourrielFactory> */
    use HasFactory;

    /** Périodes proposées à l'écran et à Donalde (clé => nombre de jours). */
    public const PERIODES = ['jour' => 0, 'semaine' => 7, 'mois' => 30];

    protected $fillable = [
        'boite_mail_id', 'dossier', 'uid', 'message_id', 'expediteur_nom', 'expediteur_email', 'destinataires',
        'sujet', 'recu_le', 'extrait', 'corps', 'resume', 'pieces_jointes',
        'repondre_a', 'automatique', 'categorie', 'categorie_corrigee', 'urgence', 'attendu', 'action', 'echeance_le', 'signal',
        'signal_extrait', 'suspect', 'suivi', 'analyse_le', 'analyse_essais', 'repondu_le', 'traite_le',
    ];

    protected $attributes = [
        'automatique' => false,
        'categorie_corrigee' => false,
        'suspect' => false,
        'suivi' => 'aucun',
        'analyse_essais' => 0,
    ];

    protected function casts(): array
    {
        return [
            'uid' => 'integer',
            'recu_le' => 'datetime',
            'corps' => 'encrypted',
            'pieces_jointes' => 'array',
            'automatique' => 'boolean',
            'categorie' => CategorieCourriel::class,
            'categorie_corrigee' => 'boolean',
            'urgence' => UrgenceCourriel::class,
            'attendu' => AttenduCourriel::class,
            'echeance_le' => 'date',
            'signal' => SignalCourriel::class,
            'suspect' => 'boolean',
            'suivi' => SuiviCourriel::class,
            'analyse_le' => 'datetime',
            'repondu_le' => 'datetime',
            'traite_le' => 'datetime',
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

    /**
     * Courriels qui attendent encore quelque chose du propriétaire.
     *
     * @param  Builder<self>  $requete
     */
    public function scopeATraiter(Builder $requete): void
    {
        $requete->where('suivi', SuiviCourriel::ATraiter->value);
    }

    /**
     * Courriels sur lesquels le propriétaire a une décision à prendre : demande
     * ouverte, ou proposition récente de Donalde.
     *
     * @param  Builder<self>  $requete
     */
    public function scopeADecider(Builder $requete): void
    {
        $requete->where(fn (Builder $q) => $q
            ->where('suivi', SuiviCourriel::ATraiter->value)
            ->orWhere(fn (Builder $q) => $q
                ->where('recu_le', '>=', now()->subDays(14))
                ->whereHas('propositions', fn (Builder $p) => $p->enAttente())));
    }

    /**
     * Les plus pressés d'abord : signal ou urgence haute, puis échéance, puis ancienneté.
     *
     * @param  Builder<self>  $requete
     */
    public function scopeParUrgence(Builder $requete): void
    {
        $requete->orderByRaw("case when urgence = 'haute' then 0 when urgence = 'normale' then 1 else 2 end")
            ->orderByRaw('echeance_le is null')
            ->orderBy('echeance_le')
            ->orderBy('recu_le');
    }

    /**
     * @return HasMany<PropositionCourriel, $this>
     */
    public function propositions(): HasMany
    {
        return $this->hasMany(PropositionCourriel::class);
    }

    /**
     * Objet sans les préfixes de réponse ou de transfert, pour rapprocher un échange.
     */
    public static function normaliserSujet(?string $sujet): string
    {
        $sujet = (string) preg_replace('/^(\s*(re|ré|rép|tr|fwd?|aw|wg)\s*(\[\d+\])?\s*:)+/iu', '', (string) $sujet);

        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $sujet)));
    }

    /**
     * Adresse à laquelle répondre (Reply-To s'il diffère de l'expéditeur).
     */
    public function adresseDeReponse(): string
    {
        return $this->repondre_a ?: $this->expediteur_email;
    }

    /**
     * L'expéditeur lit-il les réponses ? (« noreply », « ne-pas-repondre »…)
     */
    public function accepteUneReponse(): bool
    {
        $adresse = $this->adresseDeReponse();

        return filter_var($adresse, FILTER_VALIDATE_EMAIL) !== false
            && ! preg_match('/^(no-?_?reply|do-?not-?reply|ne-?pas-?repondre|mailer-daemon|postmaster)/i', $adresse);
    }

    /**
     * Clé de ce courriel dans le suivi général de Donalde.
     */
    public function clePoint(): string
    {
        return 'courriel:'.$this->id;
    }

    public function expediteur(): string
    {
        return $this->expediteur_nom ?: $this->expediteur_email;
    }

    /**
     * Résumé de Donalde, ou à défaut le début du message.
     */
    public function apercu(): string
    {
        return (string) ($this->resume ?: $this->extrait);
    }
}
