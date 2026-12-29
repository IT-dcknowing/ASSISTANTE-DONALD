<?php

use App\Models\User;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/*
| Relie TaskFlow à Donalde. À poser à la racine de TaskFlow (à côté du fichier « artisan »).
|
|   php installer-donalde.php 12          installe, au nom du compte numéro 12
|   php installer-donalde.php 12 lecture  pareil, mais Donalde ne peut que lire
|   php installer-donalde.php jeton       remplace le jeton (l'ancien ne marche plus)
|   php installer-donalde.php verifier    contrôle que tout répond, sans rien modifier
|   php installer-donalde.php retirer     enlève tout et remet TaskFlow comme avant
|
| Ce script ajoute 4 fichiers et une ligne à routes/api.php. Il ne touche ni à la
| base de données, ni au fichier .env, ni aux autres fichiers. Il ne s'exécute pas
| depuis un navigateur. Supprimez-le une fois l'installation finie.
*/

const VERSION_MIN = '8.1.0';
const DEBUT = '// >>> Donalde (ajouté par installer-donalde.php)';
const FIN = '// <<< Donalde';
const REGLAGES = 'config/donalde.php';
const CONTROLE_REUSSI = 42;

const FICHIERS = [
    // {{FICHIERS}}
];

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
if (version_compare(PHP_VERSION, VERSION_MIN, '<')) {
    arreter('Il faut PHP '.VERSION_MIN.' ou plus récent (ici : '.PHP_VERSION.'). Essayez « php8.1 installer-donalde.php … ».');
}

chdir(__DIR__);
foreach (['artisan', 'routes/api.php', 'app/Models/Task.php', 'app/Models/TaskboardColumn.php', 'app/Models/UserChat.php'] as $attendu) {
    if (! is_file($attendu)) {
        arreter("Ce dossier n'est pas celui de TaskFlow : « {$attendu} » est introuvable. Posez le script à côté du fichier « artisan ».");
    }
}

$demande = (string) ($argv[1] ?? '');
// Pose déjà faite à la main : la mélanger avec celle du script casserait les adresses.
if ($demande !== 'verifier' && str_contains(sansBloc(file_get_contents('routes/api.php')), 'donalde.php')) {
    arreter('La ligne de Donalde a déjà été ajoutée à la main dans routes/api.php. Enlevez cette ligne et le fichier '.REGLAGES.', puis relancez.');
}
match (true) {
    ctype_digit($demande) && (int) $demande > 0 => installer((int) $demande, array_slice($argv, 2)),
    $demande === 'jeton' => changerJeton(),
    $demande === 'verifier' => verifier(),
    $demande === 'retirer' => retirer(),
    default => arreter("Indiquez le numéro du compte, par exemple : php installer-donalde.php 12\nAutres commandes : verifier, jeton, retirer."),
};

