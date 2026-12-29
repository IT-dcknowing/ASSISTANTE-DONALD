<?php

namespace Modules\Reunions\Outils;

use Illuminate\Support\Str;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Enums\Pole;
use Modules\Core\Models\AuditLog;
use Modules\Core\Support\ContexteOutils;
use Modules\Reunions\Enums\StatutReunion;
use Modules\Reunions\Jobs\GenererRapport;
use Modules\Reunions\Models\Reunion;

/**
 * Gestes de l'écran Réunions, sur demande dans la discussion. Seul le démarrage
 * reste à l'écran : il ouvre le micro de l'appareil.
 */
class GererReunion implements OutilDonalde
{
    public function __construct(private ContexteOutils $contexte) {}

    public function nom(): string
    {
        return 'gerer_reunion';
    }

    public function description(): string
    {
        return 'Agit sur une réunion enregistrée (identifiant obtenu via lire_reunions) : « modifier » le titre, les participants ou le pôle ; « creer_taches » transforme les actions du compte rendu en tâches ; « terminer » arrête la réunion en cours et lance le compte rendu ; « refaire_compte_rendu » le rédige à nouveau. L’enregistrement d’une réunion se démarre à l’écran Réunions (micro). Pour prévoir une réunion, utilise creer_evenement.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'id' => ['type' => 'integer'],
                'action' => ['type' => 'string', 'enum' => ['modifier', 'creer_taches', 'terminer', 'refaire_compte_rendu']],
                'titre' => ['type' => 'string'],
                'participants' => ['type' => 'string'],
                'pole' => ['type' => 'string', 'enum' => array_column(Pole::cases(), 'value')],
            ],
            'required' => ['id', 'action'],
        ];
    }

    public function executer(array $parametres): array
    {
        if ($this->contexte->messageUtilisateurId() === null) {
            return ['ok' => false, 'erreur' => 'Une réunion ne se modifie que sur demande, dans la discussion.'];
        }

        $reunion = Reunion::query()->find((int) ($parametres['id'] ?? 0));
        if ($reunion === null) {
            return ['ok' => false, 'erreur' => 'Réunion introuvable.'];
        }

        return ['lien' => route('reunions.show', $reunion)] + match ($parametres['action'] ?? null) {
            'modifier' => $this->modifier($reunion, $parametres),
            'creer_taches' => $this->creerTaches($reunion),
            'terminer' => $this->terminer($reunion),
            'refaire_compte_rendu' => $this->refaire($reunion),
            default => ['ok' => false, 'erreur' => 'Action inconnue.'],
        };
    }

    /**
     * @param  array<string, mixed>  $parametres
     * @return array<string, mixed>
     */
    private function modifier(Reunion $reunion, array $parametres): array
    {
        if (filled($parametres['titre'] ?? null)) {
            $reunion->titre = Str::limit(trim($parametres['titre']), 150, '');
        }
        if (isset($parametres['participants'])) {
            $reunion->participants = Str::limit(trim($parametres['participants']), 1000, '') ?: null;
        }
        if (isset($parametres['pole'])) {
            $reunion->pole = Pole::from($parametres['pole']);
        }
        if (! $reunion->isDirty()) {
            return ['ok' => false, 'erreur' => 'Rien à changer.'];
        }
        $reunion->save();
        AuditLog::noter('reunion.modifiee', $reunion, ['champs' => array_keys($reunion->getChanges())], 'donalde');

        return ['ok' => true, 'resume' => "Réunion « {$reunion->titre} » mise à jour."];
    }

    /**
     * @return array<string, mixed>
     */
    private function creerTaches(Reunion $reunion): array
    {
        if ($reunion->taches_creees_at !== null) {
            return ['ok' => false, 'erreur' => 'Les tâches de cette réunion ont déjà été créées.'];
        }
        if ($reunion->actions() === []) {
            return ['ok' => false, 'erreur' => 'Le compte rendu de cette réunion ne contient aucune action.'];
        }

        return ['ok' => true, 'resume' => $reunion->creerTaches()." tâche(s) créée(s) à partir de « {$reunion->titre} »."];
    }

    /**
     * @return array<string, mixed>
     */
    private function terminer(Reunion $reunion): array
    {
        if (! $reunion->estEnCours()) {
            return ['ok' => false, 'erreur' => 'Cette réunion est déjà terminée.'];
        }
        $reunion->update(['statut' => StatutReunion::Redaction, 'fin_at' => now()]);
        AuditLog::noter('reunion.terminee', $reunion, ['duree' => $reunion->duree()], 'donalde');
        GenererRapport::dispatch($reunion->id);

        return ['ok' => true, 'resume' => "Réunion « {$reunion->titre} » terminée ; le compte rendu est en cours de rédaction."];
    }

    /**
     * @return array<string, mixed>
     */
    private function refaire(Reunion $reunion): array
    {
        if ($reunion->estEnCours()) {
            return ['ok' => false, 'erreur' => 'La réunion est encore en cours.'];
        }
        $reunion->update(['statut' => StatutReunion::Redaction]);
        AuditLog::noter('reunion.compte_rendu_relance', $reunion, acteur: 'donalde');
        GenererRapport::dispatch($reunion->id);

        return ['ok' => true, 'resume' => "Nouveau compte rendu de « {$reunion->titre} » en cours de rédaction."];
    }
}
