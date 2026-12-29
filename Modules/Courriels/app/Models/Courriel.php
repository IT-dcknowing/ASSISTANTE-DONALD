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
 * @property ?int $boite_mail_id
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
 * @property ?string $explication
 * @property list<array{nom: string, contenu: ?string, probleme: ?string}>|null $documents
 * @property int $documents_lus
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
#[Hidden(['corps', 'explication', 'documents'])]
class Courriel extends Model
{
    /** @use HasFactory<CourrielFactory> */
    use HasFactory;

    /** Périodes proposées à l'écran et à Donalde (clé => nombre de jours). */
    public const PERIODES = ['jour' => 0, 'semaine' => 7, 'mois' => 30];

    protected $fillable = [
        'boite_mail_id', 'dossier', 'uid', 'message_id', 'expediteur_nom', 'expediteur_email', 'destinataires',
        'sujet', 'recu_le', 'extrait', 'corps', 'resume', 'explication', 'documents', 'documents_lus', 'pieces_jointes',
        'repondre_a', 'automatique', 'categorie', 'categorie_corrigee', 'urgence', 'attendu', 'action', 'echeance_le', 'signal',
        'signal_extrait', 'suspect', 'suivi', 'analyse_le', 'analyse_essais', 'repondu_le', 'traite_le', 'ancien',
    ];

    protected $attributes = [
        'automatique' => false,
        'ancien' => false,
        'categorie_corrigee' => false,
        'suspect' => false,
        'suivi' => 'aucun',
        'analyse_essais' => 0,
        'documents_lus' => 0,
    ];

    protected function casts(): array
    {
        return [
            'uid' => 'integer',
            'recu_le' => 'datetime',
            'corps' => 'encrypted',
            'explication' => 'encrypted',
            'documents' => 'encrypted:array',
            'documents_lus' => 'integer',
            'pieces_jointes' => 'array',
            'automatique' => 'boolean',
            'ancien' => 'boolean',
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
     * Par échéance, la plus proche d'abord ; sans échéance ensuite, du plus au moins urgent puis du plus ancien au plus récent.
     *
     * @param  Builder<self>  $requete
     */
    public function scopeParEcheance(Builder $requete): void
    {
        $requete->orderByRaw('echeance_le is null')
            ->orderBy('echeance_le')
            ->orderByRaw("case when urgence = 'haute' then 0 when urgence = 'normale' then 1 else 2 end")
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

    /**
     * Dossier privé où sont rangés ses documents joints.
     */
    public function dossierPieces(): string
    {
        return 'courriels-pieces/'.$this->id;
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

    /**
     * « mardi 29 décembre 2026 à 14h05 »
     */
    public function recuEnClair(): string
    {
        return (string) $this->recu_le?->translatedFormat('l j F Y à H\hi');
    }

    /**
     * « Aujourd’hui », « Hier » ou « Lundi 28 décembre » : titre du groupe dans la liste.
     */
    public function jourEnClair(): string
    {
        return match (true) {
            $this->recu_le === null => 'Sans date',
            $this->recu_le->isToday() => 'Aujourd’hui',
            $this->recu_le->isYesterday() => 'Hier',
            default => ucfirst($this->recu_le->translatedFormat($this->recu_le->isCurrentYear() ? 'l j F' : 'l j F Y')),
        };
    }

    public function echeanceEnClair(): ?string
    {
        return match (true) {
            $this->echeance_le === null => null,
            $this->echeance_le->isToday() => 'pour aujourd’hui',
            $this->echeance_le->isTomorrow() => 'pour demain, '.$this->echeance_le->translatedFormat('l j F'),
            $this->echeance_le->isPast() => 'dépassée depuis le '.$this->echeance_le->translatedFormat('l j F'),
            default => $this->echeance_le->translatedFormat('l j F Y'),
        };
    }

    /**
     * Rubrique de la liste « À traiter », dans l'ordre des échéances.
     */
    public function trancheEcheance(): string
    {
        return match (true) {
            $this->echeance_le === null => 'Sans échéance',
            $this->echeance_le->lt(today()) => 'Échéance dépassée',
            $this->echeance_le->isToday() => 'Aujourd’hui',
            $this->echeance_le->lte(today()->addDays(7)) => 'Dans les 7 jours',
            default => 'Plus tard',
        };
    }

    /**
     * Ce que disent les documents joints, ou pourquoi ils n'ont pas été lus.
     *
     * @return list<string>
     */
    public function documentsEnClair(): array
    {
        return array_map(
            fn (array $d): string => $d['nom'].' : '.($d['probleme'] !== null ? "non lu ({$d['probleme']})" : ($d['contenu'] ?: 'lu')),
            $this->documents ?? [],
        );
    }

    /**
     * Tout ce qu'il faut savoir du message sans l'ouvrir : échéance, réception, explication, documents.
     */
    public function expliquer(): string
    {
        $documents = $this->documentsEnClair();

        return collect([
            ($echeance = $this->echeanceEnClair()) !== null ? "Échéance : {$echeance}." : null,
            "Reçu le {$this->recuEnClair()}, de {$this->expediteur()} ({$this->expediteur_email}).",
            $this->explication ?: $this->apercu(),
            $documents !== [] ? "Documents joints :\n- ".implode("\n- ", $documents) : null,
        ])->filter()->join("\n");
    }
}
