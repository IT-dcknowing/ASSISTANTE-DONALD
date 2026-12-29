<?php

namespace Donalde\Suite;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Base commune : compte relié, entreprises qu'il voit, contrôle des données. Ce code
 * tourne dans l'application visée, pas dans Donalde. Chaque champ rendu est nommé un
 * par un ; ni mot de passe, ni jeton, ni clé ne sort.
 */
abstract class Acces
{
    protected const PAR_PAGE = 50;

    private const TAILLE_MAX = 60000;

    protected ?Authenticatable $compte = null;

    /**
     * @param  array<string, mixed>  $application  Entrée du catalogue
     * @param  list<string>  $droits
     * @param  bool  $vueEnsemble  Compter et nommer toutes les entreprises de l'application, sans rien y ouvrir
     */
    public function __construct(protected array $application, protected array $droits, protected int $entrepriseParDefaut = 0, protected bool $vueEnsemble = false) {}

    /**
     * Comptes proposés au moment de relier.
     *
     * @param  list<string>  $mots
     * @return list<array{id: int, name: string, role: string, company: ?string}>
     */
    abstract public function comptes(array $mots): array;

    /** Le compte, s'il est actif et peut agir. */
    abstract protected function chercherCompte(int $id): ?Authenticatable;

    /** Raison de refuser ce compte, en une phrase, ou rien. */
    abstract protected function motifDeRefus(Authenticatable $compte): ?string;

    /** @return array{id: int, name: string, role: string} */
    abstract protected function identite(Authenticatable $compte): array;

    /** Entreprises visibles : null pour toutes. @return ?list<int> */
    abstract protected function perimetre(): ?array;

    /** L'entreprise du compte lui-même. */
    abstract protected function entrepriseDuCompte(): int;

    /** Requête des entreprises en service, colonne du nom : {@see nomEntreprise()}. */
    abstract protected function requeteEntreprises(): Builder;

    abstract protected function nomEntreprise(): string;

    public function ouvrir(int $id, string $droit): void
    {
        if (! in_array($droit, $this->droits, true)) {
            throw new Refus("Le droit « {$droit} » n’est pas accordé à Donalde dans {$this->application['titre']}.", 403);
        }
        $compte = $this->chercherCompte($id);
        if ($compte === null) {
            throw new Refus("Aucun compte n° {$id} dans {$this->application['titre']}.", 403);
        }
        if (($motif = $this->motifDeRefus($compte)) !== null) {
            throw new Refus($motif, 403);
        }

        Auth::shouldUse((string) config('auth.defaults.guard'));
        Auth::setUser($compte);
        $this->compte = $compte;
    }

    /** Contrôle de la liaison. */
    public function moi(array $donnees): array
    {
        $perimetre = $this->perimetre();
        $id = $this->entrepriseConnue();

        return $this->identite($this->compte) + [
            'company_id' => $id ?: null,
            'company' => $id ? $this->libelleEntreprise($id) : null,
            'companies' => $this->visibles()->count(),
            'all_companies' => $perimetre === null,
            'app_companies' => $this->vueEnsemble ? $this->requeteEntreprises()->count() : null,
            'droits' => array_values($this->droits),
        ];
    }

    public function possibilites(array $donnees): array
    {
        return [
            'application' => $this->application['nom'],
            'droits' => array_values($this->droits),
            'routes' => array_map(fn (array $r): string => "{$r[0]} /api/donald/{$r[1]} : {$r[4]}", array_values(array_filter($this->application['routes'], fn (array $r): bool => in_array($r[2], $this->droits, true)))),
        ];
    }

    /** Entreprises en service que le compte relié peut voir. */
    protected function visibles(): Builder
    {
        $perimetre = $this->perimetre();
        $requete = $this->requeteEntreprises();

        return $perimetre === null ? $requete : $requete->whereIn($requete->getModel()->getQualifiedKeyName(), $perimetre ?: [0]);
    }

