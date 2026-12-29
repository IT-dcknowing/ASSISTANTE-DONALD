<?php

namespace Modules\Travaux\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Assistant\Services\ExecuteurOutils;
use Modules\Core\Models\AuditLog;
use Modules\Core\Models\Mesure;
use Modules\Core\Support\ContexteOutils;
use Modules\Travaux\Contracts\MoteurAgent;
use Modules\Travaux\Enums\StatutTravail;
use Modules\Travaux\Models\FichierTravail;
use Modules\Travaux\Models\Travail;
use Throwable;

/**
 * Conduite d'un travail : ouverture de la session, lecture des événements
 * (reprise à partir du curseur enregistré), réponses aux outils de
 * l'application, puis récupération de la réponse et des fichiers produits.
 */
class ConduiteTravail
{
    /** Libellés des outils du bac à sable affichés dans le journal. */
    private const OUTILS = [
        'bash' => 'Exécute un programme',
        'read' => 'Lit un fichier',
        'write' => 'Écrit un fichier',
        'edit' => 'Modifie un fichier',
        'glob' => 'Parcourt les fichiers',
        'grep' => 'Cherche dans les fichiers',
        'web_search' => 'Recherche sur le web',
        'web_fetch' => 'Consulte une page web',
    ];

    public function __construct(
        private MoteurAgent $moteur,
        private ExecuteurOutils $executeur,
        private ConsignesAgent $consignes,
        private ReglagesAgent $reglages,
        private ContexteOutils $contexte,
        private PlacesAgents $places,
    ) {}

    public function moteurDisponible(): bool
    {
        return $this->moteur->estDisponible();
    }

    /**
     * Dépose les fichiers et ouvre la session (une seule fois).
     */
    public function demarrer(Travail $travail): void
    {
        if ($travail->session_id !== null) {
            return;
        }

        $fichiers = [];
        $noms = [];
        foreach ($travail->entrees()->orderBy('id')->get() as $fichier) {
            if ($fichier->fichier_distant === null) {
                $fichier->update(['fichier_distant' => $this->moteur->deposer(
                    (string) Storage::disk('local')->get($fichier->chemin),
                    $fichier->nom,
                    $fichier->mime ?: 'application/octet-stream',
                )]);
            }

            $nom = self::nomUnique(self::nomSur($fichier->nom), $noms);
            $noms[] = $nom;
            $fichiers[$fichier->fichier_distant] = $nom;
        }

        $rechercheWeb = $this->reglages->rechercheWeb();
        $session = $this->moteur->demarrer(
            $travail->titre,
            $this->consignes->messageDepart($travail->consigne, $travail->format, array_values($fichiers)),
            $fichiers,
            $rechercheWeb,
            $this->reglages->budgetCentimes(),
        );

        $travail->fill([
            'session_id' => $session,
            'statut' => StatutTravail::EnCours,
            'debut_at' => now(),
            'recherche_web' => $rechercheWeb,
            'activite_at' => now(),
        ]);
        $travail->noterEtape('debut', 'Travail confié à Donalde'.($fichiers === [] ? '.' : ' avec '.count($fichiers).' fichier(s).'));
        $travail->save();
    }

    /**
     * Traite les nouveaux événements. Renvoie vrai quand le travail est fini.
     */
    public function suivre(Travail $travail): bool
    {
        $travail->refresh();
        if ($travail->statut->estFini()) {
            return true;
        }

        if ($travail->debut_at !== null && $travail->debut_at->copy()->addMinutes($this->reglages->dureeMaxMinutes())->isPast()) {
            $this->moteur->interrompre((string) $travail->session_id);
            $travail->noterEtape('erreur', 'Durée maximale atteinte : travail interrompu.');
            $this->finir($travail, StatutTravail::Echec, 'Durée maximale atteinte ('.$this->reglages->dureeMaxMinutes().' min). Les fichiers déjà produits sont joints.');

            return true;
        }

        $vus = array_flip($travail->ids_vus ?? []);
        $fin = null;

        foreach ($this->moteur->evenements((string) $travail->session_id, $travail->curseur) as $evenement) {
            if (isset($vus[$evenement['id']])) {
                continue;
            }

            if ($travail->curseur === null || $evenement['date'] > $travail->curseur) {
                $travail->curseur = $evenement['date'];
                $vus = [];
            }
            $vus[$evenement['id']] = true;

            $fin = $this->traiter($travail, $evenement) ?? $fin;
        }

        $travail->ids_vus = array_keys($vus);
        $travail->activite_at = now();
        $travail->incidents = 0;
        $travail->save();

        if ($fin !== null) {
            $this->finir($travail, $fin['statut'], $fin['erreur']);

            return true;
        }

        return false;
    }

