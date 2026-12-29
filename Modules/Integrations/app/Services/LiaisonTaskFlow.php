<?php

namespace Modules\Integrations\Services;

use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Modules\Integrations\Contracts\TaskFlow;
use Throwable;

/**
 * Contrôle de la liaison avec TASKFLOW. Le dernier résultat est gardé pour la
 * console : ouvrir la page ne démarre jamais TASKFLOW.
 */
class LiaisonTaskFlow
{
    private const DEMANDE = 'taskflow.controle.demande';

    public function __construct(private ClientFlow $flow, private BaseFlow $base) {}

    /**
     * Ne modifie rien dans TASKFLOW et ne rend aucun secret.
     *
     * @return array{ok: bool, message: string, voie: string, nom: ?string, actifs: int, ouvertes: int, droits: list<string>, alerte: ?string, le: string}
     */
    public function controler(): array
    {
        /** @var TaskFlow $taskFlow */
        $taskFlow = app(TaskFlow::class);
        $resultat = ['ok' => false, 'message' => '', 'voie' => '', 'nom' => null, 'actifs' => 0, 'ouvertes' => 0, 'droits' => [], 'alerte' => null, 'le' => now()->toIso8601String()];

        try {
            $resultat['voie'] = match (true) {
                $taskFlow instanceof TaskFlowBase => 'lecture directe de la base, en lecture seule',
                $this->flow->parAdresse('taskflow') => 'accès installé dans TASKFLOW, avec son jeton',
                default => 'par le dossier de TASKFLOW, sur ce serveur',
            };

            $employes = $taskFlow->employes();
            $resultat['nom'] = collect($employes)->firstWhere('soi', true)['nom'] ?? null;
            $resultat['actifs'] = count(array_filter($employes, fn (array $e): bool => $e['actif']));
            $aujourdhui = today()->toDateString();
            $resultat['ouvertes'] = count(array_filter($taskFlow->tachesDeLaPeriode($aujourdhui, $aujourdhui)['taches'], fn (array $t): bool => $t['statut'] !== 'done'));

            if ($taskFlow instanceof TaskFlowBase) {
                $enTrop = $this->base->droitsEnTrop('taskflow');
                $resultat['droits'] = ['lire'];
                $resultat['alerte'] = $enTrop === [] ? null : 'ce compte MySQL peut faire plus que lire ('.implode(', ', array_slice($enTrop, 0, 6)).'). Donalde n’écrit rien, mais gardez seulement SELECT';
            } else {
                $resultat['droits'] = array_values(array_filter((array) ($this->flow->executer('taskflow', 'GET', '/api/donald/capabilities')['droits'] ?? []), is_string(...)));
            }
            $resultat['ok'] = true;
        } catch (Throwable $exception) {
            report($exception);
            $resultat['message'] = match (true) {
                $exception instanceof LiaisonFlowImpossible => $exception->getMessage(),
                $exception instanceof RequestException && in_array($exception->response->status(), [401, 403], true) => 'TASKFLOW refuse l’accès. Le compte relié doit être un employé actif, avec une société, et le droit « lire » doit être accordé',
                default => 'TASKFLOW ne répond pas comme prévu, le détail est dans storage/logs',
            };
        }

        Cache::forget(self::DEMANDE);
        Cache::put($this->cle(), $resultat, now()->addDays(2));

        return $resultat;
    }

    /**
     * Ce que la console affiche.
     *
     * @return array{etat: string, controle: ?array<string, mixed>, adresse: ?string}
     */
    public function etat(): array
    {
        /** @var TaskFlow $taskFlow */
        $taskFlow = app(TaskFlow::class);
        $adresse = (string) (config('integrations.ponts.taskflow.adresse') ?: config('integrations.applications.taskflow.url'));
        $controle = $taskFlow->estConfigure() ? Cache::get($this->cle()) : null;

        return [
            'etat' => match (true) {
                ! $taskFlow->estConfigure() => 'a_faire',
                $controle === null => 'a_controler',
                ! $controle['ok'] => 'en_panne',
                $taskFlow->lectureSeule() => 'lecture',
                default => 'relie',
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
    public function demander(): ?array
    {
        if (app(TaskFlow::class)->joignableIci()) {
            return $this->controler();
        }
        Cache::put(self::DEMANDE, true, now()->addHour());

        return null;
    }

    public function estAttendu(): bool
    {
        return Cache::has(self::DEMANDE) || Cache::missing($this->cle());
    }

    /** Propre aux réglages en cours : un ancien résultat ne vaut plus quand ils changent. */
    private function cle(): string
    {
        return 'taskflow.controle.'.hash('xxh128', serialize([
            config('integrations.ponts.taskflow'), config('integrations.applications.taskflow.url'),
            config('integrations.applications.taskflow.jeton'), config('integrations.bases.taskflow.compte'),
        ]));
    }
}
