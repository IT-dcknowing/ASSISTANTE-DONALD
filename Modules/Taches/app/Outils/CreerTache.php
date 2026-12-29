<?php

namespace Modules\Taches\Outils;

use Illuminate\Support\Carbon;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Enums\Pole;
use Modules\Core\Models\AuditLog;
use Modules\Taches\Contracts\MiroirTaches;
use Modules\Taches\Enums\Priorite;
use Modules\Taches\Models\Tache;

class CreerTache implements OutilDonalde
{
    public function __construct(private MiroirTaches $miroir) {}

    public function nom(): string
    {
        return 'creer_tache';
    }

    public function description(): string
    {
        return "Crée une tâche (chose à faire, démarche, relance) dans le bon pôle. Pour un rendez-vous à heure fixe, préfère creer_evenement. Donne toujours un titre court et mets le reste dans la description : la liste ne montre que le titre, la description s’ouvre d’un clic. Classe le pôle d'après le contexte : cabinet (clients, DGI, CNPS, collaborateurs), famille, eglise, etudes, social, spirituel, couple, sante, finances. Une tâche du cabinet va aussi d'elle-même dans TaskFlow, l'outil de l'équipe : c'est l'outil à utiliser pour ajouter, donner ou confier une tâche à un collaborateur. Répète à l'utilisateur ce que dit « taskflow » dans le résultat.";
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'titre' => ['type' => 'string', 'description' => 'Titre court : un verbe et son objet, 60 caractères au plus (« Vérifier la panne Selflow »)'],
                'pole' => ['type' => 'string', 'enum' => array_column(Pole::cases(), 'value')],
                'priorite' => ['type' => 'integer', 'enum' => [1, 2, 3, 4], 'description' => '1 urgente, 2 haute, 3 normale, 4 basse'],
                'echeance' => ['type' => 'string', 'description' => 'Date et heure ISO 8601 (fuseau Africa/Abidjan), facultatif'],
                'interlocuteur' => ['type' => 'string', 'description' => 'Personne concernée, facultatif'],
                'description' => ['type' => 'string', 'description' => 'Détail de la tâche, en 2 à 6 lignes : ce qu’il faut faire, pourquoi, avec qui, d’où vient la demande, ce qui dit que c’est fini. Seulement ce que tu sais : n’invente rien.'],
                'responsables' => ['type' => 'array', 'items' => ['type' => 'string'], 'maxItems' => 20, 'description' => 'Collaborateurs du cabinet à qui la tâche est confiée, tels que l’utilisateur les a nommés. Rien : elle est à lui.'],
                'taskflow' => ['type' => 'boolean', 'description' => 'À laisser vide : le cabinet va dans TaskFlow, le privé reste dans Donalde. Vrai seulement si l’utilisateur demande TaskFlow pour une tâche privée ; faux s’il ne veut pas qu’elle y aille.'],
            ],
            'required' => ['titre', 'pole', 'description'],
        ];
    }

    public function executer(array $parametres): array
    {
        $noms = isset($parametres['responsables']) ? array_values(array_filter(array_map(fn (mixed $n): string => trim((string) $n), (array) $parametres['responsables']))) : null;
        if ($noms && ($controle = $this->miroir->verifier($noms))['ok'] === false) {
            return ['ok' => false, 'erreur' => 'Aucune tâche créée : '.$controle['erreur'].'. Demande lequel.', 'collaborateurs' => $controle['collaborateurs'] ?? []];
        }

        $tache = Tache::query()->create([
            'titre' => $parametres['titre'],
            'pole' => Pole::from($parametres['pole']),
            'priorite' => Priorite::tryFrom((int) ($parametres['priorite'] ?? 3)) ?? Priorite::Normale,
            'echeance_at' => isset($parametres['echeance']) ? Carbon::parse($parametres['echeance']) : null,
            'interlocuteur' => $parametres['interlocuteur'] ?? null,
            'description' => $parametres['description'] ?? null,
            'source' => 'donalde',
        ]);

        AuditLog::noter('tache.creee', $tache, ['titre' => $tache->titre], 'donalde');

        $this->miroir->confier($tache, $noms ?: null, isset($parametres['taskflow']) ? (bool) $parametres['taskflow'] : null);
        $etat = $this->miroir->envoyer($tache);

        return [
            'ok' => true,
            'id' => $tache->id,
            'taskflow' => $etat ?? 'Dans Donalde seulement'.($noms ? ' : une tâche privée n’est confiée à personne du cabinet sans demande expresse' : '').'.',
            'resume' => sprintf('Tâche « %s » créée (%s%s).', $tache->titre, $tache->pole->court(), $tache->echeance_at ? ', '.$tache->echeance_at->translatedFormat('l j F H\hi') : '').($etat !== null ? ' '.$etat : ''),
            'lien' => route('taches.show', $tache),
        ];
    }
}
