<?php

namespace Modules\Agenda\Outils;

use Illuminate\Support\Carbon;
use Modules\Agenda\Models\Evenement;
use Modules\Agenda\Services\CreneauxLibres;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Enums\Pole;
use Modules\Core\Models\AuditLog;

class CreerEvenement implements OutilDonalde
{
    public function nom(): string
    {
        return 'creer_evenement';
    }

    public function description(): string
    {
        return "Ajoute un rendez-vous ou un événement daté à l'agenda du bon pôle (« RDV banque NSIA jeudi 10h » → cabinet ou finances). Durée par défaut : 1 heure. Signale tout chevauchement renvoyé par l'outil. Pour une tâche existante, préfère planifier_taches.";
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'titre' => ['type' => 'string', 'description' => 'Titre court, 60 caractères au plus (« RDV banque NSIA »)'],
                'pole' => ['type' => 'string', 'enum' => array_column(Pole::cases(), 'value')],
                'debut' => ['type' => 'string', 'description' => 'Date et heure ISO 8601, fuseau Africa/Abidjan'],
                'fin' => ['type' => 'string', 'description' => 'Facultatif'],
                'lieu' => ['type' => 'string'],
                'description' => ['type' => 'string', 'description' => 'Détail : objet, participants, ce qu’il faut préparer. Seulement ce que tu sais.'],
                'toute_journee' => ['type' => 'boolean'],
                'creneau_protege' => ['type' => 'boolean', 'description' => 'Vrai pour une routine fixe à protéger'],
            ],
            'required' => ['titre', 'pole', 'debut'],
        ];
    }

    public function executer(array $parametres): array
    {
        $journee = (bool) ($parametres['toute_journee'] ?? false);
        $debut = Carbon::parse($parametres['debut']);
        if (isset($parametres['fin']) && Carbon::parse($parametres['fin'])->lt($debut)) {
            return ['ok' => false, 'erreur' => 'La fin précède le début.'];
        }
        $evenement = Evenement::query()->create([
            'titre' => $parametres['titre'],
            'pole' => Pole::from($parametres['pole']),
            'debut_at' => $debut,
            'fin_at' => isset($parametres['fin']) ? Carbon::parse($parametres['fin']) : ($journee ? $debut->copy() : $debut->copy()->addHour()),
            'lieu' => $parametres['lieu'] ?? null,
            'description' => $parametres['description'] ?? null,
            'toute_journee' => $journee,
            'creneau_protege' => (bool) ($parametres['creneau_protege'] ?? false),
            'source' => 'donalde',
        ]);

        AuditLog::noter('evenement.cree', $evenement, ['titre' => $evenement->titre], 'donalde');

        $conflits = Evenement::conflitsProteges($evenement->debut_at, $evenement->finEffective(), $evenement->id);

        return [
            'ok' => true,
            'id' => $evenement->id,
            'resume' => sprintf('« %s » ajouté le %s (%s).', $evenement->titre, $evenement->debut_at->translatedFormat($journee ? 'l j F' : 'l j F à H\hi'), $evenement->pole->court()),
            'lien' => route('agenda.show', $evenement),
            'conflits_creneaux_proteges' => $conflits->pluck('titre')->all(),
            'chevauche' => $journee ? [] : CreneauxLibres::chevauchements($evenement->debut_at, $evenement->finEffective(), $evenement->id)->all(),
        ];
    }
}
