<?php

namespace Modules\Core\Support;

use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;
use Modules\Core\Contracts\OutilDonalde;

/**
 * Registre des outils de Donalde, alimenté par les modules.
 */
class Outils
{
    /** @var array<string, class-string<OutilDonalde>> */
    private array $classes = [];

    public function __construct(private Container $container) {}

    /**
     * @param  class-string<OutilDonalde>  ...$classes
     */
    public function enregistrer(string ...$classes): void
    {
        foreach ($classes as $classe) {
            $outil = $this->container->make($classe);
            $this->classes[$outil->nom()] = $classe;
        }
    }

    /**
     * @return list<OutilDonalde>
     */
    public function tous(): array
    {
        return array_values(array_map(fn (string $classe): OutilDonalde => $this->container->make($classe), $this->classes));
    }

    public function existe(string $nom): bool
    {
        return isset($this->classes[$nom]);
    }

    public function get(string $nom): OutilDonalde
    {
        if (! $this->existe($nom)) {
            throw new InvalidArgumentException("Outil inconnu : {$nom}");
        }

        return $this->container->make($this->classes[$nom]);
    }
}
