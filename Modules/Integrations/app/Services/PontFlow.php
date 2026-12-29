<?php

namespace Modules\Integrations\Services;

use GuzzleHttp\Psr7\Response as ReponsePsr;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Accès à une application Flow installée sur le même serveur, réglé dans config
 * « integrations.ponts ». Un processus PHP à part démarre l'application depuis son
 * dossier et exécute la demande avec son propre code : voir taskflow/pont.php pour
 * TASKFLOW et suite/pont.php pour les autres.
 * Réglé seulement par .env : personne ne choisit un dossier depuis l'interface.
 */
class PontFlow
{
    public function estConfigure(string $application): bool
    {
        return filled(config("integrations.ponts.{$application}.dossier"))
            && (int) config("integrations.ponts.{$application}.compte") > 0;
    }

    /** Certains hébergeurs interdisent proc_open au site, mais pas à la ligne de commande. */
    public function estPossible(): bool
    {
        return function_exists('proc_open');
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    public function executer(string $application, string $methode, string $chemin, array $donnees = []): Response
    {
        $reglages = (array) config("integrations.ponts.{$application}");
        if (! $this->estPossible()) {
            throw new LiaisonFlowImpossible('ce serveur interdit à Donalde de lancer un autre programme (proc_open)');
        }

        $marque = '<<<'.bin2hex(random_bytes(16)).'>>>';
        $processus = new Process(
            [$this->php($reglages), base_path('Modules/Integrations/'.($application === 'taskflow' ? 'taskflow' : 'suite').'/pont.php')],
            sys_get_temp_dir(),
            $this->environnement(),
            (string) json_encode([
                'marque' => $marque,
                'application' => $application,
                'dossier' => $reglages['dossier'],
                'entreprise' => (int) ($reglages['entreprise'] ?? 0),
                'vue_ensemble' => (bool) ($reglages['vue_ensemble'] ?? false),
                'compte' => (int) $reglages['compte'],
                'droits' => array_values(array_filter(array_map(trim(...), explode(',', (string) $reglages['droits'])))),
                'methode' => $methode,
                'chemin' => $chemin,
                'donnees' => $donnees,
            ]),
            (float) $reglages['delai'],
        );

        try {
            $processus->run();
        } catch (ProcessTimedOutException) {
            throw new LiaisonFlowImpossible('l’application n’a pas répondu à temps');
        } catch (Throwable $exception) {
            throw new LiaisonFlowImpossible('le programme PHP n’a pas pu démarrer', previous: $exception);
        }

        $reponse = json_decode(Str::after($processus->getOutput(), $marque), true);
        if (! str_contains($processus->getOutput(), $marque) || ! is_array($reponse) || (int) ($reponse['code'] ?? 0) < 100) {
            Log::warning('Donalde : pont Flow en échec', ['application' => $application, 'panne' => $reponse['panne'] ?? null, 'code' => $processus->getExitCode(), 'erreur' => Str::limit($processus->getErrorOutput(), 500)]);

            throw new LiaisonFlowImpossible(match (is_array($reponse) ? ($reponse['panne'] ?? null) : null) {
                'dossier' => 'le dossier indiqué n’est pas celui de l’application, ou Donalde n’a pas le droit de le lire',
                'root' => 'lancez cette commande avec l’utilisateur du site, pas avec root',
                'ecriture' => 'Donalde n’a pas le droit d’écrire dans le dossier storage de l’application : les deux sites n’ont sans doute pas le même utilisateur',
                'demande refusée' => 'cette demande n’existe pas dans cet accès',
                default => 'l’application n’a pas démarré, le détail est dans storage/logs de Donalde',
            });
        }

        return new Response(new ReponsePsr($reponse['code'], ['Content-Type' => 'application/json'], (string) json_encode($reponse['corps'])));
    }

    /**
     * Comptes de l'application parmi lesquels choisir au moment de la relier. Ne passe
     * que par la commande donalde:relier, avant tout réglage.
     *
     * @param  list<string>  $mots  Nom du propriétaire
     * @return list<array{id: int, name: string, role: string, company: ?string}>
     */
    public function comptes(string $application, array $mots): array
    {
        $reponse = $this->executer($application, 'COMPTES', '', ['mots' => $mots]);
        $reponse->throw();

        return array_values(array_filter((array) $reponse->json('data'), fn (mixed $c): bool => is_array($c) && (int) ($c['id'] ?? 0) > 0));
    }

    /**
     * Sans les réglages de Donalde : sinon l'application prendrait sa base et sa clé.
     *
     * @return array<string, string|false>
     */
    private function environnement(): array
    {
        $gardes = ['PATH', 'HOME', 'TMPDIR', 'TEMP', 'LANG', 'LC_ALL', 'TZ'];
        $retires = array_fill_keys(array_diff(array_keys($_SERVER + $_ENV + getenv()), $gardes), false);

        // L'application se comporte comme sur le web : elle notifie et note l'historique.
        return ['APP_RUNNING_IN_CONSOLE' => 'false'] + $retires;
    }

    /**
     * @param  array<string, mixed>  $reglages
     */
    private function php(array $reglages): string
    {
        return filled($reglages['php'] ?? null) ? (string) $reglages['php'] : ((new PhpExecutableFinder)->find(false) ?: 'php');
    }
}
