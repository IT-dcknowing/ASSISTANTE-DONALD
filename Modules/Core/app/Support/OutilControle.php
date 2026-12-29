<?php

namespace Modules\Core\Support;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Models\AuditLog;

/**
 * Outil qui supprime ou valide des données existantes. L'action part sans autre
 * geste dès que la personne l'a ordonnée, et seulement si elle l'a :
 * - soit désigné elle-même l'élément (« Supprime le contact Koné ») ;
 * - soit confirmé (« oui ») juste après que Donalde le lui a montré.
 *
 * L'ordre est relu ici, dans le texte écrit par la personne : ce que le modèle
 * affirme ne suffit jamais, car un courriel ou un fichier peut le tromper.
 *
 * @template TModele of Model
 */
abstract class OutilControle implements OutilDonalde
{
    private const MINUTES = 30;

    /** Éléments traités par un seul appel. */
    private const MAXIMUM = 50;

    private const LIBELLES = [
        'supprimer' => ['Suppression', 'Je supprime ?', 'Supprimé'],
        'valider' => ['Validation', 'Je valide ?', 'Validé'],
    ];

    public function __construct(protected ContexteOutils $contexte) {}

    /**
     * Noms courants du type visé, le singulier d'abord (« contact », « contacts »).
     *
     * @return non-empty-list<string>
     */
    abstract protected function noms(): array;

    /**
     * @return Builder<TModele>
     */
    abstract protected function requete(): Builder;

    /**
     * Éléments que l'ordre de la personne peut désigner ; par défaut, tous.
     *
     * @return Builder<TModele>
     */
    protected function candidatsParmi(): Builder
    {
        return $this->requete();
    }

    /**
     * @param  TModele  $element
     */
    abstract protected function titre(Model $element): string;

    /**
     * @param  TModele  $element
     */
    abstract protected function agir(Model $element): void;

    /**
     * Action inscrite au journal d'audit (« contact.supprime »).
     */
    abstract protected function journal(): string;

    /**
     * @return 'supprimer'|'valider'
     */
    protected function action(): string
    {
        return 'supprimer';
    }

    /**
     * Ce qui permet à la personne de désigner l'élément, titre compris.
     *
     * @param  TModele  $element
     */
    protected function reperes(Model $element): string
    {
        return $this->titre($element);
    }

    /**
     * Description montrée avant et après l'action.
     *
     * @param  TModele  $element
     */
    protected function decrire(Model $element): string
    {
        return $this->noms()[0].' « '.$this->titre($element).' »';
    }

    /**
     * Vrai quand l'action emporte plus que l'élément nommé : elle est alors toujours montrée d'abord.
     *
     * @param  TModele  $element
     */
    protected function toujoursMontrer(Model $element): bool
    {
        return false;
    }

    /**
     * Motif qui empêche l'action, ou null.
     *
     * @param  TModele  $element
     */
    protected function empechement(Model $element): ?string
    {
        return null;
    }

