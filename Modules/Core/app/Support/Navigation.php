<?php

namespace Modules\Core\Support;

use Illuminate\Support\Facades\Gate;
use Modules\Core\Enums\Role;

/**
 * Registre de navigation : chaque module y déclare ses écrans, rangés par groupe
 * dans la barre latérale. Un élément peut exiger une autorisation (Gate).
 *
 * Deux espaces séparés : « application » (la vie de l'administrateur, KEYMAN
 * Constant) et « administration » (la plateforme : clés, configuration,
 * surveillance), réservé au super administrateur. « commun » apparaît partout.
 *
 * @phpstan-type Element array{cle: string, libelle: string, route: string, icone: string, ordre: int, mobile: bool, groupe: string, autorisation: ?string, espace: string}
 */
class Navigation
{
    /**
     * Groupes de la barre latérale, dans l'ordre d'affichage.
     *
     * @var array<string, string>
     */
    public const GROUPES = [
        'organisation' => 'Organisation',
        'pilotage' => 'Pilotage',
        'relations' => 'Relations',
        'finances' => 'Finances',
        'plateforme' => 'Plateforme',
        'surveillance' => 'Surveillance',
        'systeme' => 'Système',
    ];

    public const ESPACE_APPLICATION = 'application';

    public const ESPACE_ADMINISTRATION = 'administration';

    public const ESPACE_COMMUN = 'commun';

    /** @var array<string, Element> */
    private array $elements = [];

    public function ajouter(
        string $cle,
        string $libelle,
        string $route,
        string $icone,
        int $ordre = 50,
        bool $mobile = false,
        string $groupe = 'organisation',
        ?string $autorisation = null,
        string $espace = self::ESPACE_APPLICATION,
    ): void {
        $this->elements[$cle] = compact('cle', 'libelle', 'route', 'icone', 'ordre', 'mobile', 'groupe', 'autorisation', 'espace');
    }

    /**
     * Éléments visibles par l'utilisateur courant, triés.
     *
     * @return list<Element>
     */
    public function elements(): array
    {
        $espaceCourant = self::espaceDe(auth()->user()?->role);
        $elements = array_values(array_filter(
            $this->elements,
            fn (array $e): bool => in_array($e['espace'], [$espaceCourant, self::ESPACE_COMMUN], true)
                && ($e['autorisation'] === null || Gate::allows($e['autorisation'])),
        ));
        usort($elements, fn (array $a, array $b): int => $a['ordre'] <=> $b['ordre']);

        return $elements;
    }

    /**
     * Espace de travail d'un rôle : le super administrateur gère la plateforme,
     * les autres utilisent l'application.
     */
    public static function espaceDe(?Role $role): string
    {
        return $role === Role::SuperAdmin ? self::ESPACE_ADMINISTRATION : self::ESPACE_APPLICATION;
    }

    /**
     * Éléments regroupés pour la barre latérale.
     *
     * @return array<string, array{libelle: string, elements: list<Element>}>
     */
    public function groupes(): array
    {
        $groupes = [];
        foreach ($this->elements() as $element) {
            $groupes[$element['groupe']]['elements'][] = $element;
        }

        $ordonnes = [];
        foreach (array_merge(array_keys(self::GROUPES), array_keys($groupes)) as $cle) {
            if (isset($groupes[$cle]) && ! isset($ordonnes[$cle])) {
                $ordonnes[$cle] = ['libelle' => self::GROUPES[$cle] ?? ucfirst($cle), 'elements' => $groupes[$cle]['elements']];
            }
        }

        return $ordonnes;
    }

    /**
     * @return list<Element>
     */
    public function mobiles(): array
    {
        return array_values(array_filter($this->elements(), fn (array $e): bool => $e['mobile']));
    }
}
