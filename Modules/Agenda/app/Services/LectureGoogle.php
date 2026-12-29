<?php

namespace Modules\Agenda\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Agenda\Models\Evenement;
use Modules\Core\Enums\Pole;
use Modules\Core\Models\Setting;
use Throwable;

/**
 * Lit Google Agenda pour que Donalde connaisse aussi les rendez-vous saisis
 * ailleurs : sans cela, elle ne pourrait ni les rappeler ni planifier autour.
 *
 * Seuls les rendez-vous du propriétaire et les invitations qu'il a acceptées
 * sont repris. Le titre d'une invitation vient d'un tiers : il est nettoyé,
 * raccourci, et sa description n'est pas reprise.
 */
class LectureGoogle
{
    /** Heure de la première panne d'une série, effacée dès qu'une lecture aboutit. */
    public const PANNE = 'agenda.google.panne';

    /** Réglage : heure de la dernière remise à neuf de l'application. */
    public const NEUVE_DEPUIS = 'agenda.google.neuve_depuis';

    private const JOURS = 45;

    private const PAGES_MAX = 5;

    /** @var array{client_id: ?string, client_secret: ?string, refresh_token: ?string, refresh_token_2?: ?string, calendriers: array<string, ?string>} */
    private array $config;

    public function __construct()
    {
        $this->config = config('agenda.google');
    }

    public function estPossible(): bool
    {
        return (new ComptesGoogle($this->config))->relies() !== [];
    }

    /**
     * @return array{ajoutes: int, modifies: int, retires: int}
     */
    public function lire(): array
    {
        $bilan = ['ajoutes' => 0, 'modifies' => 0, 'retires' => 0];
        $comptes = new ComptesGoogle($this->config);
        $panne = null;

        foreach ($comptes->relies() as $compte) {
            foreach ($this->calendriers($compte) as $calendrier => $pole) {
                try {
                    foreach ($this->evenements($comptes->jeton($compte), $calendrier) as $element) {
                        $effet = $this->reprendre($element, $compte, $calendrier, $pole);
                        if ($effet !== null) {
                            $bilan[$effet]++;
                        }
                    }
                } catch (Throwable $exception) {
                    // Un calendrier en panne n'empêche pas de lire les autres.
                    $panne = $exception;
                    if ($exception instanceof RequestException && $exception->response->status() === 401) {
                        // Accès retiré avant la fin prévue du jeton : le prochain passage demande à Google ce qu'il en est.
                        $comptes->oublier($compte);
                    }
                    report($exception);
                }
            }
        }

        app(PlacesAgenda::class)->identifier();
        $panne === null ? Cache::forget(self::PANNE) : Cache::add(self::PANNE, now()->timestamp, now()->addDays(30));

        return $bilan;
    }

    /**
     * Calendriers à lire et pôle correspondant ; le calendrier principal en fait toujours partie.
     *
     * @return array<string, Pole>
     */
    private function calendriers(int $compte): array
    {
        $calendriers = [];
        if ($compte === 1) {
            foreach ($this->config['calendriers'] as $pole => $calendrier) {
                if (filled($calendrier)) {
                    $calendriers[$calendrier] ??= Pole::from($pole);
                }
            }
        }

        return $calendriers + ['primary' => Pole::Cabinet];
    }