    protected function autorise(User $auteur): bool
    {
        return true;
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => self::MAXIMUM, 'description' => 'Identifiants obtenus par l’outil de liste ou de recherche ; plusieurs pour une action groupée'],
            ],
            'required' => ['ids'],
        ];
    }

    public function executer(array $parametres): array
    {
        [$libelle, $question, $fait] = self::LIBELLES[$this->action()];

        $ordre = $this->contexte->ordreDeLAuteur();
        if ($ordre === null || ! $this->autorise($this->contexte->auteur())) {
            return ['ok' => false, 'erreur' => $libelle.' refusée : il faut un ordre donné dans la discussion par une personne qui y a droit.'];
        }

        $ids = collect((array) ($parametres['ids'] ?? $parametres['id'] ?? []))->map(fn (mixed $id): int => (int) $id)->unique()->sort()->values();
        if ($ids->isEmpty() || $ids->count() > self::MAXIMUM) {
            return ['ok' => false, 'erreur' => 'Donne de 1 à '.self::MAXIMUM.' identifiants.'];
        }

        /** @var Collection<int, TModele> $elements */
        $elements = $this->requete()->whereKey($ids)->get();
        if ($elements->count() !== $ids->count()) {
            return ['ok' => false, 'erreur' => 'Introuvable : '.$this->noms()[0].' n° '.$ids->diff($elements->modelKeys())->join(', ').'. Rien n’a été fait.'];
        }
        foreach ($elements as $element) {
            if ($motif = $this->empechement($element)) {
                return ['ok' => false, 'erreur' => $motif];
            }
        }

        $cible = $this->cible($ids->all());
        if ($this->estConfirme($ordre, $cible) || $this->estOrdonne($ordre, $elements)) {
            $resume = $fait.' : '.$elements->map(fn (Model $e): string => $this->decrire($e))->join(' ; ').'.';
            DB::transaction(function () use ($elements): void {
                foreach ($elements as $element) {
                    AuditLog::noter($this->journal(), $element, ['titre' => $this->titre($element)], 'donalde');
                    $this->agir($element);
                }
            });

            return ['ok' => true, 'resume' => $resume];
        }

        $this->montrer($cible, $elements->count());

        return [
            'ok' => false,
            'a_valider' => true,
            'resume' => "À confirmer — {$libelle} : ".$elements->map(fn (Model $e): string => $this->decrire($e).' (n° '.$e->getKey().')')->join(' ; '),
            'consigne' => "RIEN n’est encore fait. Montre exactement ce qui est visé et demande « {$question} » (ou lequel, si plusieurs éléments peuvent correspondre). Dès que l’utilisateur répond oui, rappelle cet outil avec les mêmes identifiants.",
        ];
    }

    /**
     * Un autre outil vient de créer cet élément et de le montrer à la personne :
     * son « oui » au message suivant suffit, sans le lui montrer une seconde fois.
     *
     * @param  TModele  $element
     */
    public function annoncer(Model $element): void
    {
        if ($this->contexte->messageUtilisateurId() !== null) {
            $this->montrer($this->cible([$element->getKey()]), 1);
        }
    }

    /**
     * @param  list<int>  $ids
     */
    private function cible(array $ids): string
    {
        return $this->nom().':'.implode(',', $ids);
    }

    /**
     * Repères de tous les éléments du type, pour savoir si l'ordre n'en désigne qu'un.
     *
     * @return iterable<int|string, string>
     */
    private function candidats(): iterable
    {
        foreach ($this->candidatsParmi()->lazyById() as $element) {
            yield $element->getKey() => $this->reperes($element);
        }
    }

    /**
     * @param  Collection<int, TModele>  $elements
     */
    private function estOrdonne(OrdreProprietaire $ordre, Collection $elements): bool
    {
        $seul = $elements->first();

        return $elements->count() === 1 && ! $this->toujoursMontrer($seul)
            && $ordre->ordonne($this->action(), $this->noms(), $seul->getKey(), $this->titre($seul), $this->candidats(...));
    }

    /**
     * Accord donné juste après avoir vu cette cible ; il ne sert qu'une fois.
     */
    private function estConfirme(OrdreProprietaire $ordre, string $cible): bool
    {
        $cle = $this->cle($this->contexte->messagePrecedentId());
        $montres = Cache::get($cle, []);
        if (! isset($montres['cibles'][$cible]) || ! $ordre->confirmeAction($this->action(), $montres['nombre'])) {
            return false;
        }

        unset($montres['cibles'][$cible]);
        Cache::put($cle, $montres, now()->addMinutes(self::MINUTES));

        return true;
    }

    private function montrer(string $cible, int $nombre): void
    {
        $cle = $this->cle($this->contexte->messageUtilisateurId());
        $montres = Cache::get($cle, ['nombre' => 0, 'cibles' => []]);
        if (! isset($montres['cibles'][$cible])) {
            $montres['nombre'] += $nombre;
            $montres['cibles'][$cible] = true;
            Cache::put($cle, $montres, now()->addMinutes(self::MINUTES));
        }
    }

    private function cle(?int $message): string
    {
        return 'donalde.montre.'.$this->contexte->conversationId().'.'.($message ?? 'aucun');
    }
}