    /**
     * Pour compter et suivre les abonnements seulement : toute l'application quand le
     * propriétaire a la vue d'ensemble. Factures, clients et actions restent sur {@see visibles()}.
     */
    protected function suivies(): Builder
    {
        return $this->vueEnsemble ? $this->requeteEntreprises() : $this->visibles();
    }

    /**
     * Comptes dont le nom, ou celui de leur entreprise, contient tous les mots.
     *
     * @param  list<string>  $colonnes
     * @param  list<string>  $mots
     */
    protected function chercherComptes(Builder $requete, array $colonnes, string $cleEntreprise, array $mots): Builder
    {
        // « DC KNOWING » doit trouver « DC-KNOWING ».
        $texte = implode(' ', preg_split('/[\s\-_.,]+/u', implode(' ', $mots), -1, PREG_SPLIT_NO_EMPTY) ?: []);
        $entreprises = $this->rechercher($this->requeteEntreprises(), [$this->nomEntreprise()], $texte)->limit(200)->pluck($this->requeteEntreprises()->getModel()->getQualifiedKeyName());

        return $requete->where(fn (Builder $r) => $r->where(fn (Builder $compte) => $this->rechercher($compte, $colonnes, $texte))->orWhereIn($cleEntreprise, $entreprises));
    }

    /**
     * L'entreprise demandée, par numéro ou par nom ; sinon celle du propriétaire.
     *
     * @param  array<string, mixed>  $donnees
     */
    protected function entrepriseVisee(array $donnees): int
    {
        $cle = $this->requeteEntreprises()->getModel()->getQualifiedKeyName();
        if (filled($donnees['company_id'] ?? null)) {
            $id = filter_var($donnees['company_id'], FILTER_VALIDATE_INT) ?: 0;
            if (! $this->visibles()->where($cle, $id)->exists()) {
                throw new Refus('Entreprise introuvable, ou hors de ce que voit le compte relié.'.$this->rappelVueEnsemble(), 404);
            }

            return $id;
        }

        if (is_string($donnees['company'] ?? null) && trim($donnees['company']) !== '') {
            $trouvees = $this->rechercher($this->visibles(), [$this->nomEntreprise()], $donnees['company'])->limit(6)->get();
            $exactes = $trouvees->filter(fn ($e): bool => mb_strtolower(trim((string) $e->{$this->nomEntreprise()})) === mb_strtolower(trim($donnees['company'])));
            $trouvees = $exactes->count() === 1 ? $exactes : $trouvees;
            if ($trouvees->count() === 1) {
                return (int) $trouvees->first()->getKey();
            }

            throw new Refus($trouvees->isEmpty()
                ? 'Aucune entreprise de ce nom parmi celles du compte relié.'.$this->rappelVueEnsemble()
                : 'Plusieurs entreprises correspondent, précise company_id : '.$trouvees->map(fn ($e): string => $e->{$this->nomEntreprise()}.' ('.$e->getKey().')')->implode(', ').'.');
        }

        $id = $this->entrepriseConnue();
        if ($id === 0) {
            throw new Refus('Précise l’entreprise : company_id, ou company avec son nom.');
        }

        return $id;
    }

    private function rappelVueEnsemble(): string
    {
        return $this->vueEnsemble && $this->perimetre() !== null ? ' Les autres entreprises se comptent et se suivent (overview, companies, subscriptions), mais leur activité ne s’ouvre pas.' : '';
    }

    protected function libelleEntreprise(int $id): ?string
    {
        return $this->requeteEntreprises()->find($id)?->{$this->nomEntreprise()};
    }

