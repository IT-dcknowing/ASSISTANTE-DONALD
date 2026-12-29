<?php

namespace Modules\Courriels\Services;

use Illuminate\Support\Carbon;
use Modules\Core\Models\AuditLog;
use Modules\Core\Services\Suivi;
use Modules\Core\Support\Outils;
use Modules\Courriels\Enums\AttenduCourriel;
use Modules\Courriels\Enums\CategorieCourriel;
use Modules\Courriels\Enums\StatutProposition;
use Modules\Courriels\Enums\SuiviCourriel;
use Modules\Courriels\Enums\TypeProposition;
use Modules\Courriels\Enums\UrgenceCourriel;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Models\PropositionCourriel;
use Throwable;

/**
 * Décisions du propriétaire sur ses courriels, prises à l'écran ou dans la
 * discussion. Les créations passent par les outils des autres modules
 * (tâches, agenda, envois), qui gardent leurs propres contrôles : une réponse
 * acceptée devient un envoi « à valider », elle ne part pas d'ici.
 */
class Decisions
{
    public function __construct(private Outils $outils, private Suivi $suivi, private Classement $classement) {}

    /**
     * @param  array{titre?: ?string, date?: ?string, pole?: ?string, lieu?: ?string, texte?: ?string}  $ajustements
     * @return array{ok: bool, message: string, resultat: array<string, mixed>}
     */
    public function accepter(PropositionCourriel $proposition, array $ajustements = []): array
    {
        $outil = match ($proposition->type) {
            TypeProposition::Tache => 'creer_tache',
            TypeProposition::RendezVous => 'creer_evenement',
            TypeProposition::Reponse => 'preparer_envoi',
        };
        if (! $this->outils->existe($outil)) {
            return ['ok' => false, 'message' => 'Cette action n’est pas disponible.', 'resultat' => []];
        }

        // Réservation atomique : un double clic ne crée pas deux fois la même chose.
        $reservee = PropositionCourriel::query()->whereKey($proposition->id)
            ->where('statut', StatutProposition::Proposee->value)
            ->update(['statut' => StatutProposition::Acceptee->value, 'decide_le' => now()]);
        if ($reservee !== 1) {
            return ['ok' => false, 'message' => 'Cette proposition a déjà été traitée.', 'resultat' => []];
        }

        $proposition->refresh()->load('courriel');

        try {
            $resultat = $this->outils->get($outil)->executer($this->parametres($proposition, array_filter($ajustements, filled(...))));
        } catch (Throwable $exception) {
            report($exception);
            $resultat = ['ok' => false, 'message' => 'La création a échoué : vérifiez la date et réessayez.'];
        }

        if (($resultat['ok'] ?? false) !== true) {
            $proposition->update(['statut' => StatutProposition::Proposee, 'decide_le' => null]);

            return ['ok' => false, 'message' => (string) ($resultat['message'] ?? 'La création a échoué.'), 'resultat' => $resultat];
        }

        $proposition->update(['resultat_id' => $resultat['envoi_id'] ?? $resultat['id'] ?? null]);
        AuditLog::noter('courriel.proposition_acceptee', $proposition, ['type' => $proposition->type->value]);
        $this->cloreSiRelaye($proposition->courriel);

        // Une réponse se relit avant de partir : l'écran Envois s'ouvre.
        if ($proposition->type === TypeProposition::Reponse) {
            $resultat['ouvrir'] = true;
        }

        return [
            'ok' => true,
            'message' => $proposition->type === TypeProposition::Reponse
                ? 'Réponse préparée : relisez-la, elle partira quand vous la validerez.'
                : (string) ($resultat['resume'] ?? 'C’est fait.'),
            'resultat' => $resultat,
        ];
    }

    public function ecarter(PropositionCourriel $proposition): bool
    {
        $ecartee = PropositionCourriel::query()->whereKey($proposition->id)
            ->where('statut', StatutProposition::Proposee->value)
            ->update(['statut' => StatutProposition::Ecartee->value, 'decide_le' => now()]) === 1;

        if ($ecartee) {
            AuditLog::noter('courriel.proposition_ecartee', $proposition, ['type' => $proposition->type->value]);
        }

        return $ecartee;
    }

