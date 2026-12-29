<?php

namespace Modules\Rituels\Services;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Modules\Assistant\Contracts\MoteurDonalde;
use Modules\Assistant\Models\Conversation;
use Modules\Assistant\Support\Phrases;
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
    public function __construct(private Rubriques $rubriques, private MoteurDonalde $moteur, private BilanDuJour $bilan) {}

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
        $rapport->introduction = $this->introduction($type, $rapport, $jour);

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
     * Mot d'introduction : rédigé par Donalde si le moteur est branché, sinon le point en chiffres ou une phrase type.
     */
    private function introduction(string $type, Rapport $rapport, Carbon $jour): string
    {
        $defaut = match ($type) {
            'briefing', 'rapport' => $this->bilan->phrase($type, $jour),
            'relance' => 'Sur quoi travailles-tu en ce moment ? Besoin de quoi ? Réponds-moi et je mets tes tâches à jour.',
            'preparation' => 'Préparez demain ce soir : tenues, documents, trajets.',
            default => '',
        };

        if (! $this->moteur->estConfigure() || $rapport->rubriques === []) {
            return $defaut;
        }

        try {
            $angle = match ($type) {
                'briefing' => "D'abord ce qui a été fait hier, en une courte phrase, puis la priorité n°1 du jour et l'urgence éventuelle.",
                'rapport' => "Ce qui a été fait aujourd'hui, puis ce qui reste ouvert ou reporté.",
                default => "Va à l'essentiel (priorité n°1, alerte éventuelle).",
            };
            $consigne = "Rédige en 2 ou 3 phrases maximum, à l'oral, le mot d'introduction du rituel « {$rapport->titre} ». Pas de liste, pas d'outil : le détail suit. {$angle} N'ajoute rien qui ne soit pas écrit ci-dessous ; une rubrique sans ligne est confidentielle, n'en dis rien de plus que son titre.";
            // Le moteur dispose d'outils et personne ne relit : le texte des courriels et messages ne lui est pas transmis.
            $resume = (clone $rapport)->fill(['introduction' => $defaut])->enTexte(sansExterne: true);
            $texte = trim($this->moteur->repondre(new Conversation, $resume, $consigne)->texte);

            // Moteur en panne ou saturé : sa phrase d'excuse n'a rien à faire dans un point du matin.
            return $texte === '' || in_array($texte, Phrases::toutes(), true) ? $defaut : $texte;
        } catch (Throwable $exception) {
            report($exception);

            return $defaut;
        }
    }
}
