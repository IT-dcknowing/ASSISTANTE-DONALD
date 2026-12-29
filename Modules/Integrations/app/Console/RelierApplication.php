<?php

namespace Modules\Integrations\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Modules\Core\Enums\Role;
use Modules\Core\Models\AuditLog;
use Modules\Core\Support\Configuration;
use Modules\Integrations\Services\CatalogueSuite;
use Modules\Integrations\Services\ClientFlow;
use Modules\Integrations\Services\DossierTaskFlow;
use Modules\Integrations\Services\FichierEnv;
use Modules\Integrations\Services\LiaisonFlowImpossible;
use Modules\Integrations\Services\LiaisonSuite;
use Modules\Integrations\Services\PontFlow;
use Symfony\Component\Console\Question\ConfirmationQuestion;
use Throwable;

/**
 * Relie SelFlow, ComptaFlow, RH Flow ou GP Flow par son dossier, comme TASKFLOW :
 * trouve le dossier, montre les comptes par leur nom, demande un oui, puis écrit
 * dans le .env de Donalde et nulle part ailleurs.
 */
class RelierApplication extends Command
{
    protected $signature = 'donalde:relier
        {application? : selflow, comptaflow, rhflow ou gpflow ; sans nom, montre l’état de toutes}
        {numero? : Numéro du compte au nom duquel Donalde agira ; sans numéro, la liste s’affiche}
        {--nom= : Nom du compte ou de l’entreprise à chercher, au lieu de celui du propriétaire}
        {--dossier= : Dossier de l’application, celui qui contient artisan}
        {--adresse= : Adresse de l’application (https://…)}
        {--entreprise= : Numéro de l’entreprise du propriétaire dans l’application}
        {--changer : Relier de nouveau une application déjà reliée}';

    protected $description = 'Relie une application du cabinet installée sur ce serveur, ou contrôle sa liaison. N’affiche aucun secret et ne change rien dans l’application';

    /** Copies d'essai ou de sauvegarde : jamais choisies sans le dire. */
    private const COPIE = '/(?:^|[-_.\/])(?:dev|devel|test|tests|recette|staging|old|ancien|copie|copy|backup|bak|sauvegarde)(?:$|[-_.\/\d])/i';

    public function __construct(private CatalogueSuite $catalogue, private LiaisonSuite $liaison, private PontFlow $pont, private ClientFlow $flow, private DossierTaskFlow $dossiers, private FichierEnv $env)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $nom = $this->argument('application');
        if ($nom === null) {
            return $this->toutes();
        }

        $application = $this->catalogue->trouver((string) $nom);
        if ($application === null) {
            $this->error(match (strtolower(trim((string) $nom))) {
                'taskflow' => 'TASKFLOW a sa propre commande : php artisan donalde:taskflow NUMERO --adresse=https://…',
                default => "Application inconnue : {$nom}. Choix : ".implode(', ', array_column($this->catalogue->toutes(), 'commande')).'.',
            });

            return self::FAILURE;
        }

        if ($this->pont->estConfigure($application['cle']) && $this->argument('numero') === null && ! $this->option('changer')) {
            $this->line("{$application['titre']} est déjà relié. Pour changer de compte ou de dossier, ajoutez --changer.");

            return $this->montrer($application, $this->liaison->controler($application['cle']));
        }

        return $this->relier($application);
    }

    /**
     * @param  array<string, mixed>  $application
     */
    private function relier(array $application): int
    {
        ['cle' => $cle, 'titre' => $titre, 'env' => $env] = $application;
        $numero = $this->argument('numero');
        if ($numero !== null && preg_match('/^[1-9]\d{0,9}$/', (string) $numero) !== 1) {
            return $this->refus('Le numéro du compte doit être un nombre.');
        }
        $adresse = rtrim((string) $this->option('adresse'), '/');
        if ($adresse !== '' && (! str_starts_with($adresse, 'https://') || filter_var($adresse, FILTER_VALIDATE_URL) === false)) {
            return $this->refus('L’adresse doit commencer par https://');
        }
        if ($this->flow->parAdresse($cle)) {
            return $this->refus("Un jeton {$application['nom']} est enregistré dans la console et passe avant. Effacez-le (Connexions, Suite Flow, {$application['nom']}, Délier), puis relancez.");
        }

        $dossier = $this->dossier($application, $adresse);
        if ($dossier === null) {
            return self::FAILURE;
        }
        $adresse = $adresse ?: (string) $this->dossiers->adresse($dossier);

        // Essai avec ces valeurs avant d'écrire quoi que ce soit.
        config([
            "integrations.ponts.{$cle}.dossier" => $dossier,
            "integrations.ponts.{$cle}.adresse" => $adresse ?: null,
            "integrations.ponts.{$cle}.compte" => (int) $numero,
            "integrations.ponts.{$cle}.entreprise" => max(0, (int) $this->option('entreprise')),
            "integrations.ponts.{$cle}.php" => config("integrations.ponts.{$cle}.php") ?: PHP_BINARY,
        ]);

        $compte = $numero === null ? $this->choisirCompte($application) : (int) $numero;
        if ($compte === null) {
            return self::FAILURE;
        }
        config(["integrations.ponts.{$cle}.compte" => $compte]);

        $resultat = $this->liaison->controler($cle);
        if (! $resultat['ok'] || blank($resultat['nom'])) {
            return $this->refus('Rien n’a été écrit. '.ucfirst($resultat['message'] ?: 'le nom de ce compte n’a pas pu être lu').'.');
        }
        if ((int) $this->option('entreprise') > 0 && $resultat['entreprise'] === null) {
            return $this->refus("Rien n’a été écrit. Ce compte ne voit pas l’entreprise n° {$this->option('entreprise')} dans {$titre}.");
        }

        $this->newLine();
        $this->line("Compte n° {$compte} dans {$titre} : {$resultat['nom']}, {$resultat['role']}.");
        $this->line('Il voit : '.$this->perimetre($resultat).'.');
        if ($resultat['entreprise'] === null && $resultat['entreprises'] > 1 && ($entreprise = $this->choisirEntreprise($application)) !== null) {
            config(["integrations.ponts.{$cle}.entreprise" => $entreprise]);
            $resultat = $this->liaison->controler($cle);
            if (! $resultat['ok'] || $resultat['entreprise'] === null) {
                return $this->refus("Rien n’a été écrit. Ce compte ne voit pas l’entreprise n° {$entreprise} dans {$titre}.");
            }
            $this->line("Entreprise prise quand aucune n’est nommée : {$resultat['entreprise']}.");
        }
        if (! $this->accord("Donalde agira au nom de {$resultat['nom']} dans {$titre}. Est-ce le bon compte ?")) {
            $this->warn('Rien n’a été écrit.');

            return self::FAILURE;
        }

        $lignes = [
            "{$env}_DOSSIER" => $dossier,
            "{$env}_COMPTE_ID" => $compte,
            "{$env}_ENTREPRISE_ID" => (int) config("integrations.ponts.{$cle}.entreprise") ?: '',
            "{$env}_DROITS" => (string) config("integrations.ponts.{$cle}.droits"),
            "{$env}_ADRESSE" => str_starts_with($adresse, 'https://') ? $adresse : '',
            "{$env}_PHP" => (string) config("integrations.ponts.{$cle}.php"),
        ];
        try {
            $this->env->poser($lignes, "{$application['nom']}, relié par php artisan donalde:relier");
        } catch (LiaisonFlowImpossible $exception) {
            $this->error("{$titre} répond, mais {$exception->getMessage()}. Ajoutez ces lignes vous-même dans le .env de Donalde :");
            foreach ($lignes as $nom => $valeur) {
                $this->line("{$nom}=\"{$valeur}\"");
            }

            return self::FAILURE;
        }

        AuditLog::noter('flow.relie', details: ['application' => $cle, 'compte' => $resultat['nom'], 'dossier' => basename($dossier)], acteur: 'systeme');
        $this->info("Réglages écrits dans le .env de Donalde. Rien n’a changé dans {$titre}.");
        if ($this->laravel->configurationIsCached()) {
            $this->callSilently('config:cache');
        }
        $this->callSilently('queue:restart');

        return $this->montrer($application, $resultat);
    }

    /**
     * @param  array<string, mixed>  $application
     */
    private function dossier(array $application, string $adresse): ?string
    {
        $titre = $application['titre'];
        $donne = $this->option('dossier');
        if (is_string($donne) && $donne !== '') {
            $reel = realpath($donne);
            // Le dossier du site est souvent donné avec « public » au bout.
            $reel = $reel !== false && basename($reel) === 'public' ? dirname($reel) : $reel;
            if ($reel === false || ! CatalogueSuite::estSonDossier($application, $reel)) {
                $this->error("Ce dossier n’est pas celui de {$titre}. ".($reel === false ? 'Il n’existe pas, ou Donalde ne peut pas le lire.' : 'Il y manque : '.implode(', ', CatalogueSuite::fichiersManquants($application, $reel)).'.'));

                return null;
            }

            return $this->confirmerCopie($titre, $reel) ? $reel : null;
        }

        $this->line("Recherche du dossier de {$titre} sur ce serveur…");
        $trouves = $this->dossiers->chercher(null, fn (string $d): bool => CatalogueSuite::estSonDossier($application, $d));
        if ($adresse !== '') {
            $memes = array_values(array_filter($trouves, fn (array $t): bool => DossierTaskFlow::memeSite($t['adresse'], $adresse)));
            $trouves = $memes !== [] ? $memes : $trouves;
        }
        if ($trouves === []) {
            $this->error("{$titre} n’est pas dans les dossiers que Donalde peut voir. Donnez son dossier : --dossier=/chemin/du/dossier");

            return null;
        }

        $vrais = array_values(array_filter($trouves, fn (array $t): bool => ! $this->estCopie($t['dossier'], $t['adresse'])));
        $choix = $vrais !== [] ? $vrais : $trouves;
        if (count($choix) > 1) {
            $this->warn("Plusieurs dossiers ressemblent à {$titre} :");
            foreach ($choix as $i => $t) {
                $this->line('  '.($i + 1).". {$t['dossier']} (".($t['adresse'] ?? 'sans adresse').')');
            }
            $rang = (int) $this->ask('Le numéro de la bonne ligne (Entrée pour arrêter)');
            if (! isset($choix[$rang - 1])) {
                $this->warn('Rien n’a été écrit.');

                return null;
            }

            $choix = [$choix[$rang - 1]];
        }

        $this->line("Dossier trouvé : {$choix[0]['dossier']}");

        return $this->confirmerCopie($titre, $choix[0]['dossier'], $choix[0]['adresse']) ? $choix[0]['dossier'] : null;
    }

    private function confirmerCopie(string $titre, string $dossier, ?string $adresse = null): bool
    {
        if (! $this->estCopie($dossier, $adresse ?? $this->dossiers->adresse($dossier))) {
            return true;
        }
        $this->warn("Ce dossier ressemble à une copie d’essai de {$titre}, pas au vrai site.");
        if ($this->accord('Voulez-vous quand même relier cette copie ?')) {
            return true;
        }
        $this->warn('Rien n’a été écrit.');

        return false;
    }

    private function estCopie(string $dossier, ?string $adresse): bool
    {
        return preg_match(self::COPIE, basename($dossier)) === 1
            || preg_match(self::COPIE, basename(dirname($dossier))) === 1
            || preg_match(self::COPIE, (string) parse_url((string) $adresse, PHP_URL_HOST)) === 1;
    }

    /**
     * @param  array<string, mixed>  $application
     */
    private function choisirCompte(array $application): ?int
    {
        $titre = $application['titre'];
        $cherche = trim((string) $this->option('nom'));
        $proprietaire = User::query()->where('role', Role::Proprietaire)->where('actif', true)->orderBy('id')->value('name');
        // Le mot le plus long du nom suffit et résiste à l'ordre nom, prénom.
        $mots = collect(preg_split('/[\s,.-]+/u', (string) $proprietaire, -1, PREG_SPLIT_NO_EMPTY))->filter(fn (string $m): bool => mb_strlen($m) >= 3)->sortByDesc(fn (string $m): int => mb_strlen($m))->take(1)->values()->all();
        $mots = $cherche !== '' ? [$cherche] : $mots;

        while (true) {
            try {
                $comptes = $this->pont->comptes($application['cle'], $mots);
            } catch (LiaisonFlowImpossible $exception) {
                $this->error('Rien n’a été écrit. '.ucfirst($exception->getMessage()).'.');

                return null;
            } catch (RequestException $exception) {
                $this->error('Rien n’a été écrit. '.($exception->response->json('message') ?: "{$titre} n’a pas répondu."));

                return null;
            }

            $this->newLine();
            $this->line($comptes === [] ? "Aucun compte ne convient dans {$titre}." : "Comptes de {$titre} qui peuvent convenir :");
            if ($comptes !== []) {
                $this->table(['N°', 'Nom', 'Rôle', 'Entreprise'], array_map(fn (array $c): array => [$c['id'], $c['name'] ?? '', $c['role'] ?? '', $c['company'] ?? 'toutes'], $comptes));
            }

            $reponse = trim((string) $this->ask('Le numéro du compte à relier, ou un nom de personne ou d’entreprise à chercher (Entrée pour arrêter)'));
            if ($reponse === '') {
                $this->warn('Rien n’a été écrit.');

                return null;
            }
            if (preg_match('/^[1-9]\d{0,9}$/', $reponse) === 1) {
                return (int) $reponse;
            }
            $mots = preg_split('/\s+/u', mb_substr($reponse, 0, 80), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }
    }

    /**
     * Un compte qui voit plusieurs entreprises n'en a souvent aucune à lui : le
     * propriétaire peut dire laquelle est la sienne, ou passer.
     *
     * @param  array<string, mixed>  $application
     */
    private function choisirEntreprise(array $application): ?int
    {
        while (($reponse = trim((string) $this->ask('Quelle entreprise est celle du propriétaire ? Son nom ou son numéro (Entrée pour aucune)'))) !== '') {
            if (preg_match('/^[1-9]\d{0,9}$/', $reponse) === 1) {
                return (int) $reponse;
            }
            try {
                $entreprises = $this->flow->executer($application['cle'], 'GET', '/api/donald/companies', ['q' => mb_substr($reponse, 0, 80)])['data'] ?? [];
            } catch (Throwable) {
                $entreprises = [];
            }
            $this->line($entreprises === [] ? "Aucune entreprise de ce nom dans {$application['titre']}." : 'Entreprises trouvées :');
            foreach (array_slice($entreprises, 0, 20) as $e) {
                $this->line("  {$e['id']}. {$e['name']}");
            }
        }

        return null;
    }

    private function toutes(): int
    {
        foreach ($this->catalogue->toutes() as $cle => $application) {
            if ($this->pont->estConfigure($cle)) {
                $resultat = $this->liaison->controler($cle);
                $this->line("{$application['titre']} : ".($resultat['ok'] ? "reliée au compte de {$resultat['nom']}, qui voit {$this->perimetre($resultat)}." : 'la liaison ne répond pas. '.ucfirst($resultat['message']).'.'));
            } else {
                $this->line("{$application['titre']} : ".mb_strtolower(Configuration::PAS_TERMINEE).". Commande : php artisan donalde:relier {$application['commande']}");
            }
        }

        // Aide à situer une application dont on ne connaît pas encore le dossier.
        $autres = $this->dossiers->chercher(null, fn (string $d): bool => $d !== base_path() && @is_file("{$d}/artisan"));
        if ($autres !== []) {
            $this->newLine();
            $this->line('Applications vues sur ce serveur :');
            foreach ($autres as $t) {
                $this->line("  {$t['dossier']} (".($t['adresse'] ?? 'sans adresse').')');
            }
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $application
     * @param  array<string, mixed>  $r
     */
    private function montrer(array $application, array $r): int
    {
        if (! $r['ok']) {
            return $this->refus("Contrôle échoué pour {$application['titre']} : {$r['message']}.");
        }
        $this->line("Compte relié : {$r['nom']}, {$r['role']}.");
        $this->line('Entreprises : '.$this->perimetre($r).'.');
        if ($r['application'] !== null) {
            $this->line("Vue d’ensemble : {$r['application']} entreprises dans toute l’application, en lecture seule.");
        }
        if ($r['pointages'] !== null) {
            $this->line($r['dernier_pointage'] === null ? 'Pointages : aucun ici pour cette entreprise.' : 'Pointages : dernier le '.Carbon::parse($r['dernier_pointage'])->format('d/m/Y').", {$r['pointages']} sur les 30 derniers jours.");
        }
        $this->line('Donalde peut : '.str_replace('ecrire', 'écrire', implode(', ', $r['droits'])).'.');
        $this->info("La liaison avec {$application['titre']} marche.");

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $r
     */
    private function perimetre(array $r): string
    {
        $nombre = $r['toutes'] ? "toutes les entreprises ({$r['entreprises']})" : "{$r['entreprises']} entreprise(s)";

        return $nombre.($r['entreprise'] !== null ? ", dont {$r['entreprise']} par défaut" : '');
    }

    private function refus(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }

    /** « oui » compte autant que « yes » ; toute autre réponse vaut non. */
    private function accord(string $question): bool
    {
        return (bool) $this->output->askQuestion(new ConfirmationQuestion("{$question} (oui ou non)", false, '/^(o|oui|y|yes)$/i'));
    }
}