    /**
     * @param  array{id: string, type: string, date: string, texte?: string, nom?: string, entree?: array<string, mixed>, arret?: string, permission?: ?string, erreur?: string}  $evenement
     * @return ?array{statut: StatutTravail, erreur: ?string}
     */
    private function traiter(Travail $travail, array $evenement): ?array
    {
        $session = (string) $travail->session_id;

        switch ($evenement['type']) {
            case 'agent.message':
                $texte = trim($evenement['texte'] ?? '');
                if ($texte !== '') {
                    $travail->reponse = $texte;
                    $travail->noterEtape('message', Str::limit($texte, 300));
                }
                break;

            case 'agent.tool_use':
            case 'agent.mcp_tool_use':
                $nom = $evenement['nom'] ?? '';
                $travail->noterEtape('outil', self::libelleOutil($nom, $evenement['entree'] ?? []));
                if (($evenement['permission'] ?? null) === 'ask') {
                    $this->moteur->refuserOutil($session, $evenement['id'], 'Personne ne peut valider cette action pendant le travail : poursuis sans elle ou explique ce qui manque dans ta réponse.');
                    $travail->noterEtape('info', 'Action non validée automatiquement : Donalde poursuit autrement.');
                }
                break;

            case 'agent.custom_tool_use':
                $nom = $evenement['nom'] ?? '';
                if (! ConsignesAgent::estAutorise($nom)) {
                    $this->moteur->repondreOutil($session, $evenement['id'], ['erreur' => "L'outil {$nom} n'est pas disponible dans un travail de fond."], true);
                    break;
                }

                $execution = $this->contexte->horsDiscussion(fn (): array => $this->executeur->executer($nom, $evenement['entree'] ?? []));
                $this->moteur->repondreOutil($session, $evenement['id'], $execution['resultat'], $execution['erreur']);
                $trace = ExecuteurOutils::trace($nom, $execution);
                $travail->noterEtape('application', 'Donalde utilise l’application ('.str_replace('_', ' ', $nom).')'.($trace['resume'] ? ' : '.$trace['resume'] : '.'));
                break;

            case 'agent.thread_context_compacted':
                $travail->noterEtape('info', 'Mémoire de travail condensée pour continuer sur un long travail.');
                break;

            case 'session.error':
                $travail->erreur = Str::limit($evenement['erreur'] ?? 'Erreur', 500);
                $travail->noterEtape('erreur', $travail->erreur);
                break;

            case 'session.status_idle':
                return match ($evenement['arret'] ?? 'end_turn') {
                    'requires_action' => null,
                    'end_turn' => ['statut' => StatutTravail::Termine, 'erreur' => null],
                    'budget_reached' => ['statut' => StatutTravail::Termine, 'erreur' => 'Plafond de dépense atteint : le travail a été arrêté avant la fin. Les fichiers déjà produits sont joints.'],
                    'refusal' => ['statut' => StatutTravail::Echec, 'erreur' => 'Donalde a refusé cette demande.'],
                    default => ['statut' => StatutTravail::Echec, 'erreur' => $travail->erreur ?? 'Le service n’a pas pu terminer le travail.'],
                };

            case 'session.status_terminated':
                return ['statut' => $travail->reponse !== null ? StatutTravail::Termine : StatutTravail::Echec, 'erreur' => $travail->reponse !== null ? null : ($travail->erreur ?? 'Session terminée sans réponse.')];
        }

        return null;
    }

