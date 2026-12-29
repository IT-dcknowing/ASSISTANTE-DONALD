<?php

namespace Modules\Taches\Outils;

use Illuminate\Support\Carbon;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Enums\Pole;
use Modules\Core\Models\AuditLog;
use Modules\Taches\Enums\Priorite;
use Modules\Taches\Enums\StatutTache;
use Modules\Taches\Models\Tache;

class MettreAJourTache implements OutilDonalde
{
    public function nom(): string
    {
        return 'mettre_a_jour_tache';
    }

    public function description(): string
    {
        return 'Modifie directement une tâche existante (identifiant obtenu via lister_taches) : titre, description, pôle, interlocuteur, statut (fait, en cours…), report à une nouvelle échéance, priorité. Seuls les champs fournis changent. Utilise-le aussi quand je réponds à une relance « sur quoi travailles-tu ? ».';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer'],
                'titre' => ['type' => 'string', 'description' => 'Titre court, 60 caractères au plus'],
                'description' => ['type' => 'string', 'description' => 'Détail complet : il remplace l’ancien, reprends ce qui reste vrai (lister_taches avec id)'],
                'pole' => ['type' => 'string', 'enum' => array_column(Pole::cases(), 'value')],
                'interlocuteur' => ['type' => 'string'],
                'statut' => ['type' => 'string', 'enum' => array_column(StatutTache::cases(), 'value')],
                'reporter_a' => ['type' => 'string', 'description' => 'Nouvelle échéance ISO 8601'],
                'sans_echeance' => ['type' => 'boolean', 'description' => 'Vrai pour retirer l’échéance'],
                'priorite' => ['type' => 'integer', 'enum' => [1, 2, 3, 4]],
            ],
            'required' => ['id'],
        ];
    }

    public function executer(array $parametres): array
    {
        $tache = Tache::query()->find($parametres['id']);
        if (! $tache) {
            return ['ok' => false, 'erreur' => 'Tâche introuvable.'];
        }

        $tache->fill(array_intersect_key($parametres, array_flip(['titre', 'description', 'interlocuteur'])));
        if (isset($parametres['pole'])) {
            $tache->pole = Pole::from($parametres['pole']);
        }
        if ($parametres['sans_echeance'] ?? false) {
            $tache->echeance_at = null;
        }
        $tache->save();

        if (isset($parametres['reporter_a'])) {
            $tache->reporter(Carbon::parse($parametres['reporter_a']));
        }
        if (isset($parametres['statut'])) {
            $statut = StatutTache::from($parametres['statut']);
            $statut === StatutTache::Faite ? $tache->marquerFaite() : $tache->update(['statut' => $statut, 'terminee_at' => null]);
        }
        if (isset($parametres['priorite'])) {
            $tache->update(['priorite' => Priorite::from((int) $parametres['priorite'])]);
        }

        AuditLog::noter('tache.modifiee', $tache, $parametres, 'donalde');

        return ['ok' => true, 'resume' => "« {$tache->titre} » : {$tache->statut->libelle()}".($tache->echeance_at ? ', échéance '.$tache->echeance_at->translatedFormat('j F H\hi') : '').'.', 'lien' => route('taches.show', $tache)];
    }
}