function installer(int $compte, array $options): void
{
    if (array_diff($options, ['lecture', 'oui', 'sans-base']) !== []) {
        arreter('Option inconnue. Options possibles : lecture, oui, sans-base.');
    }

    if (in_array('sans-base', $options, true)) {
        dire("Compte {$compte} non contrôlé (option sans-base).");
    } else {
        $fiche = lireCompte($compte);
        dire("Compte {$compte} : {$fiche['nom']} ({$fiche['email']}), {$fiche['role']}, société « {$fiche['societe']} ».");
        if (! in_array('oui', $options, true) && ! confirmer('Donalde agira en son nom. Est-ce la bonne personne ?')) {
            arreter('Rien n’a été modifié.');
        }
    }

    // Une nouvelle installation garde le jeton existant : Donalde reste relié.
    $anciens = lireReglages();
    $jeton = $anciens === null ? bin2hex(random_bytes(32)) : null;
    $reglages = [
        'empreinte' => $jeton === null ? $anciens['empreinte'] : hash('sha256', $jeton),
        'expire_le' => $jeton === null ? $anciens['expire_le'] : date('Y-m-d', strtotime('+1 year')),
        'utilisateur' => $compte,
        'droits' => in_array('lecture', $options, true) ? ['lire'] : ['lire', 'ecrire', 'message', 'supprimer'],
        'ips' => $anciens['ips'] ?? [],
    ];

    if (preg_match('/\?>\s*$/', file_get_contents('routes/api.php')) === 1) {
        arreter('routes/api.php se termine par « ?> » : effacez cette fin de fichier, puis relancez.');
    }

    $avant = [];
    foreach ([...array_keys(FICHIERS), REGLAGES, 'routes/api.php'] as $chemin) {
        $avant[$chemin] = is_file($chemin) ? file_get_contents($chemin) : null;
    }

    try {
        foreach (FICHIERS as $chemin => $contenu) {
            ecrire($chemin, $contenu);
        }
        ecrire(REGLAGES, texteReglages($reglages));
        ecrire('routes/api.php', sansBloc($avant['routes/api.php'])."\n".DEBUT."\nrequire __DIR__.'/donalde.php';\n".FIN."\n");
    } catch (Throwable $e) {
        restaurer($avant);
        arreter('Installation annulée, TaskFlow est comme avant : '.$e->getMessage());
    }
    dire('Fichiers posés : '.implode(', ', array_keys($avant)).'.');

    viderCaches();
    $code = in_array('sans-base', $options, true) ? null : relancer('verifier');
    if ($code === null) {
        dire('Contrôle non fait. À lancer sur le serveur : php installer-donalde.php verifier');
    } elseif ($code !== CONTROLE_REUSSI) {
        restaurer($avant);
        viderCaches();
        arreter('Le contrôle a échoué : TaskFlow a été remis comme avant. Envoyez les lignes ÉCHEC ci-dessus à la personne qui vous a donné ce script.');
    }

    if ($jeton !== null) {
        montrerJeton($jeton, $reglages['expire_le']);
    } else {
        dire('Jeton inchangé, rien à refaire dans Donalde. Pour en changer : php installer-donalde.php jeton');
    }
    dire("Dernière étape : ajoutez les fichiers posés à votre dépôt, sinon la prochaine mise en ligne les effacerait.\nPuis supprimez installer-donalde.php.");
}

function changerJeton(): void
{
    $reglages = lireReglages() ?? arreter('Donalde n’est pas installé ici.');
    $jeton = bin2hex(random_bytes(32));
    $reglages['empreinte'] = hash('sha256', $jeton);
    $reglages['expire_le'] = date('Y-m-d', strtotime('+1 year'));
    ecrire(REGLAGES, texteReglages($reglages));
    viderCaches();
    montrerJeton($jeton, $reglages['expire_le']);
    dire("L'ancien jeton est annulé. S'il marche encore après deux minutes, redémarrez PHP chez votre hébergeur.");
}

/**
 * Interroge les vraies adresses, avec un jeton provisoire gardé en mémoire. Lecture seule.
 */
