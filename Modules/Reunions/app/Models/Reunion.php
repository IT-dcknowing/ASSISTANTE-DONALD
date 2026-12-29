<?php

namespace Modules\Reunions\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Enums\Pole;
use Modules\Core\Models\AuditLog;
use Modules\Reunions\Database\Factories\ReunionFactory;
use Modules\Reunions\Enums\StatutReunion;
use Modules\Taches\Models\Tache;
use Throwable;

/**
 * Une réunion suivie par Donalde : transcription, puis compte rendu.
 *
 * @property int $id
 * @property string $titre
 * @property Pole $pole
 * @property ?string $participants
 * @property StatutReunion $statut
 * @property string $mode_transcription
 * @property Carbon $debut_at
 * @property ?Carbon $fin_at
 * @property ?array{contexte?: string, participants?: list<string>, points?: list<string>, decisions?: list<string>, actions?: list<array{qui?: ?string, quoi: string, echeance?: ?string}>, suspens?: list<string>, prochaine_etape?: ?string, texte?: string} $rapport
 * @property ?Carbon $rapport_at
 * @property ?Carbon $taches_creees_at
 */
class Reunion extends Model
{
    /** @use HasFactory<ReunionFactory> */
    use HasFactory;

    protected $fillable = ['user_id', 'titre', 'pole', 'participants', 'statut', 'mode_transcription', 'debut_at', 'fin_at', 'rapport', 'rapport_at', 'taches_creees_at'];

    protected $attributes = ['statut' => 'en_cours', 'mode_transcription' => 'navigateur', 'pole' => 'cabinet'];

    protected function casts(): array
    {
        return [
            'pole' => Pole::class,
            'statut' => StatutReunion::class,
            'debut_at' => 'datetime',
            'fin_at' => 'datetime',
            'rapport' => 'array',
            'rapport_at' => 'datetime',
            'taches_creees_at' => 'datetime',
        ];
    }

    protected static function newFactory(): ReunionFactory
    {
        return ReunionFactory::new();
    }

    /**
     * @return HasMany<SegmentReunion, $this>
     */
    public function segments(): HasMany
    {
        return $this->hasMany(SegmentReunion::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function estEnCours(): bool
    {
        return $this->statut === StatutReunion::EnCours;
    }

    /**
     * Ce dont l'enregistreur du navigateur a besoin pour suivre la réunion,
     * quelle que soit la page ouverte.
     *
     * @return array{id: int, titre: string, urlPage: string, urlSegments: string, urlAudio: ?string, urlTerminer: string, debut: string, derniereSequence: int}
     */
    public function configurationEnregistreur(): array
    {
        return [
            'id' => $this->id,
            'titre' => $this->titre,
            'urlPage' => route('reunions.show', $this),
            'urlSegments' => route('reunions.segments', $this),
            'urlAudio' => $this->mode_transcription === SegmentReunion::SERVEUR ? route('reunions.audio', $this) : null,
            'urlTerminer' => route('reunions.terminer', $this),
            'debut' => $this->debut_at->toIso8601String(),
            'derniereSequence' => (int) $this->segments()->where('source', SegmentReunion::NAVIGATEUR)->max('sequence'),
        ];
    }

    /**
     * Dossier privé des morceaux audio en attente de transcription.
     */
    public function dossierAudio(): string
    {
        return 'reunions/'.$this->id;
    }

    /**
     * Fichiers audio conservés pour cette réunion (archivés + en cours).
     *
     * @return list<string>
     */
    public function fichiersAudio(): array
    {
        $disque = Storage::disk('local');
        $fichiers = array_merge(
            $disque->files($this->dossierAudio().'/enregistrements'),
            $disque->files($this->dossierAudio()),
        );
        natsort($fichiers);

        return array_values($fichiers);
    }

    /**
     * Durée lisible (« 2 h 05 », « 12 min »).
     */
    public function duree(): string
    {
        $minutes = (int) $this->debut_at->diffInMinutes($this->fin_at ?? now());

        return $minutes >= 60 ? intdiv($minutes, 60).' h '.sprintf('%02d', $minutes % 60) : $minutes.' min';
    }

    /**
     * Transcription retenue pour le rapport : les morceaux transcrits par le
     * serveur priment ; les phrases du navigateur comblent les périodes
     * qu'ils ne couvrent pas (morceau perdu, transcription serveur absente).
     *
     * @return Collection<int, SegmentReunion>
     */
    public function transcriptionRetenue(): Collection
    {
        $segments = $this->segments()->orderBy('debut_seconde')->orderBy('id')->get();
        $serveur = $segments->where('source', SegmentReunion::SERVEUR);

        if ($serveur->isEmpty()) {
            return $segments->values();
        }

        $couverts = $serveur->map(fn (SegmentReunion $s): array => [$s->debut_seconde, $s->debut_seconde + max(1, (int) $s->duree_seconde)]);

        return $segments
            ->filter(fn (SegmentReunion $s): bool => $s->source === SegmentReunion::SERVEUR
                || ! $couverts->contains(fn (array $periode): bool => $s->debut_seconde >= $periode[0] && $s->debut_seconde < $periode[1]))
            ->sortBy('debut_seconde')
            ->values();
    }

    /**
     * Transcription retenue, en texte horodaté.
     */
    public function texteTranscription(): string
    {
        return $this->transcriptionRetenue()
            ->map(fn (SegmentReunion $s): string => '['.$s->horodatage().'] '.trim($s->texte))
            ->join("\n");
    }

    /**
     * Actions du compte rendu.
     *
     * @return list<array{qui?: ?string, quoi: string, echeance?: ?string}>
     */
    public function actions(): array
    {
        return array_values(array_filter(
            (array) ($this->rapport['actions'] ?? []),
            fn (mixed $action): bool => is_array($action) && filled($action['quoi'] ?? null),
        ));
    }

    /**
     * Transforme les actions du compte rendu en tâches, une seule fois.
     *
     * @return int Nombre de tâches créées
     */
    public function creerTaches(): int
    {
        if ($this->taches_creees_at !== null) {
            return 0;
        }

        $actions = $this->actions();
        foreach ($actions as $action) {
            $echeance = self::dateAction($action['echeance'] ?? null);

            Tache::query()->create([
                'titre' => mb_substr($action['quoi'], 0, 250),
                'pole' => $this->pole,
                'interlocuteur' => filled($action['qui'] ?? null) ? mb_substr((string) $action['qui'], 0, 150) : null,
                'echeance_at' => $echeance,
                'description' => 'Issue de la réunion « '.$this->titre.' » du '.$this->debut_at->format('d/m/Y').'.'
                    .($echeance === null && filled($action['echeance'] ?? null) ? ' Échéance évoquée : '.$action['echeance'].'.' : ''),
                'source' => 'reunion',
                'reference_externe' => 'reunion:'.$this->id,
            ]);
        }

        $this->update(['taches_creees_at' => now()]);
        AuditLog::noter('reunion.taches_creees', $this, ['nombre' => count($actions)]);

        return count($actions);
    }

    private static function dateAction(?string $texte): ?Carbon
    {
        if (blank($texte) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($texte))) {
            return null;
        }

        try {
            return Carbon::createFromFormat('Y-m-d', trim($texte))->setTime(12, 0);
        } catch (Throwable) {
            return null;
        }
    }
}
