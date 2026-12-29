<?php

namespace Modules\Courriels\Veille;

use Modules\Core\Contracts\SourceDePoints;
use Modules\Core\Support\PointAttention;
use Modules\Courriels\Enums\CategorieCourriel;
use Modules\Courriels\Enums\SuiviCourriel;
use Modules\Courriels\Models\Courriel;

/**
 * Courriels du jour qui n'attendent rien du propriétaire : annoncés une fois,
 * expliqués, puis oubliés. Infolettres et messages automatiques ne le sont pas.
 */
class CourrielsRecus implements SourceDePoints
{
    public function points(): iterable
    {
        $courriels = Courriel::query()
            ->whereNotNull('analyse_le')
            ->where('suivi', SuiviCourriel::Aucun->value)
            ->whereNotIn('categorie', CategorieCourriel::secondaires())
            ->where('recu_le', '>=', now()->subDay())
            ->whereDoesntHave('propositions')
            ->oldest('recu_le')->limit(40)->get();

        foreach ($courriels as $courriel) {
            yield new PointAttention(
                cle: $courriel->clePoint(),
                titre: "Mail de {$courriel->expediteur()} · ".($courriel->sujet ?: 'sans objet'),
                lien: route('courriels.show', $courriel),
                detail: "Reçu le {$courriel->recuEnClair()}. ".$courriel->apercu(),
                immediat: self::heureDesAnnonces(),
                annonce: ($courriel->suspect ? CourrielsASuivre::ALERTE_SUSPECT."\n" : '').$courriel->expliquer(),
            );
        }
    }

    public static function heureDesAnnonces(): bool
    {
        return now()->hour >= (int) config('courriels.annonces.de', 7) && now()->hour < (int) config('courriels.annonces.a', 21);
    }
}