function verifier(): void
{
    demarrer();
    if (config('donalde') === null) {
        arreter('Donalde n’est pas installé ici.');
    }

    $provisoire = bin2hex(random_bytes(32));
    $expire = (string) config('donalde.expire_le');
    config(['donalde.empreinte' => hash('sha256', $provisoire), 'donalde.ips' => [], 'donalde.expire_le' => date('Y-m-d', strtotime('+2 days'))]);
    $noyau = app(Kernel::class);

    $appeler = function (string $chemin, ?string $jeton) use ($noyau): array {
        app('auth')->forgetGuards();
        $requete = Request::create('/api/donald/'.$chemin, 'GET', server: array_filter([
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => $jeton === null ? null : 'Bearer '.$jeton,
        ]));
        $reponse = $noyau->handle($requete);
        $erreur = ($reponse->exception ?? null)?->getMessage();

        return [$reponse->getStatusCode(), json_decode((string) $reponse->getContent(), true) ?: [], $erreur];
    };

    $echecs = 0;
    foreach ([['sans jeton', null], ['avec un faux jeton', str_repeat('0', 64)]] as [$nom, $jeton]) {
        [$code] = $appeler('tasks', $jeton);
        dire(($code === 401 ? 'OK     ' : 'ÉCHEC  ')."{$nom} : ".($code === 401 ? 'entrée refusée' : "réponse {$code} au lieu d'un refus"));
        $echecs += $code === 401 ? 0 : 1;
    }
    foreach (['capabilities' => 'accès', 'employees?per_page=200' => 'collaborateurs', 'tasks?status=open&per_page=1' => 'tâches ouvertes'] as $chemin => $nom) {
        [$code, $corps, $erreur] = $appeler($chemin, $provisoire);
        $detail = $code === 200 ? (isset($corps['meta']['total']) ? $corps['meta']['total'] : 'ouvert ('.implode(', ', $corps['droits'] ?? []).')') : "réponse {$code} ".($erreur ?? $corps['message'] ?? '');
        dire(($code === 200 ? 'OK     ' : 'ÉCHEC  ')."{$nom} : {$detail}");
        $echecs += $code === 200 ? 0 : 1;
    }
    dire("Jeton valable jusqu'au {$expire}.");
    // Un code à part : un arrêt imprévu ne doit pas passer pour un contrôle réussi.
    exit($echecs === 0 ? (getenv('DONALDE_CONTROLE') === '1' ? CONTROLE_REUSSI : 0) : 1);
}

