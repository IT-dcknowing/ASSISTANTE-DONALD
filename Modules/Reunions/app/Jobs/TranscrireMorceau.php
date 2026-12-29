<?php

namespace Modules\Reunions\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Assistant\Contracts\Transcription;
use Modules\Reunions\Models\SegmentReunion;
use Throwable;

/**
 * Transcrit un morceau audio d'une réunion côté serveur, puis supprime le
 * fichier : seule la transcription est conservée.
 */
class TranscrireMorceau implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(
        public int $reunionId,
        public int $sequence,
        public string $chemin,
        public int $debutSeconde,
        public int $dureeSeconde,
    ) {}

    public function handle(Transcription $transcription): void
    {
        $disque = Storage::disk('local');

        if (! $disque->exists($this->chemin)) {
            return;
        }

        $texte = trim($transcription->transcrire($disque->path($this->chemin)));

        if ($texte !== '') {
            SegmentReunion::query()->updateOrCreate(
                ['reunion_id' => $this->reunionId, 'source' => SegmentReunion::SERVEUR, 'sequence' => $this->sequence],
                ['debut_seconde' => $this->debutSeconde, 'duree_seconde' => $this->dureeSeconde, 'texte' => $texte],
            );
        }

        $archive = "reunions/{$this->reunionId}/enregistrements/".basename($this->chemin);
        if (! $disque->exists($archive)) {
            $disque->move($this->chemin, $archive);
        } else {
            $disque->delete($this->chemin);
        }
    }

    /**
     * Échec définitif : le fichier est supprimé, la transcription du navigateur couvre ce passage.
     */
    public function failed(?Throwable $exception): void
    {
        Log::warning('Donalde : morceau de réunion non transcrit', ['reunion' => $this->reunionId, 'sequence' => $this->sequence, 'message' => $exception?->getMessage()]);
        $disque = Storage::disk('local');
        $archive = "reunions/{$this->reunionId}/enregistrements/".basename($this->chemin);
        if ($disque->exists($this->chemin) && ! $disque->exists($archive)) {
            $disque->move($this->chemin, $archive);
        } else {
            $disque->delete($this->chemin);
        }
    }
}