    /**
     * Clôture : fichiers produits, coût, statut et mesure.
     */
    public function finir(Travail $travail, StatutTravail $statut, ?string $erreur): void
    {
        if ($travail->session_id !== null) {
            try {
                $this->recupererFichiers($travail);
            } catch (Throwable $exception) {
                Log::warning('Travaux : fichiers produits non récupérés', ['travail' => $travail->id, 'message' => $exception->getMessage()]);
                $erreur = trim(($erreur ?? '').' Certains fichiers produits n’ont pas pu être récupérés.');
            }

            try {
                $travail->cout_centimes = $this->moteur->cout($travail->session_id);
            } catch (Throwable) {
                // Le coût reste consultable dans la console Anthropic.
            }
        }

        $travail->fill(['statut' => $statut, 'fin_at' => now(), 'erreur' => $erreur]);
        $travail->noterEtape($statut === StatutTravail::Termine ? 'fin' : 'erreur', $statut === StatutTravail::Termine ? 'Travail terminé.' : 'Travail arrêté.');
        $travail->save();

        Mesure::noter('agent', 'Travail #'.$travail->id, (float) ($travail->debut_at ?? $travail->created_at)->getTimestamp(), $statut === StatutTravail::Termine);
        AuditLog::noter('travail.'.$statut->value, $travail, ['cout_centimes' => $travail->cout_centimes], 'donalde');
        $this->places->appelerLesSuivants();
    }

    private function recupererFichiers(Travail $travail): void
    {
        $produits = $this->moteur->fichiersProduits((string) $travail->session_id);
        if ($produits === [] && (int) config('travaux.suivi.intervalle', 5) > 0) {
            // Les fichiers apparaissent quelques secondes après la fin de la session.
            sleep(3);
            $produits = $this->moteur->fichiersProduits((string) $travail->session_id);
        }

        $connus = $travail->sorties()->pluck('fichier_distant')->all();
        foreach ($produits as $produit) {
            if (in_array($produit['id'], $connus, true)) {
                continue;
            }

            $nom = self::nomSur($produit['nom']);
            $chemin = $travail->dossier().'/sorties/'.Str::random(8).'-'.$nom;
            $contenu = $this->moteur->telecharger($produit['id']);
            Storage::disk('local')->put($chemin, $contenu);

            $travail->fichiers()->create([
                'sens' => FichierTravail::SORTIE,
                'nom' => $nom,
                'chemin' => $chemin,
                'mime' => $produit['mime'],
                'taille' => strlen($contenu),
                'fichier_distant' => $produit['id'],
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $entree
     */
    private static function libelleOutil(string $nom, array $entree): string
    {
        $libelle = self::OUTILS[$nom] ?? 'Outil '.$nom;
        $detail = match ($nom) {
            'read', 'write', 'edit' => $entree['file_path'] ?? $entree['path'] ?? null,
            'web_search' => $entree['query'] ?? null,
            'web_fetch' => $entree['url'] ?? null,
            'bash' => $entree['description'] ?? null,
            default => null,
        };

        return $libelle.(is_string($detail) && $detail !== '' ? ' : '.Str::limit($detail, 120) : '');
    }

    public static function nomSur(string $nom): string
    {
        $nom = trim((string) preg_replace('/[^\pL\pN._ -]+/u', '-', basename(str_replace('\\', '/', $nom))), ' .-');

        return $nom === '' ? 'fichier' : Str::limit($nom, 120, '');
    }

    /**
     * @param  list<string>  $pris
     */
    private static function nomUnique(string $nom, array $pris): string
    {
        $candidat = $nom;
        for ($i = 2; in_array($candidat, $pris, true); $i++) {
            $candidat = pathinfo($nom, PATHINFO_FILENAME)."-{$i}".(pathinfo($nom, PATHINFO_EXTENSION) !== '' ? '.'.pathinfo($nom, PATHINFO_EXTENSION) : '');
        }

        return $candidat;
    }
}