function retirer(): void
{
    ecrire('routes/api.php', sansBloc(file_get_contents('routes/api.php')));
    foreach ([...array_keys(FICHIERS), REGLAGES] as $chemin) {
        if (is_file($chemin)) {
            unlink($chemin);
        }
    }
    viderCaches();
    dire('Donalde est retiré : ses fichiers sont effacés, routes/api.php est comme avant et le jeton est annulé.
Si Donalde entre encore après deux minutes, redémarrez PHP chez votre hébergeur.');
}

function lireCompte(int $id): array
{
    try {
        demarrer();
        $compte = User::withoutGlobalScopes()->find($id);
        $roles = $compte === null ? [] : $compte->roles()->pluck('name')->all();
        $societe = $compte === null ? null : DB::table('companies')->where('id', $compte->company_id)->value('company_name');
    } catch (Throwable $e) {
        arreter("La base de TaskFlow ne répond pas : {$e->getMessage()}\nLancez ce script sur le serveur, ou ajoutez « sans-base » si vous préparez les fichiers sur votre ordinateur.");
    }

    if ($compte === null) {
        arreter("Aucun compte numéro {$id} dans TaskFlow.");
    }
    if ($compte->status !== 'active') {
        arreter("Le compte {$id} ({$compte->name}) est désactivé.");
    }
    if (empty($compte->company_id)) {
        arreter("Le compte {$id} ({$compte->name}) n'est rattaché à aucune société : c'est un compte de plateforme. Prenez le compte habituel de la personne, dans la société du cabinet.");
    }
    if (array_intersect($roles, ['admin', 'employee']) === []) {
        arreter("Le compte {$id} ({$compte->name}) est celui d'un client. Prenez un compte du cabinet.");
    }

    return [
        'nom' => $compte->name,
        'email' => preg_replace('/^(.{2})[^@]*/u', '$1…', (string) $compte->email),
        'role' => in_array('admin', $roles, true) ? 'administrateur' : 'employé',
        'societe' => $societe ?? 'sans nom',
    ];
}

function demarrer(): void
{
    static $fait = false;
    if ($fait) {
        return;
    }
    if (! is_file('vendor/autoload.php')) {
        throw new RuntimeException('le dossier « vendor » manque');
    }
    require_once __DIR__.'/vendor/autoload.php';
    $application = require __DIR__.'/bootstrap/app.php';
    $application->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $fait = true;
}

/**
 * Laravel relit ses réglages et ses adresses ; ce qui était en cache y est remis.
 */
function viderCaches(): void
{
    $enCache = is_file('bootstrap/cache/config.php');
    foreach (['bootstrap/cache/config.php', ...(glob('bootstrap/cache/routes-*.php') ?: [])] as $cache) {
        if (is_file($cache)) {
            unlink($cache);
        }
    }
    if ($enCache) {
        dire('La configuration était en cache. Vous pouvez la remettre avec : php artisan config:cache');
    }
}

function relancer(string $commande): ?int
{
    if (! function_exists('proc_open')) {
        return null;
    }
    putenv('DONALDE_CONTROLE=1');
    $processus = @proc_open([PHP_BINARY, __FILE__, $commande], [STDIN, STDOUT, STDERR], $tuyaux);

    return is_resource($processus) ? proc_close($processus) : null;
}

function lireReglages(): ?array
{
    if (! is_file(REGLAGES)) {
        return null;
    }
    $reglages = include REGLAGES;

    return is_array($reglages) && strlen((string) ($reglages['empreinte'] ?? '')) === 64 ? $reglages : null;
}

function texteReglages(array $r): string
{
    $liste = fn (array $valeurs): string => '['.implode(', ', array_map(fn (string $v): string => var_export($v, true), $valeurs)).']';

    return <<<PHP
    <?php

    /*
    | Accès de Donalde à TaskFlow. Le jeton lui-même n'est écrit nulle part : ce fichier
    | n'en garde que l'empreinte, qui ne permet pas de le retrouver.
    */
    return [
        'empreinte' => '{$r['empreinte']}',
        'expire_le' => '{$r['expire_le']}',
        // Compte au nom duquel Donalde agit.
        'utilisateur' => {$r['utilisateur']},
        // Ce que Donalde peut faire : lire, ecrire, message, supprimer. Retirez un mot pour l'interdire.
        'droits' => {$liste($r['droits'])},
        // Facultatif : adresses IP autorisées. Vide : toutes, avec le jeton.
        'ips' => {$liste($r['ips'])},
    ];

    PHP;
}

function sansBloc(string $routes): string
{
    // Exactement ce que l'installation ajoute, pour rendre le fichier tel qu'il était.
    return preg_replace('~\R'.preg_quote(DEBUT, '~').'.*?'.preg_quote(FIN, '~').'\R?~s', '', $routes);
}

function ecrire(string $chemin, string $contenu): void
{
    token_get_all($contenu, TOKEN_PARSE); // Lève une erreur si le PHP est invalide.
    if (! is_dir(dirname($chemin)) && ! mkdir(dirname($chemin), 0755, true)) {
        throw new RuntimeException("impossible de créer le dossier de {$chemin}");
    }
    $provisoire = $chemin.'.donalde-tmp';
    if (@file_put_contents($provisoire, $contenu) !== strlen($contenu)) {
        @unlink($provisoire);
        throw new RuntimeException("impossible d'écrire {$chemin} (droits du dossier ou disque plein)");
    }
    @chmod($provisoire, is_file($chemin) ? fileperms($chemin) & 0777 : 0644);
    if (! rename($provisoire, $chemin)) {
        @unlink($provisoire);
        throw new RuntimeException("impossible d'écrire {$chemin}");
    }
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($chemin, true);
    }
}

function restaurer(array $avant): void
{
    foreach ($avant as $chemin => $contenu) {
        if ($contenu !== null) {
            file_put_contents($chemin, $contenu);
        } elseif (is_file($chemin)) {
            unlink($chemin);
        }
    }
}

function montrerJeton(string $jeton, string $expire): void
{
    dire("\n--------------------------------------------------------------------\nJETON DE DONALDE, affiché une seule fois :\n\n{$jeton}\n\nÀ coller dans Donalde : Console, Connexions, TASKFLOW.\nIl vaut un mot de passe : ni message, ni capture, ni dépôt.\nValable jusqu'au {$expire}.\n--------------------------------------------------------------------\n");
}

function confirmer(string $question): bool
{
    echo $question.' (oui / non) ';

    return in_array(mb_strtolower(trim((string) fgets(STDIN))), ['oui', 'o'], true);
}

function dire(string $texte): void
{
    echo $texte."\n";
}

function arreter(string $texte): never
{
    fwrite(STDERR, $texte."\n");
    exit(1);
}
