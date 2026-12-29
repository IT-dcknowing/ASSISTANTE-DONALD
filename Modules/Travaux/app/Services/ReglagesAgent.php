<?php

namespace Modules\Travaux\Services;

/**
 * Lecture des réglages de l'agent (fichier de configuration, surchargé par la
 * console d'administration où les valeurs sont saisies en texte : oui / non).
 */
class ReglagesAgent
{
    public function actif(): bool
    {
        return self::booleen(config('travaux.agent.actif'), true);
    }

    public function rechercheWeb(): bool
    {
        return self::booleen(config('travaux.agent.recherche_web'), true);
    }

    public function dureeMaxMinutes(): int
    {
        return max(5, (int) config('travaux.agent.duree_max_minutes', 120));
    }

    /**
     * Plafond de dépense par travail en cents de dollar, ou null sans plafond.
     */
    public function budgetCentimes(): ?int
    {
        $dollars = (float) str_replace(',', '.', (string) config('travaux.agent.budget_usd', 25));

        return $dollars > 0 ? (int) round($dollars * 100) : null;
    }

    /**
     * Nombre d'agents au travail en même temps ; les suivants attendent une place.
     */
    public function simultanes(): int
    {
        return min(20, max(1, (int) config('travaux.agent.simultanes', 5)));
    }

    public function effort(): string
    {
        $effort = strtolower((string) config('travaux.agent.effort', 'high'));

        return in_array($effort, ['low', 'medium', 'high', 'xhigh', 'max'], true) ? $effort : 'high';
    }

    private static function booleen(mixed $valeur, bool $defaut): bool
    {
        if (is_bool($valeur)) {
            return $valeur;
        }

        $texte = strtolower(trim((string) $valeur));

        return match (true) {
            in_array($texte, ['oui', 'o', '1', 'true', 'vrai', 'on', 'actif', 'yes'], true) => true,
            in_array($texte, ['non', 'n', '0', 'false', 'faux', 'off', 'inactif', 'no'], true) => false,
            default => $defaut,
        };
    }
}
