<?php

namespace Modules\Integrations\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Taches\Models\Tache;

/**
 * Lien entre une tâche de Donalde et sa copie dans TASKFLOW.
 *
 * @property int $id
 * @property int $tache_id
 * @property ?int $taskflow_id
 * @property string $etat
 * @property bool $expresse
 * @property ?list<string> $noms
 * @property ?list<array{id: int, nom: string}> $responsables
 * @property ?array{ici: array<string, mixed>, la_bas: array<string, mixed>} $reference
 * @property ?string $erreur
 * @property int $essais
 * @property ?Carbon $tentee_at
 * @property ?Carbon $prochain_essai_at
 * @property ?Tache $tache
 */
class TacheTaskFlow extends Model
{
    public const A_ENVOYER = 'a_envoyer';

    public const LIEE = 'liee';

    public const A_RETIRER = 'a_retirer';

    public const RETIREE = 'retiree';

    /** N'est plus dans TASKFLOW alors que Donalde l'a encore. */
    public const DISPARUE = 'disparue';

    /** TASKFLOW, ou un nom inconnu, empêche l'envoi : il faut une décision. */
    public const REFUSEE = 'refusee';

    /** À garder dans Donalde, sur demande. */
    public const EXCLUE = 'exclue';

    protected $table = 'taches_taskflow';

    protected $fillable = ['tache_id', 'taskflow_id', 'etat', 'expresse', 'noms', 'responsables', 'reference', 'erreur', 'essais', 'tentee_at', 'prochain_essai_at'];

    protected function casts(): array
    {
        return [
            'taskflow_id' => 'integer',
            'expresse' => 'boolean',
            'noms' => 'array',
            'responsables' => 'array',
            'reference' => 'array',
            'essais' => 'integer',
            'tentee_at' => 'datetime',
            'prochain_essai_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Tache, $this>
     */
    public function tache(): BelongsTo
    {
        return $this->belongsTo(Tache::class)->withTrashed();
    }
}
