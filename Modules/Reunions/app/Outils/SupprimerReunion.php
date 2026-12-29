<?php

namespace Modules\Reunions\Outils;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Support\OutilControle;
use Modules\Reunions\Models\Reunion;

/**
 * L'enregistrement et la transcription partent avec la réunion : elle est
 * toujours montrée avant d'être supprimée.
 *
 * @extends OutilControle<Reunion>
 */
class SupprimerReunion extends OutilControle
{
    public function nom(): string
    {
        return 'supprimer_reunion';
    }

    public function description(): string
    {
        return 'Supprime définitivement une ou plusieurs réunions enregistrées, avec leur audio, leur transcription et leur compte rendu (identifiants obtenus via lire_reunions). Appelle dès que la suppression est demandée : l’outil renvoie ce qu’il faut faire confirmer. Un rendez-vous de l’agenda se supprime avec supprimer_evenement.';
    }

    protected function noms(): array
    {
        return ['réunion', 'réunions'];
    }

    protected function requete(): Builder
    {
        return Reunion::query();
    }

    protected function titre(Model $element): string
    {
        return $element->titre;
    }

    protected function decrire(Model $element): string
    {
        return "réunion « {$element->titre} » du ".$element->debut_at->translatedFormat('j F Y').', avec son audio, sa transcription et son compte rendu';
    }

    protected function toujoursMontrer(Model $element): bool
    {
        return true;
    }

    protected function empechement(Model $element): ?string
    {
        return $element->estEnCours() ? "La réunion « {$element->titre} » est en cours : termine-la d’abord." : null;
    }

    protected function journal(): string
    {
        return 'reunion.supprimee';
    }

    protected function agir(Model $element): void
    {
        Storage::disk('local')->deleteDirectory($element->dossierAudio());
        $element->delete();
    }
}
