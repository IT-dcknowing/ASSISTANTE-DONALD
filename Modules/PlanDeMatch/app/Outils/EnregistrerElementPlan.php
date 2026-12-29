<?php

namespace Modules\PlanDeMatch\Outils;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Enums\Pole;
use Modules\Core\Models\AuditLog;
use Modules\PlanDeMatch\Models\Objectif;
use Modules\PlanDeMatch\Models\Projet;
use Modules\PlanDeMatch\Models\Routine;

/**
 * Création et modification dans le plan de match, avec les mêmes limites qu'à
 * l'écran : trois projets actifs par domaine, une seule routine en test.
 */
class EnregistrerElementPlan implements OutilDonalde
{
    private const MODELES = ['objectif' => Objectif::class, 'projet' => Projet::class, 'routine' => Routine::class];

    public function nom(): string
    {
        return 'enregistrer_element_plan';
    }

    public function description(): string
    {
        return 'Crée un objectif, un projet ou une routine du plan de match, ou le modifie si id est fourni (identifiant obtenu via consulter_plan). Seuls les champs fournis changent. Au plus trois projets actifs par domaine et une routine en test à la fois : l’outil dit s’il a dû mettre l’élément en attente.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'type' => ['type' => 'string', 'enum' => array_keys(self::MODELES)],
                'id' => ['type' => 'integer', 'description' => 'Absent pour une création'],
                'intitule' => ['type' => 'string'],
                'pole' => ['type' => 'string', 'enum' => array_column(Pole::cases(), 'value')],
                'etat' => ['type' => 'string', 'description' => 'Objectif : '.implode(', ', array_keys(Objectif::ETATS)).'. Projet : '.implode(', ', array_keys(Projet::ETATS)).'. Routine : '.implode(', ', array_keys(Routine::ETATS)).'.'],
                'raison' => ['type' => 'string', 'description' => 'Raison du changement, gardée dans l’historique'],
                'indicateur' => ['type' => 'string', 'description' => 'Objectif : indicateur mesurable'],
                'echeance' => ['type' => 'string', 'description' => 'Objectif : AAAA-MM-JJ'],
                'objectif_id' => ['type' => 'integer', 'description' => 'Projet : objectif servi'],
                'prochaine_action' => ['type' => 'string', 'description' => 'Projet'],
                'prochaine_action_le' => ['type' => 'string', 'description' => 'Projet : AAAA-MM-JJ'],
                'responsable' => ['type' => 'string', 'description' => 'Projet'],
                'budget' => ['type' => 'integer', 'description' => 'Projet, en FCFA'],
                'frequence' => ['type' => 'string', 'enum' => ['quotidienne', 'hebdomadaire'], 'description' => 'Routine'],
                'jours' => ['type' => 'array', 'items' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 7], 'description' => 'Routine hebdomadaire : 1 lundi à 7 dimanche'],
                'heure_debut' => ['type' => 'string', 'description' => 'Routine : HH:MM'],
                'heure_fin' => ['type' => 'string', 'description' => 'Routine : HH:MM'],
            ],
            'required' => ['type'],
        ];
    }

    public function executer(array $parametres): array
    {
        $type = (string) ($parametres['type'] ?? '');
        $classe = self::MODELES[$type] ?? null;
        if ($classe === null) {
            return ['ok' => false, 'erreur' => 'Type inconnu.'];
        }

        /** @var Objectif|Projet|Routine|null $element */
        $element = isset($parametres['id']) ? $classe::query()->find((int) $parametres['id']) : new $classe;
        if ($element === null) {
            return ['ok' => false, 'erreur' => ucfirst($type).' introuvable : appelle consulter_plan.'];
        }

        $creation = ! $element->exists;
        $validation = Validator::make($parametres, $this->regles($type, $classe, $creation));
        if ($validation->fails()) {
            return ['ok' => false, 'erreur' => $validation->errors()->first()];
        }

        $element->fill($validation->validated());
        if ($element instanceof Routine) {
            $element->jours = $element->jours === null ? null : array_values(array_unique(array_map(intval(...), $element->jours)));
            if ($element->frequence === 'hebdomadaire' && blank($element->jours)) {
                return ['ok' => false, 'erreur' => 'Une routine hebdomadaire a besoin de ses jours (1 lundi à 7 dimanche).'];
            }
        }
        $attente = match ($type) {
            'projet' => $this->limiterProjet($element),
            'routine' => $this->limiterRoutine($element, $creation),
            default => null,
        };

        $element->avecRaison($parametres['raison'] ?? null)->save();
        AuditLog::noter($type.($creation ? '.cree' : '.modifie'), $element, ['intitule' => $element->intitule, 'etat' => $element->etat], 'donalde');

        return [
            'ok' => true,
            'id' => $element->id,
            'resume' => ucfirst($type)." « {$element->intitule} » ".($creation ? 'ajouté' : 'mis à jour').' ('.mb_strtolower($classe::ETATS[$element->etat]).').'.($attente ? ' '.$attente : ''),
            'lien' => route('plan.index'),
        ];
    }

    /**
     * @param  class-string<Model>  $classe
     * @return array<string, mixed>
     */
    private function regles(string $type, string $classe, bool $creation): array
    {
        $requis = $creation ? 'required' : 'sometimes';

        return [
            'intitule' => [$requis, 'string', 'max:255'],
            'pole' => [$requis, Rule::enum(Pole::class)],
            'etat' => ['sometimes', Rule::in(array_keys($classe::ETATS))],
        ] + match ($type) {
            'objectif' => [
                'indicateur' => ['sometimes', 'nullable', 'string', 'max:255'],
                'echeance' => ['sometimes', 'nullable', 'date'],
            ],
            'projet' => [
                'objectif_id' => ['sometimes', 'nullable', 'exists:objectifs,id'],
                'prochaine_action' => ['sometimes', 'nullable', 'string', 'max:255'],
                'prochaine_action_le' => ['sometimes', 'nullable', 'date'],
                'responsable' => ['sometimes', 'nullable', 'string', 'max:255'],
                'budget' => ['sometimes', 'nullable', 'integer', 'min:0'],
            ],
            default => [
                'frequence' => ['sometimes', 'in:quotidienne,hebdomadaire'],
                'jours' => ['sometimes', 'nullable', 'array'],
                'jours.*' => ['integer', 'between:1,7'],
                'heure_debut' => ['sometimes', 'nullable', 'date_format:H:i'],
                'heure_fin' => ['sometimes', 'nullable', 'date_format:H:i'],
            ],
        };
    }

    private function limiterProjet(Projet $projet): ?string
    {
        if ($projet->etat !== 'actif' || ! $projet->isDirty(['etat', 'pole']) || Projet::placeDisponible($projet->pole, $projet->id)) {
            return null;
        }
        $projet->etat = $projet->exists ? $projet->getOriginal('etat') : 'idee';
        if ($projet->exists && $projet->etat === 'actif') {
            $projet->etat = 'en_pause';
        }

        return 'Déjà '.Projet::MAX_ACTIFS_PAR_POLE.' projets actifs dans ce domaine : il ne peut pas être actif tant qu’une place ne se libère pas.';
    }

    private function limiterRoutine(Routine $routine, bool $creation): ?string
    {
        if ($creation) {
            $routine->demarree_le = today();
        }
        if ($routine->etat !== 'en_test' || (! $creation && ! $routine->isDirty('etat')) || ! Routine::query()->whereKeyNot($routine->id)->where('etat', 'en_test')->exists()) {
            return null;
        }
        $routine->etat = $creation ? 'suspendue' : $routine->getOriginal('etat');

        return 'Une autre routine est déjà en test : celle-ci attend son tour.';
    }
}
