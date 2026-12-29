<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
| Pont entre Donalde et TaskFlow, quand les deux sont sur le même serveur.
|
| Lancé par PontFlow dans un processus à part, il démarre TaskFlow depuis son
| dossier et passe la demande par les mêmes contrôles et le même code que l'accès
| installé (AccesDonalde, DonaldeController). TaskFlow garde donc ses
| notifications et son historique, et aucun de ses fichiers n'est modifié.
|
| La demande arrive en JSON par l'entrée standard, la réponse repart en JSON
| après une marque propre à l'appel. Rien ne passe par la ligne de commande.
*/

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

ini_set('display_errors', 'stderr');
$demande = json_decode((string) stream_get_contents(STDIN), true);
$repondre = function (int $code, mixed $corps, ?string $panne = null) use ($demande): never {
    echo "\n".($demande['marque'] ?? '').json_encode(['code' => $code, 'corps' => $corps, 'panne' => $panne], JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR)."\n";
    exit;
};

if (! is_array($demande) || preg_match('#^/api/donald/[a-z]+(/\d+(/messages)?)?$#D', $demande['chemin'] ?? '') !== 1) {
    $repondre(0, null, 'demande refusée');
}

$dossier = rtrim((string) $demande['dossier'], '/');
foreach (['artisan', 'vendor/autoload.php', 'bootstrap/app.php', 'app/Models/Task.php', 'app/Models/UserChat.php'] as $attendu) {
    if (! is_readable("{$dossier}/{$attendu}")) {
        $repondre(0, null, 'dossier');
    }
}
// Lancé par root, TaskFlow créerait des fichiers que le site ne pourrait plus écrire.
if (function_exists('posix_geteuid') && posix_geteuid() === 0 && fileowner("{$dossier}/storage") !== 0) {
    $repondre(0, null, 'root');
}
if (! is_writable("{$dossier}/storage/logs")) {
    $repondre(0, null, 'ecriture');
}

try {
    chdir($dossier);
    require "{$dossier}/vendor/autoload.php";
    // Même si l'accès est aussi installé dans TaskFlow, c'est cette version qui sert.
    spl_autoload_register(function (string $classe): void {
        $fichier = [
            'App\Http\Middleware\AccesDonalde' => 'app/Http/Middleware/AccesDonalde.php',
            'App\Http\Controllers\Api\DonaldeController' => 'app/Http/Controllers/Api/DonaldeController.php',
        ][$classe] ?? null;
        if ($fichier !== null) {
            require __DIR__.'/'.$fichier;
        }
    }, prepend: true);

    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    /** @var Application $application */
    $application = require "{$dossier}/bootstrap/app.php";
    $application->instance('request', Request::create('/'));
    $noyau = $application->make(Kernel::class);
    $noyau->bootstrap();

    // Jeton d'un seul appel, jamais écrit : le contrôle d'accès reste le même partout.
    $jeton = bin2hex(random_bytes(32));
    config(['donalde' => [
        'empreinte' => hash('sha256', $jeton),
        'expire_le' => now()->addDay()->toDateString(),
        'utilisateur' => (int) $demande['compte'],
        'droits' => (array) $demande['droits'],
        'ips' => [],
    ]]);
    Route::prefix('api')->middleware('api')->group(__DIR__.'/routes/donalde.php');

    $adresse = rtrim((string) config('app.url'), '/').$demande['chemin'];
    $donnees = (array) ($demande['donnees'] ?? []);
    $lecture = $demande['methode'] === 'GET';
    $requete = Request::create($adresse, $demande['methode'], $lecture ? $donnees : [], server: [
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => 'application/json',
        'HTTP_AUTHORIZATION' => 'Bearer '.$jeton,
        'REMOTE_ADDR' => '127.0.0.1',
    ], content: $lecture ? null : (string) json_encode((object) $donnees));

    $reponse = $noyau->handle($requete);
    $noyau->terminate($requete, $reponse);
} catch (Throwable $exception) {
    // Le détail reste dans les journaux, il peut contenir des réglages de TaskFlow.
    fwrite(STDERR, get_class($exception).' : '.$exception->getMessage()."\n");
    $repondre(0, null, 'demarrage');
}

$repondre($reponse->getStatusCode(), json_decode((string) $reponse->getContent(), true));
