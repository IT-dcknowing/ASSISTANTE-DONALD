<?php

namespace Modules\Rituels\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Modules\Assistant\Contracts\MoteurDonalde;
use Modules\Assistant\Models\Conversation;
use Modules\Core\Support\Rubriques;
use Modules\Rituels\Models\Rapport;
use Modules\Rituels\Notifications\RituelNotification;
use Throwable;

/**
 * Assemble un rituel (briefing, relance, rapport, préparation), le range,
 * puis l'envoie en notification (cloche, téléphone) et, si le canal est activé, par mail.
 */
class Rituel
{
    public function __construct(private Rubriques $rubriques, private MoteurDonalde $moteur) {}

    public function produire(string $type, ?Carbon $jour = null, bool $notifier = true): Rapport
    {
        $jour ??= now();
        $rubriques = $this->rubriques->pour($type, $jour);

        $rapport = new Rapport([
            'type' => $type,
            'jour' => $jour->toDateString(),
            'titre' => $this->titre($type, $jour),
            'rubriques' => $rubriques,
        ]);
        $rapport->introduction = $this->introduction($type, $rapport);

        if ($type === 'relance') {
            // La relance ouvre une discussion : la réponse de l'utilisateur met à jour les tâches.
            $conversation = Conversation::query()->create(['titre' => $rapport->titre, 'canal' => 'rituel']);
            $conversation->ajouter('assistant', $rapport->introduction ?? 'Sur quoi travailles-tu ? Besoin de quoi ?');
            $rapport->conversation_id = $conversation->id;
        }

        $rapport->save();

        if ($notifier) {
            Notification::send(User::all(), new RituelNotification($rapport));
        }

        return $rapport;
    }

    private function titre(string $type, Carbon $jour): string
    {
        return match ($type) {
            'briefing' => 'Briefing du '.$jour->translatedFormat('l j F'),
            'relance' => 'Point de '.$jour->format('H\hi').' : sur quoi travailles-tu ?',
            'rapport' => 'Rapport du soir — '.$jour->translatedFormat('l j F'),
            'preparation' => 'Préparer '.$jour->copy()->addDay()->translatedFormat('l j F'),
            default => ucfirst($type),
        };
    }

    /**
     * Mot d'introduction : rédigé par Donalde si le moteur est branché, sinon phrase type.
     */
    private function introduction(string $type, Rapport $rapport): string
    {
        $defaut = match ($type) {
            'briefing' => $rapport->rubriques === [] ? 'Journée légère : avancez un projet important.' : 'Voici votre journée, tous pôles confondus. Commencez par la priorité la plus haute.',
            'relance' => 'Sur quoi travailles-tu en ce moment ? Besoin de quoi ? Réponds-moi et je mets tes tâches à jour.',
            'rapport' => 'Bilan du jour : cochez ce qui est fait, choisissez une date pour ce qui est reporté.',
            'preparation' => 'Préparez demain ce soir : tenues, documents, trajets.',
            default => '',
        };

        if (! $this->moteur->estConfigure() || $rapport->rubriques === []) {
            return $defaut;
        }

        try {
            $consigne = "Rédige en 2 ou 3 phrases maximum, à l'oral, le mot d'introduction du rituel « {$rapport->titre} ». Pas de liste, pas d'outil : le détail suit. Va à l'essentiel (priorité n°1, alerte éventuelle).";
            // Le moteur dispose d'outils et personne ne relit : le texte des courriels et messages ne lui est pas transmis.
            $resume = (clone $rapport)->enTexte(sansExterne: true);

            return $this->moteur->repondre(new Conversation, $resume, $consigne)->texte ?: $defaut;
        } catch (Throwable $exception) {
            report($exception);

            return $defaut;
        }
    }
}
