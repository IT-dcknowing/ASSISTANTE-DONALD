<?php

namespace Modules\Taches\Outils;

use Illuminate\Support\Carbon;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Enums\Pole;
use Modules\Core\Models\AuditLog;
use Modules\Taches\Contracts\MiroirTaches;
use Modules\Taches\Enums\Priorite;
use Modules\Taches\Enums\StatutTache;
use Modules\Taches\Models\Tache;

class MettreAJourTache implements OutilDonalde
{
    public function __construct(private MiroirTaches $miroir) {}

    public function nom(): string
    {
        return 'mettre_a_jour_tache';
    }

    public function description(): string
    {
        return 'Modifie directement une tâche existante (identifiant obtenu via lister_taches) : titre, description, pôle, interlocuteur, statut (fait, en cours…), report à une nouvelle échéance, priorité, collaborateurs à qui elle est confiée. Une tâche présente aussi dans TaskFlow y est modifiée en même temps. Seuls les champs fournis changent. Utilise-le aussi quand je réponds à une relance « sur quoi travailles-tu ? ».';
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
                'responsables' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 20, 'description' => 'Tous les collaborateurs du cabinet à qui la tâche est maintenant confiée (« moi » pour l’utilisateur)'],
                'taskflow' => ['type' => 'boolean', 'description' => 'Seulement sur demande : vrai pour la mettre aussi dans TaskFlow, faux pour l’en retirer'],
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

        $noms = isset($parametres['responsables']) ? array_values(array_filter(array_map(fn (mixed $n): string => trim((string) $n), (array) $parametres['responsables']))) : null;
        if ($noms && ($controle = $this->miroir->verifier($noms))['ok'] === false) {
            return ['ok' => false, 'erreur' => 'Rien n’est changé : '.$controle['erreur'].'. Demande lequel.', 'collaborateurs' => $controle['collaborateurs'] ?? []];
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

        if ($noms || isset($parametres['taskflow'])) {
            $this->miroir->confier($tache, $noms ?: null, isset($parametres['taskflow']) ? (bool) $parametres['taskflow'] : null);
        }
        $etat = $this->miroir->envoyer($tache);

        return ['ok' => true, 'taskflow' => $etat, 'resume' => "« {$tache->titre} » : {$tache->statut->libelle()}".($tache->echeance_at ? ', échéance '.$tache->echeance_at->translatedFormat('j F H\hi') : '').'.'.($etat !== null ? ' '.$etat : ''), 'lien' => route('taches.show', $tache)];
    }
}
