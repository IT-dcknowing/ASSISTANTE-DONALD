<?php

use Donalde\Suite\Acces;
use Donalde\Suite\Refus;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/*
| Pont entre Donalde et les applications du cabinet (SelFlow, ComptaFlow, RH Flow,
| GP Flow) installées sur le même serveur.
|
| Lancé par PontFlow dans un processus à part, il démarre l'application depuis son
| dossier et répond avec son propre code. Aucun de ses fichiers n'est modifié.
| Seules les demandes du catalogue passent. Une lecture est annulée à la fin : elle
| ne peut rien changer. Une écriture passe en entier ou pas du tout.
|
| La demande arrive en JSON par l'entrée standard, la réponse repart en JSON après
| une marque propre à l'appel. Rien ne passe par la ligne de commande.
*/

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

ini_set('display_errors', 'stderr');
$demande = json_decode((string) stream_get_contents(STDIN), true);
$repondre = function (int $code, mixed $corps, ?string $panne = null) use ($demande): never {
    echo "\n".($demande['marque'] ?? '').json_encode(['code' => $code, 'corps' => $corps, 'panne' => $panne], JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)."\n";
    exit;
};

$catalogue = require __DIR__.'/catalogue.php';
$application = is_array($demande) ? ($catalogue[$demande['application'] ?? ''] ?? null) : null;
$methode = (string) ($demande['methode'] ?? '');
$listeComptes = $methode === 'COMPTES';
$route = null;
$identifiant = null;

if ($application !== null && ! $listeComptes) {
    $communes = [
        ['GET', 'me', 'lire', 'moi', ''],
        ['GET', 'capabilities', 'lire', 'possibilites', ''],
    ];
    foreach ([...$communes, ...$application['routes']] as $candidate) {
        $motif = '#^/api/donald/'.str_replace('\{id\}', '(\d{1,18}|[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12})', preg_quote($candidate[1], '#')).'$#D';
        if ($candidate[0] === $methode && preg_match($motif, (string) ($demande['chemin'] ?? ''), $trouve) === 1) {
            $route = $candidate;
            $identifiant = $trouve[1] ?? null;
            break;
        }
    }
}
if ($application === null || ($route === null && ! $listeComptes)) {
    $repondre(0, null, 'demande refusée');
}

$dossier = rtrim((string) $demande['dossier'], '/');
foreach (['artisan', 'vendor/autoload.php', 'bootstrap/app.php', ...$application['reperes']] as $attendu) {
    if (! is_readable("{$dossier}/{$attendu}")) {
        $repondre(0, null, 'dossier');
    }
}
// Lancée par root, l'application créerait des fichiers que le site ne pourrait plus écrire.
if (function_exists('posix_geteuid') && posix_geteuid() === 0 && fileowner("{$dossier}/storage") !== 0) {
    $repondre(0, null, 'root');
}
if (! is_writable("{$dossier}/storage/logs")) {
    $repondre(0, null, 'ecriture');
}

try {
    chdir($dossier);
    require "{$dossier}/vendor/autoload.php";
    require_once __DIR__.'/acces/Refus.php';
    require_once __DIR__.'/acces/Acces.php';
    require_once __DIR__.'/acces/PointagesDuSocle.php';
    require_once __DIR__.'/acces/AccesRh.php';
    require_once __DIR__."/acces/{$application['classe']}.php";

    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    /** @var Application $laravel */
    $laravel = require "{$dossier}/bootstrap/app.php";
    $laravel->instance('request', Request::create('/', server: ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '127.0.0.1']));
    // Aucune session de Donalde dans l'application, et aucune trace de ses requêtes.
    $laravel->afterBootstrapping(LoadConfiguration::class, fn () => config(['session.driver' => 'array', 'telescope.enabled' => false]));
    $laravel->make(Kernel::class)->bootstrap();
} catch (Throwable $exception) {
    // Le détail reste dans les journaux, il peut contenir des réglages de l'application.
    fwrite(STDERR, get_class($exception).' : '.$exception->getMessage().' ('.basename($exception->getFile()).':'.$exception->getLine().")\n");
    $repondre(0, null, 'demarrage');
}

$ecrit = ! $listeComptes && $methode !== 'GET';
try {
    /** @var Acces $acces */
    $acces = new ('Donalde\\Suite\\'.$application['classe'])($application, (array) ($demande['droits'] ?? []), (int) ($demande['entreprise'] ?? 0), (bool) ($demande['vue_ensemble'] ?? false));

    DB::beginTransaction();
    try {
        if ($listeComptes) {
            $corps = ['data' => $acces->comptes(array_values(array_filter((array) ($demande['donnees']['mots'] ?? []), is_string(...))))];
        } else {
            $acces->ouvrir((int) $demande['compte'], $route[2]);
            $donnees = (array) ($demande['donnees'] ?? []);
            $corps = $acces->{$route[3]}(...($identifiant === null ? [$donnees] : [$identifiant, $donnees]));
        }
        $ecrit ? DB::commit() : DB::rollBack();
    } catch (Throwable $exception) {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        throw $exception;
    }
    if ($ecrit) {
        $laravel->terminate();
    }
} catch (Refus $refus) {
    $repondre($refus->statut, ['message' => $refus->getMessage()]);
} catch (ValidationException $exception) {
    $repondre(422, ['message' => implode(' ', array_merge(...array_values($exception->errors())))]);
} catch (ModelNotFoundException) {
    $repondre(404, ['message' => 'Introuvable dans '.$application['titre'].'.']);
} catch (AuthorizationException) {
    $repondre(403, ['message' => 'Accès refusé par '.$application['titre'].'.']);
} catch (HttpExceptionInterface $exception) {
    $repondre($exception->getStatusCode(), ['message' => $exception->getMessage() ?: 'Demande refusée par '.$application['titre'].'.']);
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception).' : '.$exception->getMessage().' ('.basename($exception->getFile()).':'.$exception->getLine().")\n");
    $repondre(500, ['message' => $application['titre'].' n’a pas pu répondre. Rien n’a changé.']);
}

$repondre($methode === 'POST' ? 201 : 200, Acces::alleger($corps));
