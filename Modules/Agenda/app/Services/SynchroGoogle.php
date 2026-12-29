<?php

namespace Modules\Agenda\Services;

use Illuminate\Support\Facades\Http;
use Modules\Agenda\Contracts\SynchroCalendrier;
use Modules\Agenda\Models\Evenement;
use Modules\Agenda\Veille\AgendaASuivre;

/**
 * Google Calendar API v3, un calendrier par pôle (config agenda.google.calendriers) :
 * ce que Donalde ajoute ou modifie part dans Google, avec ses rappels. La lecture
 * dans l'autre sens est faite par LectureGoogle.
 *
 * Authentification OAuth 2.0 « hors ligne » : un jeton de rafraîchissement
 * obtenu une fois (voir docs/PLAN.md, phase 1) est échangé contre un jeton d'accès.
 */
class SynchroGoogle implements SynchroCalendrier
{
    /**
     * @param  array{client_id: ?string, client_secret: ?string, refresh_token: ?string, refresh_token_2?: ?string, calendriers: array<string, ?string>}  $config
     */
    public function __construct(private array $config) {}

    public function estConfiguree(): bool
    {
        return filled($this->config['client_id']) && filled($this->config['client_secret']) && filled($this->config['refresh_token']);
    }

    public function pousser(Evenement $evenement): ?string
    {
        $calendrier = $this->calendrierDe($evenement);
        $corps = [
            'summary' => $evenement->titre,
            'location' => $evenement->lieu,
            'description' => $evenement->description,
            'start' => $evenement->toute_journee
                ? ['date' => $evenement->debut_at->toDateString()]
                : ['dateTime' => $evenement->debut_at->toRfc3339String(), 'timeZone' => config('app.timezone')],
            'end' => $evenement->toute_journee
                ? ['date' => $evenement->finEffective()->addDay()->toDateString()]
                : ['dateTime' => $evenement->finEffective()->toRfc3339String(), 'timeZone' => config('app.timezone')],
        ];

        $requete = Http::withToken($this->acces($evenement))->acceptJson()->timeout(20);

        if ($evenement->vientDeGoogle()) {
            $corps = $this->sansEcraser($corps, $requete->get(ComptesGoogle::API."/calendars/{$calendrier}/events/{$evenement->google_event_id}")->throw()->json());
        } else {
            $corps['reminders'] = ['useDefault' => false, 'overrides' => $this->rappels($evenement)];
            $corps['extendedProperties'] = ['private' => ['donald' => (string) $evenement->id]];
        }

        $reponse = $evenement->google_event_id
            ? $requete->patch(ComptesGoogle::API."/calendars/{$calendrier}/events/{$evenement->google_event_id}", $corps)
            : $requete->post(ComptesGoogle::API."/calendars/{$calendrier}/events", $corps);

        return $reponse->throw()->json('id');
    }

    public function supprimer(Evenement $evenement): void
    {
        if (! $evenement->google_event_id) {
            return;
        }

        Http::withToken($this->acces($evenement))->timeout(20)
            ->delete(ComptesGoogle::API."/calendars/{$this->calendrierDe($evenement)}/events/{$evenement->google_event_id}");
    }

    /**
     * Donalde ne garde qu'une version nettoyée du titre et du lieu, et pas la
     * description : elle n'envoie que ce qui a vraiment changé ici, et laisse
     * les rappels réglés dans Google.
     *
     * @param  array<string, mixed>  $corps
     * @param  array<string, mixed>  $actuel
     * @return array<string, mixed>
     */
    private function sansEcraser(array $corps, array $actuel): array
    {
        $texte = fn (string $champ): string => LectureGoogle::nettoyer((string) ($actuel[$champ] ?? ''), 255);
        foreach (['summary', 'location'] as $champ) {
            if (str_starts_with($texte($champ), rtrim((string) $corps[$champ], '…'))) {
                unset($corps[$champ]);
            }
        }
        if (blank($corps['description'])) {
            unset($corps['description']);
        }

        return $corps;
    }

    /**
     * La veille au soir pour une journée entière (minutes comptées depuis minuit),
     * au début du créneau pour une tâche du plan.
     *
     * @return list<array{method: string, minutes: int}>
     */
    private function rappels(Evenement $evenement): array
    {
        $minutes = match (true) {
            $evenement->toute_journee => 300,
            $evenement->source === Evenement::SOURCE_PLAN => 0,
            default => AgendaASuivre::minutesAvant(),
        };

        return [['method' => 'popup', 'minutes' => $minutes]];
    }

    private function calendrierDe(Evenement $evenement): string
    {
        // Une ligne GOOGLE_CALENDAR_… laissée vide dans le .env donne une chaîne vide, pas null.
        return urlencode($evenement->google_calendrier ?: ($this->config['calendriers'][$evenement->pole->value] ?? null) ?: 'primary');
    }

    private function acces(Evenement $evenement): string
    {
        return (new ComptesGoogle($this->config))->jeton($evenement->google_compte ?: 1);
    }
}
