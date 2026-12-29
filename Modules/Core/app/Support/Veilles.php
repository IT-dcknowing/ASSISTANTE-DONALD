<?php

namespace Modules\Core\Support;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Carbon;
use Modules\Core\Contracts\SourceDePoints;
use Modules\Core\Contracts\SourceDeRappels;
use Throwable;

/**
 * Registre des points à suivre : chaque module y déclare sa source, Core les
 * rassemble pour l'écran « À suivre », les rappels, les rituels et Donalde.
 */
class Veilles
{
    /** @var array<string, array{domaine: string, classe: class-string<SourceDePoints>, ordre: int, dansRituels: bool, externe: bool}> */
    private array $sources = [];

    public function __construct(private Container $container) {}

    /**
     * @param  class-string<SourceDePoints>  $classe
     * @param  bool  $dansRituels  le module a déjà sa rubrique dans les briefings : ne pas l'y répéter
     * @param  bool  $externe  les textes viennent de tiers (courriels, WhatsApp, réunions)
     */
    public function ajouter(string $cle, string $domaine, string $classe, int $ordre = 50, bool $dansRituels = false, bool $externe = false): void
    {
        $this->sources[$cle] = compact('domaine', 'classe', 'ordre', 'dansRituels', 'externe');
    }

    /**
     * Une source en panne n'empêche pas de lire les autres.
     *
     * @return list<PointAttention>
     */
    public function points(): array
    {
        uasort($this->sources, fn (array $a, array $b): int => $a['ordre'] <=> $b['ordre']);

        $points = [];
        foreach ($this->sources as $cle => $source) {
            try {
                foreach ($this->container->make($source['classe'])->points() as $point) {
                    $point->source = $cle;
                    $point->domaine = $source['domaine'];
                    $points[] = $point;
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $points;
    }

    /**
     * Rappels à heure fixe d'ici la date donnée, tous modules confondus.
     *
     * @return list<RappelPrevu>
     */
    public function rappels(Carbon $jusqua): array
    {
        $rappels = [];
        foreach ($this->sources as $source) {
            if (! is_subclass_of($source['classe'], SourceDeRappels::class)) {
                continue;
            }
            try {
                foreach ($this->container->make($source['classe'])->rappels($jusqua) as $rappel) {
                    $rappels[] = $rappel;
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }
        usort($rappels, fn (RappelPrevu $a, RappelPrevu $b): int => $a->quand <=> $b->quand);

        return $rappels;
    }

    public function estDansRituels(string $source): bool
    {
        return $this->sources[$source]['dansRituels'] ?? false;
    }
}
