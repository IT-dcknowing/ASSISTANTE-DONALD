<?php

namespace Modules\Travaux\Veille;

use Closure;
use Illuminate\Support\Str;
use Modules\Core\Contracts\SourceDePoints;
use Modules\Core\Support\PointAttention;
use Modules\Travaux\Enums\StatutRecherche;
use Modules\Travaux\Models\Recherche;

/**
 * Nouveautés rapportées par une recherche faite en arrière-plan, tant que la
 * page n'a pas été ouverte. Une recherche sans résultat ne dérange personne.
 */
class RecherchesASuivre implements SourceDePoints
{
    private const JOURS = 14;

    /** Une échéance plus proche que cela passe devant (jours). */
    private const PROCHE = 15;

    public function points(): iterable
    {
        $recherches = Recherche::query()->whereNull('vue_le')->where('fin_at', '>=', now()->subDays(self::JOURS))
            ->whereIn('statut', [StatutRecherche::Terminee->value, StatutRecherche::Echec->value])->latest('id')->limit(20)->get();

        foreach ($recherches as $recherche) {
            $fiches = $recherche->fiches ?? [];
            if ($recherche->statut === StatutRecherche::Terminee && $fiches === []) {
                continue;
            }
            $echec = $recherche->statut === StatutRecherche::Echec;
            $proche = collect($fiches)->contains(fn (array $f): bool => $f['echeance'] !== null && $f['echeance'] >= today()->toDateString() && $f['echeance'] <= today()->addDays(self::PROCHE)->toDateString());

            yield new PointAttention(
                cle: 'recherche-'.$recherche->id,
                titre: $echec
                    ? 'Recherche non aboutie : '.Str::limit($recherche->question, 80)
                    : $recherche->type->libelle().', '.count($fiches).' élément'.(count($fiches) > 1 ? 's' : '').' : '.Str::limit($fiches[0]['titre'], 90),
                lien: route('travaux.recherches.show', $recherche),
                detail: $echec ? $recherche->erreur : ($proche ? 'Une échéance tombe dans moins de '.self::PROCHE.' jours' : Str::limit($recherche->question, 100)),
                haute: $proche,
                immediat: ! $echec,
                regler: $this->marquerVue($recherche),
                discret: $echec ? 'Une recherche n’a pas abouti' : 'Votre veille a trouvé du nouveau',
                bouton: 'Lire',
            );
        }
    }

    private function marquerVue(Recherche $recherche): Closure
    {
        return function () use ($recherche): array {
            $recherche->update(['vue_le' => now()]);

            return ['ok' => true, 'message' => 'C’est noté.'];
        };
    }
}