    /**
     * @return iterable<array<string, mixed>>
     */
    private function evenements(string $jeton, string $calendrier): iterable
    {
        $page = null;
        for ($i = 0; $i < self::PAGES_MAX; $i++) {
            $reponse = Http::withToken($jeton)->acceptJson()->timeout(20)
                ->get(ComptesGoogle::API.'/calendars/'.urlencode($calendrier).'/events', array_filter([
                    'timeMin' => now()->subDay()->toRfc3339String(),
                    'timeMax' => now()->addDays(self::JOURS)->toRfc3339String(),
                    'singleEvents' => 'true',
                    'showDeleted' => 'true',
                    'maxResults' => 250,
                    'pageToken' => $page,
                ]))->throw();

            yield from (array) $reponse->json('items', []);

            $page = $reponse->json('nextPageToken');
            if (! is_string($page)) {
                return;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $element
     * @return 'ajoutes'|'modifies'|'retires'|null
     */
    private function reprendre(array $element, int $compte, string $calendrier, Pole $pole): ?string
    {
        $identifiant = (string) ($element['id'] ?? '');
        if ($identifiant === '') {
            return null;
        }

        $evenement = Evenement::query()->where('google_event_id', $identifiant)->first() ?? $this->creeParDonald($element, $compte);

        if (($element['status'] ?? '') === 'cancelled' || $this->refuse($element)) {
            // Sans repasser par Google, où il est déjà supprimé.
            return $evenement !== null && $evenement->deleteQuietly() ? 'retires' : null;
        }

        if ($evenement === null && $this->vientDesEssais($element)) {
            return null;
        }

        $valeurs = $this->valeurs($element);
        if ($valeurs === null || ($evenement === null && ! $this->estAuProprietaire($element))) {
            return null;
        }

        if ($evenement === null) {
            $evenement = new Evenement(['pole' => $pole, 'source' => $this->vientDUnTiers($element) ? Evenement::SOURCE_INVITATION : Evenement::SOURCE_GOOGLE]);
        } elseif ($evenement->synchronise_at === null || $evenement->updated_at->gt($evenement->synchronise_at->copy()->addSeconds(5))) {
            // Modifié ici et pas encore poussé : la version locale l'emporte.
            return null;
        }

        $nouveau = ! $evenement->exists;
        if (! $evenement->vientDeGoogle()) {
            // Saisi dans Donalde : la version nettoyée ne remplace pas un texte resté le même.
            foreach (['titre', 'lieu'] as $champ) {
                if (self::nettoyer((string) $evenement->{$champ}, $champ === 'titre' ? 200 : 150) === (string) $valeurs[$champ]) {
                    unset($valeurs[$champ]);
                }
            }
        }
        $evenement->fill($valeurs);
        if (! $nouveau && ! $evenement->isDirty()) {
            return null;
        }
        $evenement->fill(['google_event_id' => $identifiant, 'google_calendrier' => $calendrier, 'google_compte' => $compte, 'synchronise_at' => now()]);
        $evenement->saveQuietly();

        return $nouveau ? 'ajoutes' : 'modifies';
    }

    /**
     * Rendez-vous poussé par Donalde dont l'identifiant Google n'est pas encore enregistré ici.
     *
     * @param  array<string, mixed>  $element
     */
    private function creeParDonald(array $element, int $compte): ?Evenement
    {
        $id = $element['extendedProperties']['private']['donald'] ?? null;

        return $compte === 1 && is_string($id) && ctype_digit($id)
            ? Evenement::query()->whereKey((int) $id)->whereNull('google_event_id')->first()
            : null;
    }

    /**
     * Écrit par Donalde dans Google avant la dernière remise à neuf : il ne revient pas.
     *
     * @param  array<string, mixed>  $element
     */
    private function vientDesEssais(array $element): bool
    {
        $depuis = Setting::lire(self::NEUVE_DEPUIS);

        return is_int($depuis) && isset($element['extendedProperties']['private']['donald'])
            && Carbon::parse((string) ($element['created'] ?? 'now'))->timestamp <= $depuis;
    }

    /**
     * @param  array<string, mixed>  $element
     * @return array<string, mixed>|null
     */
    private function valeurs(array $element): ?array
    {
        $journee = isset($element['start']['date']);
        $debut = $element['start']['dateTime'] ?? $element['start']['date'] ?? null;
        $fin = $element['end']['dateTime'] ?? $element['end']['date'] ?? null;
        if (! is_string($debut)) {
            return null;
        }

        $fuseau = config('app.timezone');
        $debut = Carbon::parse($debut, $journee ? $fuseau : null)->timezone($fuseau);
        $fin = is_string($fin) ? Carbon::parse($fin, $journee ? $fuseau : null)->timezone($fuseau) : null;

        return [
            'titre' => self::nettoyer((string) ($element['summary'] ?? ''), $this->vientDUnTiers($element) ? 80 : 200) ?: 'Rendez-vous sans titre',
            'lieu' => self::nettoyer((string) ($element['location'] ?? ''), 150) ?: null,
            'debut_at' => $debut,
            // Google donne le lendemain comme fin d'une journée entière.
            'fin_at' => $journee ? $fin?->subDay() : $fin,
            'toute_journee' => $journee,
        ];
    }

    public static function nettoyer(string $texte, int $longueur): string
    {
        $texte = (string) preg_replace('~https?://\S+|www\.\S+~iu', '', strip_tags($texte));
        $texte = (string) preg_replace('/[\p{C}\s]+/u', ' ', $texte);

        return trim(Str::limit(trim($texte), $longueur, '…'));
    }

    /**
     * @param  array<string, mixed>  $element
     */
    private function vientDUnTiers(array $element): bool
    {
        return isset($element['organizer']) && ($element['organizer']['self'] ?? false) !== true
            && ($element['creator']['self'] ?? false) !== true;
    }

    /**
     * @param  array<string, mixed>  $element
     */
    private function estAuProprietaire(array $element): bool
    {
        return ! $this->vientDUnTiers($element) || in_array($this->reponse($element), ['accepted', 'tentative'], true);
    }

    /**
     * @param  array<string, mixed>  $element
     */
    private function refuse(array $element): bool
    {
        return $this->reponse($element) === 'declined';
    }

    /**
     * @param  array<string, mixed>  $element
     */
    private function reponse(array $element): ?string
    {
        foreach ((array) ($element['attendees'] ?? []) as $invite) {
            if (($invite['self'] ?? false) === true) {
                return $invite['responseStatus'] ?? null;
            }
        }

        return null;
    }
}
