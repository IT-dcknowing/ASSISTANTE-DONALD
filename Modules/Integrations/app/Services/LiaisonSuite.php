<?php

namespace Modules\Integrations\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Contrôle des applications reliées par leur dossier. Le dernier résultat est gardé
 * pour la console : ouvrir la page ne démarre jamais une application.
 */
class LiaisonSuite
{
    public function __construct(private ClientFlow $flow, private PontFlow $pont, private CatalogueSuite $catalogue) {}

    /**
     * Ne modifie rien dans l'application et ne rend aucun secret.
     *
     * @return array{ok: bool, message: string, nom: ?string, role: ?string, entreprise: ?string, entreprises: int, toutes: bool, application: ?int, dernier_pointage: ?string, pointages: ?int, droits: list<string>, le: string}
     */
    public function controler(string $cle): array
    {
        $resultat = ['ok' => false, 'message' => '', 'nom' => null, 'role' => null, 'entreprise' => null, 'entreprises' => 0, 'toutes' => false, 'application' => null, 'dernier_pointage' => null, 'pointages' => null, 'droits' => [], 'le' => now()->toIso8601String()];

        try {
            $moi = $this->flow->executer($cle, 'GET', '/api/donald/me');
            $resultat = [
                'ok' => true,
                'nom' => is_string($moi['name'] ?? null) ? $moi['name'] : null,
                'role' => is_string($moi['role'] ?? null) ? $moi['role'] : null,
                'entreprise' => is_string($moi['company'] ?? null) ? $moi['company'] : null,
                'entreprises' => (int) ($moi['companies'] ?? 0),
                'toutes' => (bool) ($moi['all_companies'] ?? false),
                'application' => is_int($moi['app_companies'] ?? null) ? $moi['app_companies'] : null,
                'dernier_pointage' => is_string($moi['last_attendance'] ?? null) ? $moi['last_attendance'] : null,
                'pointages' => is_int($moi['attendance_30_days'] ?? null) ? $moi['attendance_30_days'] : null,
                'droits' => array_values(array_filter((array) ($moi['droits'] ?? []), is_string(...))),
            ] + $resultat;
        } catch (Throwable $exception) {
            $message = $exception instanceof RequestException ? $exception->response->json('message') : null;
            if ($message === null && ! $exception instanceof LiaisonFlowImpossible) {
                report($exception);
            }
            $resultat['message'] = rtrim(match (true) {
                is_string($message) => $message,
                $exception instanceof LiaisonFlowImpossible => $exception->getMessage(),
                default => 'l’application ne répond pas comme prévu, le détail est dans storage/logs',
            }, '.');
        }

        Cache::forget($this->cleDemande($cle));
        Cache::put($this->cleResultat($cle), $resultat, now()->addDays(30));

        return $resultat;
    }

    /**
     * @return array{etat: string, controle: ?array<string, mixed>, adresse: ?string}
     */
    public function etat(string $cle): array
    {
        $reliee = $this->pont->estConfigure($cle);
        $controle = $reliee ? Cache::get($this->cleResultat($cle)) : null;
        $adresse = (string) config("integrations.ponts.{$cle}.adresse");

        return [
            'etat' => match (true) {
                ! $reliee => 'a_faire',
                $controle === null => 'a_controler',
                default => $controle['ok'] ? 'relie' : 'en_panne',
            },
            'controle' => $controle,
            'adresse' => str_starts_with($adresse, 'https://') ? rtrim($adresse, '/') : null,
        ];
    }

    /**
     * Demandé depuis la console. Quand l'hébergeur interdit au site de lancer un
     * programme, la commande de chaque minute s'en charge.
     *
     * @return ?array<string, mixed> Rien si le contrôle est remis à la minute suivante
     */
    public function demander(string $cle): ?array
    {
        if ($this->flow->joignableIci($cle)) {
            return $this->controler($cle);
        }
        Cache::put($this->cleDemande($cle), true, now()->addHour());

        return null;
    }

    public function controlerAttendues(): void
    {
        foreach (array_keys($this->catalogue->toutes()) as $cle) {
            if ($this->pont->estConfigure($cle) && (Cache::has($this->cleDemande($cle)) || Cache::missing($this->cleResultat($cle)))) {
                $this->controler($cle);
            }
        }
    }

    private function cleDemande(string $cle): string
    {
        return "suite.{$cle}.demande";
    }

    /** Propre aux réglages en cours : un ancien résultat ne vaut plus quand ils changent. */
    private function cleResultat(string $cle): string
    {
        return "suite.{$cle}.".hash('xxh128', serialize([config("integrations.ponts.{$cle}"), config("integrations.applications.{$cle}.url")]));
    }
}
