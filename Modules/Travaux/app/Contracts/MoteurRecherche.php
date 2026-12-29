<?php

namespace Modules\Travaux\Contracts;

use Illuminate\Support\Carbon;
use Modules\Travaux\Enums\TypeRecherche;
use Modules\Travaux\Support\TrouvaillesWeb;

/**
 * Cherche sur internet et rend des éléments séparés, avec le texte des pages
 * réellement lues pour que l'application puisse tout recontrôler.
 */
interface MoteurRecherche
{
    public function estDisponible(): bool;

    /**
     * Ne lève pas d'exception : une panne est dite dans le résultat, avec ce qui a déjà été dépensé.
     *
     * @param  list<string>  $connus  Titres et adresses déjà rapportés, à ne pas redonner
     * @param  int  $plafondCentimes  Dépense au-delà de laquelle elle conclut avec ce qu'elle a
     */
    public function chercher(string $question, TypeRecherche $type, ?Carbon $depuis, array $connus, int $plafondCentimes): TrouvaillesWeb;
}
