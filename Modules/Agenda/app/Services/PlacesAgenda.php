<?php

namespace Modules\Agenda\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Http;
use Modules\Administration\Services\Connexions;
use Modules\Agenda\Jobs\SynchroniserEvenement;
use Modules\Agenda\Models\Evenement;
use Modules\Core\Models\Setting;
use Modules\Courriels\Support\Fournisseur;
use Throwable;

/**
 * Les deux places de Google Agenda : à qui est chacune, si Google l'accepte
 * encore, et où ranger un compte qu'on relie ou qu'on reconnecte.
 */
class PlacesAgenda
{
    public const NOMBRE = 2;

    private const REGLAGE = 'agenda.google.comptes';

    public function __construct(private Connexions $connexions) {}

    /**
     * @return array<int, array{occupee: bool, adresse: ?string, refusee: bool}>
     */
    public function etat(): array
    {
        $connus = (array) Setting::lire(self::REGLAGE, []);
        $places = [];
        for ($place = 1; $place <= self::NOMBRE; $place++) {
            $occupee = filled(config(self::cle($place)));
            $places[$place] = [
                'occupee' => $occupee,
                'adresse' => $occupee ? ($connus[$place]['adresse'] ?? null) : null,
                'refusee' => $occupee && ($connus[$place]['refusee'] ?? false) === true,
            ];
        }

        return $places;
    }

    public function placeDe(string $adresse): ?int
    {
        foreach ($this->etat() as $place => $etat) {
            if ($etat['adresse'] !== null && Fournisseur::memeAdresse($etat['adresse'], $adresse)) {
                return $place;
            }
        }

        return null;
    }

    /**
     * Demande à Google à qui sont les comptes reliés avant que leur adresse ne soit notée.
     */
    public function identifier(): void
    {
        foreach ($this->etat() as $place => $etat) {
            if (! $etat['occupee'] || $etat['adresse'] !== null || $etat['refusee']) {
                continue;
            }

            try {
                // L'identifiant du calendrier principal est l'adresse du compte.
                $adresse = Http::withToken((new ComptesGoogle(config('agenda.google')))->jeton($place))->timeout(15)
                    ->get(ComptesGoogle::API.'/calendars/primary')->throw()->json('id');
                if (is_string($adresse) && str_contains($adresse, '@')) {
                    $this->noter($place, ['adresse' => $adresse]);
                }
            } catch (Throwable) {
                // Google ne répond pas : l'adresse sera demandée plus tard.
            }
        }
    }

    /**
     * Range l'autorisation : à la place déjà tenue par ce compte, sinon à une
     * place libre, sinon à la place d'un compte que Google refuse.
     *
     * @return ?int la place, ou null si les deux sont prises par d'autres comptes
     */
    public function relier(string $adresse, string $jeton, ?int $auteur): ?int
    {
        $this->identifier();
        $places = $this->etat();
        $place = $this->placeDe($adresse)
            // Compte coupé avant que son adresse soit connue : c'est sûrement lui qui revient, et sa place ne marche plus.
            ?? array_key_first(array_filter($places, fn (array $e): bool => $e['refusee'] && $e['adresse'] === null))
            ?? array_key_first(array_filter($places, fn (array $e): bool => ! $e['occupee']))
            ?? array_key_first(array_filter($places, fn (array $e): bool => $e['refusee']));
        if ($place === null) {
            return null;
        }

        if ($places[$place]['occupee'] && $this->placeDe($adresse) !== $place) {
            $this->oublierRendezVous($place);
        }
        $this->connexions->enregistrer('google', [self::cle($place) => $jeton], [], $auteur);
        config([self::cle($place) => $jeton]);
        $this->noter($place, ['adresse' => $adresse, 'refusee' => false]);

        return $place;
    }

    /**
     * Libère la place : l'autorisation et les rendez-vous venus de ce compte
     * partent, ceux saisis dans Donalde restent.
     */
    public function delier(int $place, ?int $auteur): void
    {
        $this->oublierRendezVous($place);
        $this->connexions->enregistrer('google', [], [self::cle($place)], $auteur);
        config([self::cle($place) => null]);
        $connus = (array) Setting::lire(self::REGLAGE, []);
        unset($connus[$place]);
        Setting::ecrire(self::REGLAGE, $connus);

        // Donalde écrit dans le premier compte : s'il part, le second prend sa place.
        $second = config(self::cle(2));
        if ($place === 1 && filled($second) && ! $this->vientDuEnv(2)) {
            $this->connexions->enregistrer('google', [self::cle(1) => $second], [self::cle(2)], $auteur);
            config([self::cle(1) => $second, self::cle(2) => null]);
            Evenement::query()->where('google_compte', 2)->toBase()->update(['google_compte' => 1]);
            Setting::ecrire(self::REGLAGE, isset($connus[2]) ? [1 => $connus[2]] : []);
        }
    }

    /**
     * Une autorisation écrite dans le .env ne peut pas être effacée d'ici.
     */
    public function vientDuEnv(int $place): bool
    {
        return $this->connexions->source(self::cle($place)) === 'env';
    }

    public function noterRefus(int $place, bool $refusee): void
    {
        if ($this->etat()[$place]['refusee'] !== $refusee) {
            $this->noter($place, ['refusee' => $refusee]);
        }
    }

    /**
     * Rendez-vous lus dans ce compte Google, qui partiraient avec lui.
     */
    public function rendezVousLus(int $place): int
    {
        return $this->lusDansGoogle($place)->count();
    }

    /**
     * Rendez-vous à venir saisis dans Donalde avant que l'agenda soit relié.
     */
    public function pousserAVenir(): void
    {
        Evenement::query()->whereNull('google_event_id')->where('debut_at', '>=', now())->limit(200)->get()
            ->each(fn (Evenement $evenement) => SynchroniserEvenement::dispatch($evenement));
    }

    private function oublierRendezVous(int $place): void
    {
        // Sans prévenir Google : rien n'est supprimé dans l'agenda de la personne.
        $this->lusDansGoogle($place)->toBase()->delete();
        Evenement::query()->where('google_compte', $place)->whereNotNull('google_event_id')->toBase()->update(['google_event_id' => null, 'google_calendrier' => null, 'google_compte' => 1, 'synchronise_at' => null]);
    }

    /**
     * @return Builder<Evenement>
     */
    private function lusDansGoogle(int $place): Builder
    {
        return Evenement::query()->where('google_compte', $place)->whereNotNull('google_event_id')
            ->whereIn('source', [Evenement::SOURCE_GOOGLE, Evenement::SOURCE_INVITATION]);
    }

    /**
     * @param  array<string, mixed>  $valeurs
     */
    private function noter(int $place, array $valeurs): void
    {
        $connus = (array) Setting::lire(self::REGLAGE, []);
        $connus[$place] = [...(array) ($connus[$place] ?? []), ...$valeurs];
        Setting::ecrire(self::REGLAGE, $connus);
    }

    private static function cle(int $place): string
    {
        return 'agenda.google.refresh_token'.($place === 2 ? '_2' : '');
    }
}
