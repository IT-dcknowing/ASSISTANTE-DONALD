<?php

namespace Modules\Agenda\Outils;

use Illuminate\Support\Carbon;
use Modules\Agenda\Models\Evenement;
use Modules\Agenda\Services\CreneauxLibres;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Enums\Pole;
use Modules\Core\Models\AuditLog;

class ModifierEvenement implements OutilDonalde
{
    public function nom(): string
    {
        return 'modifier_evenement';
    }

    public function description(): string
    {
        return "Modifie directement un rendez-vous de l'agenda (identifiant obtenu via lister_agenda) : titre, pôle, début, fin, lieu, description. Pour un déplacement, donne le nouveau début : la durée est conservée si la fin n'est pas fournie. Seuls les champs fournis changent.";
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer'],
                'titre' => ['type' => 'string'],
                'pole' => ['type' => 'string', 'enum' => array_column(Pole::cases(), 'value')],
                'debut' => ['type' => 'string', 'description' => 'Date et heure ISO 8601, fuseau Africa/Abidjan'],
                'fin' => ['type' => 'string'],
                'lieu' => ['type' => 'string'],
                'description' => ['type' => 'string'],
            ],
            'required' => ['id'],
        ];
    }

    public function executer(array $parametres): array
    {
        $evenement = Evenement::query()->find($parametres['id']);
        if (! $evenement) {
            return ['ok' => false, 'erreur' => 'Rendez-vous introuvable.'];
        }

        $duree = $evenement->debut_at->diffInMinutes($evenement->finEffective());
        $evenement->fill(array_intersect_key($parametres, array_flip(['titre', 'lieu', 'description'])));

        if (isset($parametres['pole'])) {
            $evenement->pole = Pole::from($parametres['pole']);
        }
        if (isset($parametres['debut'])) {
            $evenement->debut_at = Carbon::parse($parametres['debut']);
            $evenement->fin_at = $evenement->debut_at->copy()->addMinutes((int) $duree);
        }
        if (isset($parametres['fin'])) {
            $evenement->fin_at = Carbon::parse($parametres['fin']);
        }

        if ($evenement->fin_at?->lt($evenement->debut_at)) {
            return ['ok' => false, 'erreur' => 'La fin précède le début.'];
        }
        // Déplacé sur demande : le plan du jour automatique ne doit plus y toucher.
        if ($evenement->source === Evenement::SOURCE_PLAN) {
            $evenement->source = 'donalde';
        }

        $evenement->save();
        AuditLog::noter('evenement.modifie', $evenement, ['titre' => $evenement->titre] + $parametres, 'donalde');

        return [
            'ok' => true,
            'resume' => sprintf('« %s » : %s (%s).', $evenement->titre, $evenement->debut_at->translatedFormat('l j F à H\hi'), $evenement->pole->court()),
            'conflits_creneaux_proteges' => Evenement::conflitsProteges($evenement->debut_at, $evenement->finEffective(), $evenement->id)->pluck('titre')->all(),
            'chevauche' => $evenement->toute_journee ? [] : CreneauxLibres::chevauchements($evenement->debut_at, $evenement->finEffective(), $evenement->id)->all(),
        ];
    }
}
