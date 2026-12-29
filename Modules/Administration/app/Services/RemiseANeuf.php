<?php

namespace Modules\Administration\Services;

use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Administration\Models\DriveGoogle;
use Modules\Agenda\Services\LectureGoogle;
use Modules\Agenda\Services\PlacesAgenda;
use Modules\Core\Http\Controllers\ReglagesController;
use Modules\Core\Models\AuditLog;
use Modules\Core\Models\Setting;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Services\EffacerCompte;
use Modules\Courriels\Support\Fournisseur;
use Modules\Finances\Database\Seeders\FinancesDatabaseSeeder;
use Modules\Travaux\Contracts\MoteurAgent;
use Modules\Travaux\Models\Travail;
use RuntimeException;
use Throwable;

/**
 * Remet Donalde à neuf après des essais : tout ce qui a été dit, reçu, créé ou
 * appris part ; les comptes utilisateurs, les réglages, les clés et les adresses
 * du propriétaire restent, et la mémoire de base est rechargée.
 *
 * Chaque table est rangée ici, dans ce qui part ou dans ce qui reste : un test
 * refuse une table oubliée, et une table inconnue n'est jamais vidée.
 */
class RemiseANeuf
{
    public const MOT_DE_CONFIRMATION = 'VIDER';

    public const EFFACEES = [
        'Discussions, réflexions et groupes' => ['conversations', 'messages_donalde', 'groupes_discussions'],
        'Tâches et rendez-vous' => ['taches_taskflow', 'taches', 'evenements'],
        'Courriels lus, résumés et propositions' => ['courriels', 'courriels_copies', 'courriel_propositions', 'courriels_envoyes', 'reprises_courriels', 'regles_courriels', 'resumes_anciens_courriels'],
        'Rangement des documents' => ['documents', 'dossiers_documents'],
        'Messages préparés ou envoyés' => ['envois', 'messages_whatsapp'],
        'Contacts, clients et missions' => ['contacts', 'tiers', 'tiers_interactions', 'missions'],
        'Plan de match et routines' => ['objectifs', 'projets', 'routines', 'routine_pointages', 'historique_changements'],
        'Finances (les quatre trésoreries repartent à zéro)' => ['comptes', 'mouvements', 'paiements_recurrents', 'lignes_budget'],
        'Réunions' => ['reunions', 'segments_reunion'],
        'Travaux des agents' => ['travaux', 'fichiers_travail'],
        'Recherches sur internet, programmées comprises' => ['recherches_web', 'recherches_regulieres'],
        'Fichiers remplis sur ordre' => ['remplissages'],
        'Rapports du matin, du soir et de l’équipe' => ['rapports', 'rapports_equipe', 'bilans'],
        'Notifications et rappels' => ['notifications', 'points_suivis'],
        'Téléphones et navigateurs reliés (à reconnecter)' => ['jetons_mobiles', 'appareils_alertes'],
        'Mémoire (la mémoire de base revient à la fin)' => self::MEMOIRE,
        'Caches, files d’attente, mesures et sessions' => ['cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'mesures', 'sessions', 'password_reset_tokens'],
    ];

    /** Tables gardées, avec leur nom à l'écran. */
    public const GARDEES = [
        'users' => 'Comptes utilisateurs',
        'reglages' => 'Réglages',
        'parametres_connexion' => 'Clés et connexions',
        'coffre_cles' => 'Coffre de clés',
        'boites_mail' => 'Adresses mail (sauf les comptes d’essai)',
        'drives_google' => 'Google Drive reliés (sauf les comptes d’essai)',
        'versions_application' => 'Versions de l’application Android',
        'journal_audit' => 'Journal d’audit',
        'migrations' => 'Suivi des mises à jour',
    ];

    /** Dossiers du disque privé qui partent. Le reste (application Android) n'est pas touché. */
    public const DOSSIERS = [
        'pieces-jointes' => 'Fichiers des discussions',
        'courriels-pieces' => 'Documents joints aux courriels',
        'reunions' => 'Enregistrements des réunions',
        'travaux' => 'Fichiers des agents',
        'remplissages' => 'Originaux des fichiers remplis',
        'whatsapp' => 'Vocaux WhatsApp',
        'voix-cache' => 'Phrases déjà lues à voix haute',
        'documents' => 'Documents gardés d’une discussion supprimée',
        'drive-lecture' => 'Documents Google Drive ouverts récemment',
        'memoire' => 'Fichiers texte de la mémoire',
    ];

    private const MEMOIRE = ['memoire_entrees', 'memoire_categories'];

    /** Réglages gardés en plus de ceux de la page Réglages : profil de Donalde, alertes, agents, agendas encore reliés. */
    private const REGLAGES_GARDES = ['donald.', 'alertes.', 'travaux.', 'agenda.google.', 'bilan.'];

    /** Au-delà, un fichier gardé n'est cherché que par son nom (octets). */
    private const LECTURE_MAX = 2_000_000;

    public function __construct(
        private EffacerCompte $comptes,
        private PlacesAgenda $places,
        private MemoireDeBase $base,
        private MoteurAgent $agents,
    ) {}

    /**
     * Adresses reliées ou préparées, pour choisir celles qui ont servi aux essais.
     *
     * @return Collection<int, string>
     */
    public function adresses(): Collection
    {
        return BoiteMailConfig::query()->pluck('identifiant')
            ->merge(DriveGoogle::query()->whereNotNull('email')->pluck('email'))
            ->merge(array_column($this->places->etat(), 'adresse'))
            ->push((string) config('courriels.imap.identifiant'))
            ->filter()->map(fn (string $a): string => mb_strtolower(trim($a)))
            ->unique(Fournisseur::normaliser(...))->sort()->values();
    }

    /**
     * Ce qui partirait, sans rien toucher.
     *
     * @return array{lignes: array<string, int>, fichiers: array<string, int>, journaux: int, inconnues: list<string>, avertissements: list<string>}
     */
    public function apercu(bool $garderMemoire = false): array
    {
        $lignes = [];
        foreach ($this->groupes($garderMemoire) as $libelle => $tables) {
            $lignes[$libelle] = array_sum(array_map(fn (string $t): int => DB::table($t)->count(), $tables));
        }

        $fichiers = [];
        foreach ($this->dossiers($garderMemoire) as $dossier) {
            $fichiers[self::DOSSIERS[$dossier]] = count($this->disque()->allFiles($dossier));
        }

        $avertissements = [];
        foreach ($this->places->etat() as $place => $etat) {
            if ($etat['occupee'] && $etat['adresse'] === null) {
                $avertissements[] = "Agenda, place {$place} : je ne sais pas à quel compte il appartient. S’il a servi aux essais, déliez-le d’abord depuis la page Connexions.";
            }
        }
        foreach (DriveGoogle::query()->whereNull('email')->pluck('libelle') as $libelle) {
            $avertissements[] = "Drive « {$libelle} » : je ne sais pas à quel compte il appartient. S’il a servi aux essais, déliez-le d’abord.";
        }

        $principale = (string) config('courriels.imap.identifiant');
        if ($principale !== '' && filled(config('courriels.imap.mot_de_passe')) && ! BoiteMailConfig::query()->get()->contains(fn (BoiteMailConfig $b): bool => Fournisseur::memeAdresse($b->identifiant, $principale))) {
            $avertissements[] = "La boîte principale ({$principale}) relira ses derniers jours si elle est gardée. Retirez-la si elle a servi aux essais.";
        }

        return [
            'lignes' => $lignes,
            'fichiers' => $fichiers,
            'journaux' => count($this->journaux()),
            'inconnues' => $this->tables()->diff([...array_merge(...array_values(self::EFFACEES)), ...array_keys(self::GARDEES)])->values()->all(),
            'avertissements' => $avertissements,
        ];
    }

    /**
     * Efface pour de bon. Les boîtes gardées reprennent après leur dernier message lu. Rien n'est supprimé chez Google, Microsoft ou dans les applications Flow.
     *
     * @param  list<string>  $essais  adresses des comptes d'essai, retirées avec leur agenda et leur Drive
     * @param  ?string  $session  session à garder : celle de la personne qui lance l'effacement à l'écran
     * @return array{supprimees: int, restes: list<string>, memoire: array<string, mixed>}
     *
     * @throws RuntimeException message à montrer tel quel : rien n'a été fait, ou l'opération est à relancer
     */
    public function executer(array $essais = [], bool $garderMemoire = false, ?int $auteur = null, ?string $session = null): array
    {
        // Avant d'effacer : sans son document, la mémoire de base ne pourrait pas revenir.
        $this->base->passages();

        try {
            return $this->effacer($essais, $garderMemoire, $auteur, $session);
        } catch (Throwable $exception) {
            report($exception);

            throw new RuntimeException('L’effacement a commencé mais ne s’est pas terminé. Relancez la même opération : elle reprend là où elle s’est arrêtée, sans risque. Le détail est dans le journal technique.', previous: $exception);
        }
    }

    /**
     * @param  list<string>  $essais
     * @return array{supprimees: int, restes: list<string>, memoire: array<string, mixed>}
     */
    private function effacer(array $essais, bool $garderMemoire, ?int $auteur, ?string $session): array
    {
        // Fermée le temps d'effacer, pour qu'aucune relève n'écrive au milieu. Pas depuis
        // l'écran : une page coupée par l'hébergeur laisserait l'application fermée.
        $aFermer = app()->runningInConsole() && ! app()->isDownForMaintenance();
        if ($aFermer) {
            Artisan::call('down', ['--retry' => 60]);
        }

        try {
            $restes = $this->oublierAgents();
            foreach ($essais as $adresse) {
                // Sans les suites : toutes les tâches et tous les rendez-vous partent plus bas, sans rien supprimer chez Google.
                array_push($restes, ...$this->comptes->effacer($adresse, auteur: $auteur));
            }

            $supprimees = $this->viderTables($garderMemoire, $session, count($essais));
            array_push($restes, ...$this->effacerFichiers($garderMemoire));
            if (in_array(config('cache.stores.'.config('cache.default').'.driver'), ['database', 'file', 'array'], true)) {
                Cache::flush();
            } else {
                $restes[] = 'Le cache est sur un serveur partagé : je ne l’ai pas vidé, il s’efface de lui-même. Pour le vider tout de suite : php artisan cache:clear.';
            }
            Setting::oublierCache();
            Artisan::call('queue:restart');

            app(FinancesDatabaseSeeder::class)->run();
            $memoire = $this->base->charger();
        } finally {
            if ($aFermer) {
                Artisan::call('up');
            }
        }

        return ['supprimees' => $supprimees, 'restes' => $restes, 'memoire' => $memoire];
    }

    /**
     * Où ces mots se trouvent encore, valeurs chiffrées comprises.
     *
     * @param  list<string>  $mots
     * @return array<string, int> nombre de lignes ou de fichiers par endroit
     */
    public function chercher(array $mots): array
    {
        $mots = array_values(array_unique(array_filter(array_map(self::simplifier(...), $mots), fn (string $m): bool => mb_strlen($m) > 2)));
        if ($mots === []) {
            return [];
        }

        $trouves = [];
        // La session de la personne qui regarde est chiffrée et n'est pas une donnée de Donalde.
        foreach ($this->tables()->reject(fn (string $t): bool => $t === 'sessions') as $table) {
            $nombre = 0;
            foreach (DB::table($table)->cursor() as $ligne) {
                $nombre += $this->cite(implode("\n", array_map(self::enClair(...), array_filter((array) $ligne, is_string(...)))), $mots) ? 1 : 0;
            }
            if ($nombre > 0) {
                $trouves[$this->libelle($table)] = ($trouves[$this->libelle($table)] ?? 0) + $nombre;
            }
        }

        foreach (['local', 'public'] as $nom) {
            $disque = Storage::disk($nom);
            foreach ($disque->allFiles() as $fichier) {
                // L'application Android publiée ne vient pas des essais, et sa taille épuiserait la mémoire.
                if (str_starts_with($fichier, (string) config('mobile.apk.dossier').'/')) {
                    continue;
                }
                if ($this->cite($fichier, $mots) || ($disque->size($fichier) <= self::LECTURE_MAX && $this->cite((string) $disque->get($fichier), $mots))) {
                    $trouves['Fichiers'] = ($trouves['Fichiers'] ?? 0) + 1;
                }
            }
        }
        foreach ($this->journaux() as $journal) {
            if (filesize($journal) <= self::LECTURE_MAX && $this->cite((string) file_get_contents($journal), $mots)) {
                $trouves['Journal technique'] = ($trouves['Journal technique'] ?? 0) + 1;
            }
        }

        return $trouves;
    }

    private function viderTables(bool $garderMemoire, ?string $session, int $essais): int
    {
        Schema::disableForeignKeyConstraints();

        try {
            return DB::transaction(function () use ($garderMemoire, $session, $essais): int {
                $supprimees = 0;
                foreach (array_merge(...array_values($this->groupes($garderMemoire))) as $table) {
                    $supprimees += DB::table($table)
                        ->when($table === 'sessions' && $session !== null, fn ($q) => $q->where('id', '!=', $session))
                        ->delete();
                }

                $supprimees += Setting::query()->get()->reject(fn (Setting $r): bool => $this->reglageGarde($r->cle, $garderMemoire))
                    ->each(fn (Setting $r) => $r->delete())->count();

                // Dans la même transaction : dès que les données partent, Donalde ne lit plus rien d'avant.
                Setting::ecrire(LectureGoogle::NEUVE_DEPUIS, now()->timestamp);
                AuditLog::noter(AuditLog::REMISE_A_NEUF, details: ['lignes_supprimees' => $supprimees, 'comptes_essai' => $essais, 'memoire_conservee' => $garderMemoire]);

                return $supprimees;
            }, 3);
        } finally {
            Schema::enableForeignKeyConstraints();
        }
    }

    private function reglageGarde(string $cle, bool $garderMemoire): bool
    {
        return isset(ReglagesController::definitions()[$cle])
            || Str::startsWith($cle, self::REGLAGES_GARDES)
            || ($garderMemoire && Str::startsWith($cle, 'memoire.'));
    }

    /**
     * Sessions et fichiers des agents chez Anthropic : après l'effacement, plus rien ici ne permettrait de les retrouver.
     *
     * @return list<string>
     */
    private function oublierAgents(): array
    {
        $rates = 0;
        foreach (Travail::query()->with('fichiers')->whereNotNull('session_id')->get() as $travail) {
            try {
                // Trois échecs : la clé ou le réseau est en cause, inutile d'attendre pour chacun.
                $rates < 3 ? $this->agents->oublier($travail->session_id, $travail->fichiers->pluck('fichier_distant')->filter()->values()->all()) : $rates++;
            } catch (Throwable $exception) {
                report($exception);
                $rates++;
            }
        }

        return $rates === 0 ? [] : ["{$rates} travail ou travaux d’agents n’ont pas pu être supprimés chez Anthropic. Donalde ne les voit plus, mais une copie y reste ; elle se supprime depuis la console Anthropic."];
    }

    /**
     * @return list<string> dossiers que le serveur a refusé d'effacer
     */
    private function effacerFichiers(bool $garderMemoire): array
    {
        $restes = [];
        foreach ($this->dossiers($garderMemoire) as $dossier) {
            $this->disque()->deleteDirectory($dossier);
            $nombre = count($this->disque()->allFiles($dossier));
            if ($nombre > 0) {
                $restes[] = self::DOSSIERS[$dossier]." : {$nombre} fichier(s) que le serveur refuse d’effacer. Supprimez le dossier storage/app/private/{$dossier} depuis cPanel.";
            }
        }
        foreach (glob(storage_path('app/reunion-*-audio.zip')) ?: [] as $archive) {
            @unlink($archive);
        }
        foreach ($this->journaux() as $journal) {
            @file_put_contents($journal, '');
        }
        clearstatcache();
        if ($this->journaux() !== []) {
            $restes[] = 'Le journal technique n’a pas pu être vidé. Supprimez les fichiers de storage/logs depuis cPanel.';
        }

        return $restes;
    }

    /**
     * @return array<string, list<string>>
     */
    private function groupes(bool $garderMemoire): array
    {
        $presentes = $this->tables();

        return collect(self::EFFACEES)
            ->reject(fn (array $tables): bool => $garderMemoire && $tables === self::MEMOIRE)
            ->map(fn (array $tables): array => array_values(array_intersect($tables, $presentes->all())))
            ->filter()->all();
    }

    /**
     * @return list<string>
     */
    private function dossiers(bool $garderMemoire): array
    {
        return array_values(array_diff(array_keys(self::DOSSIERS), $garderMemoire ? ['memoire'] : []));
    }

    /**
     * Tables de la base de Donalde seulement : le serveur MySQL en porte d'autres.
     *
     * @return Collection<int, string>
     */
    private function tables(): Collection
    {
        $base = DB::getDatabaseName();
        $sqlite = DB::getDriverName() === 'sqlite';

        return collect(Schema::getTables())
            ->filter(fn (array $t): bool => $sqlite || in_array($t['schema'] ?? null, [null, '', $base], true))
            ->pluck('name')->reject(fn (string $t): bool => str_starts_with($t, 'sqlite_'))->sort()->values();
    }

    /**
     * @return list<string>
     */
    private function journaux(): array
    {
        return array_values(array_filter(glob(storage_path('logs').'/*.log') ?: [], fn (string $f): bool => (int) filesize($f) > 0));
    }

    private function disque(): FilesystemAdapter
    {
        return Storage::disk('local');
    }

    private function libelle(string $table): string
    {
        foreach (self::EFFACEES as $libelle => $tables) {
            if (in_array($table, $tables, true)) {
                return $libelle;
            }
        }

        return self::GARDEES[$table] ?? $table;
    }

    /**
     * @param  list<string>  $mots
     */
    private function cite(string $texte, array $mots): bool
    {
        return Str::contains(self::simplifier($texte), $mots);
    }

    private static function simplifier(string $texte): string
    {
        return mb_strtolower(Str::ascii(trim(mb_scrub($texte))));
    }

    /**
     * Texte lisible d'une colonne : déchiffré s'il l'est, accents JSON rétablis.
     */
    private static function enClair(string $valeur): string
    {
        if (str_starts_with($valeur, 'eyJpdiI6')) {
            $valeur = rescue(fn (): string => (string) decrypt($valeur, false), $valeur, report: false);
        }

        $donnees = str_contains($valeur, '\u') ? json_decode($valeur, true) : null;

        return $donnees === null ? $valeur : (string) json_encode($donnees, JSON_UNESCAPED_UNICODE);
    }
}