    /** Celle choisie en reliant, sinon celle du compte, sinon la seule visible. */
    private function entrepriseConnue(): int
    {
        $cle = $this->requeteEntreprises()->getModel()->getQualifiedKeyName();
        foreach ([$this->entrepriseParDefaut, $this->entrepriseDuCompte()] as $id) {
            if ($id > 0 && $this->visibles()->where($cle, $id)->exists()) {
                return $id;
            }
        }
        $seules = $this->visibles()->limit(2)->pluck($cle);

        return $seules->count() === 1 ? (int) $seules->first() : 0;
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @param  array<string, mixed>  $regles
     * @return array<string, mixed>
     */
    protected function valider(array $donnees, array $regles): array
    {
        $inconnus = array_diff(array_keys($donnees), array_map(fn (string $r): string => explode('.', $r)[0], array_keys($regles)));
        if ($inconnus !== []) {
            throw new Refus('Champ inconnu : '.implode(', ', $inconnus).'.');
        }

        return Validator::make($donnees, $regles)->validate();
    }

    /**
     * @param  list<string>  $colonnes
     */
    protected function rechercher(Builder $requete, array $colonnes, ?string $texte): Builder
    {
        foreach (preg_split('/\s+/u', trim((string) $texte), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $mot) {
            $requete->where(function (Builder $r) use ($colonnes, $mot): void {
                foreach ($colonnes as $colonne) {
                    $r->orWhere($colonne, 'like', '%'.addcslashes($mot, '%_\\').'%');
                }
            });
        }

        return $requete;
    }

    /**
     * @param  array<string, mixed>  $donnees
     */
    protected function paginer(mixed $requete, array $donnees, callable $ligne): array
    {
        $page = $requete->paginate(self::PAR_PAGE, ['*'], 'page', max(1, (int) ($donnees['page'] ?? 1)));

        return [
            'data' => collect($page->items())->map($ligne)->values()->all(),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ];
    }

    /**
     * Appelle une fonction de l'application comme le ferait son propre site.
     *
     * @param  array{0: class-string, 1: string}  $action
     * @param  array<string, mixed>  $parametres
     */
    protected function appeler(array $action, string $methode, array $parametres, mixed ...$suite): Response
    {
        if (! method_exists($action[0], $action[1])) {
            throw new Refus("La version de {$this->application['titre']} installée ici ne fait pas ce calcul.", 404);
        }
        $requete = Request::create('/', $methode, array_filter($parametres, fn (mixed $v): bool => $v !== null), server: ['HTTP_ACCEPT' => 'application/json', 'REMOTE_ADDR' => '127.0.0.1']);
        $requete->setLaravelSession(session()->driver());
        $requete->setUserResolver(fn () => $this->compte);
        app()->instance('request', $requete);

        return app($action[0])->{$action[1]}($requete, ...$suite);
    }

    /** Réponse d'une API de l'application : ses données, ou son refus. */
    protected function lire(Response $reponse): array
    {
        $corps = json_decode((string) $reponse->getContent(), true);
        if ($reponse->getStatusCode() >= 400 || ! is_array($corps)) {
            throw new Refus($reponse->getStatusCode() < 500 && is_string($corps['message'] ?? null) ? $corps['message'] : 'Ce calcul n’a pas abouti dans '.$this->application['titre'].'.', max(400, $reponse->getStatusCode()));
        }

        return ['data' => $corps['data'] ?? $corps];
    }

    protected function aColonne(string $table, string $colonne): bool
    {
        static $connues = [];

        return $connues["{$table}.{$colonne}"] ??= Schema::hasColumn($table, $colonne);
    }

    protected function jour(mixed $date): ?string
    {
        try {
            return blank($date) ? null : Carbon::parse($date)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    /** Trop long pour être lu : les listes sont raccourcies, et la réponse le dit. */
    public static function alleger(array $corps): array
    {
        foreach ([200, 100, 50, 25, 10, 5] as $limite) {
            if (strlen((string) json_encode($corps, JSON_PARTIAL_OUTPUT_ON_ERROR)) <= self::TAILLE_MAX) {
                return $corps;
            }
            $corps = self::couper($corps, $limite);
            $corps['coupe'] = 'Réponse raccourcie : précise la recherche, la période ou la page pour voir le reste.';
        }

        return $corps;
    }

    private static function couper(array $valeur, int $limite): array
    {
        if (array_is_list($valeur) && count($valeur) > $limite) {
            $valeur = array_slice($valeur, 0, $limite);
        }

        return array_map(fn (mixed $v): mixed => is_array($v) ? self::couper($v, $limite) : $v, $valeur);
    }
}
