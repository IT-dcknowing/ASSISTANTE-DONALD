<?php

namespace Modules\Courriels\Contracts;

use Closure;
use Illuminate\Support\Carbon;

/**
 * Boîte dont on peut relire les anciens messages par petits lots.
 */
interface BoiteAvecHistorique extends BoiteMail
{
    /**
     * Donne à $choisir les numéros des messages du dossier depuis cette date
     * (du plus ancien au plus récent), puis lit ceux qu'il renvoie, dans son
     * ordre, jusqu'à la limite de temps ou de taille. Pour les messages envoyés,
     * seulement les en-têtes. Un message disparu entre-temps revient sans texte.
     *
     * @param  Closure(list<int>): list<int>  $choisir
     * @return ?list<array{uid: int, brut: ?string}> null si le dossier des messages envoyés est introuvable
     */
    public function reprendre(Carbon $depuis, Closure $choisir, int $secondes, bool $envoyes = false): ?array;
}