    public function marquerTraite(Courriel $courriel): void
    {
        $courriel->update(['suivi' => SuiviCourriel::Traite, 'traite_le' => now()]);
        $courriel->propositions()->where('statut', StatutProposition::Proposee->value)->update(['statut' => StatutProposition::Ecartee->value, 'decide_le' => now()]);
        AuditLog::noter('courriel.traite', $courriel);
    }

    /**
     * Remet le message dans « À traiter », même si Donalde n'y voyait rien à
     * faire. La réponse déjà vue reste notée, pour ne pas le reclore aussitôt.
     */
    public function rouvrir(Courriel $courriel): void
    {
        $courriel->update(['suivi' => SuiviCourriel::ATraiter, 'traite_le' => null]);
        $this->suivi->rouvrir($courriel->clePoint());
        AuditLog::noter('courriel.rouvert', $courriel);
    }

    public function reporter(Courriel $courriel, Carbon $quand): void
    {
        $courriel->update(['suivi' => SuiviCourriel::ATraiter, 'traite_le' => null]);
        $this->suivi->reporter($courriel->clePoint(), $quand);
    }

    /**
     * Correction du classement : vaut aussi pour les autres messages du même
     * expéditeur, passés et à venir.
     *
     * @param  ?bool  $toutLeDomaine  null : selon l'expéditeur (robot ou client : tout le domaine)
     * @return int Nombre de messages reclassés
     */
    public function reclasser(Courriel $courriel, CategorieCourriel $categorie, ?bool $toutLeDomaine = null): int
    {
        return $this->classement->corriger($courriel, $categorie, $toutLeDomaine);
    }

    /**
     * @param  array<string, string>  $ajustements
     * @return array<string, mixed>
     */
    private function parametres(PropositionCourriel $proposition, array $ajustements): array
    {
        $courriel = $proposition->courriel;
        $titre = $ajustements['titre'] ?? $proposition->titre;
        $pole = $ajustements['pole'] ?? $proposition->pole?->value ?? 'cabinet';
        $date = isset($ajustements['date']) ? Carbon::parse($ajustements['date']) : $proposition->date_le;

        return match ($proposition->type) {
            TypeProposition::Tache => array_filter([
                'titre' => $titre,
                'pole' => $pole,
                'priorite' => match (true) {
                    $courriel->signal !== null => 1,
                    $courriel->urgence === UrgenceCourriel::Haute => 2,
                    default => 3,
                },
                // Une échéance sans heure tombe en fin de journée de travail.
                'echeance' => ($date?->format('H:i') === '00:00' ? $date->copy()->setTime(17, 0) : $date)?->toIso8601String(),
                'interlocuteur' => $courriel->expediteur(),
                'description' => "D’après le courriel « {$courriel->sujet} » de {$courriel->expediteur()}, reçu le {$courriel->recu_le?->format('d/m/Y')}.\n".$courriel->resume,
            ], fn (mixed $valeur): bool => $valeur !== null),
            TypeProposition::RendezVous => array_filter([
                'titre' => $titre,
                'pole' => $pole,
                'debut' => $date?->toIso8601String(),
                'lieu' => $ajustements['lieu'] ?? $proposition->lieu,
            ], fn (mixed $valeur): bool => $valeur !== null),
            TypeProposition::Reponse => [
                'destinataire' => $courriel->expediteur(),
                'adresse' => $courriel->adresseDeReponse(),
                'objet' => 'Re: '.preg_replace('/^\s*re\s*:\s*/i', '', (string) ($courriel->sujet ?: 'votre message')),
                'corps' => $ajustements['texte'] ?? (string) $proposition->texte,
            ],
        };
    }

    /**
     * Une fois la demande portée par une tâche ou un rendez-vous, le courriel
     * n'est plus rappelé : la tâche a ses propres rappels. S'il attend une
     * réponse, il reste ouvert jusqu'à ce qu'elle soit partie.
     */
    private function cloreSiRelaye(Courriel $courriel): void
    {
        $reponseEnSuspens = $courriel->attendu === AttenduCourriel::Reponse
            || $courriel->propositions()->where('type', TypeProposition::Reponse->value)->where('statut', '!=', StatutProposition::Ecartee->value)->exists();

        if ($courriel->suivi === SuiviCourriel::ATraiter && ! $reponseEnSuspens) {
            $courriel->update(['suivi' => SuiviCourriel::Traite, 'traite_le' => now()]);
        }
    }
}
