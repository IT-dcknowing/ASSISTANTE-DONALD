<?php

namespace Modules\Core\Services;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Modules\Core\Enums\Role;
use Modules\Core\Models\AuditLog;
use Modules\Core\Models\EtatPoint;
use Modules\Core\Notifications\RappelAutonomeNotification;
use Modules\Core\Support\PointAttention;
use Modules\Core\Support\TempsRestant;
use Modules\Core\Support\Veilles;
use Throwable;

/**
 * Suivi de tout ce qui attend le propriétaire, tous modules confondus : liste
 * unique, alertes immédiates, rappels groupés et exécution de la prochaine
 * étape quand il la demande.
 */
class Suivi
{
    /** Au-delà, un point reste listé mais n'est plus rappelé. */
    public const RAPPELS_MAX = 3;

    /** Au-delà, les alertes d'un même passage sont regroupées en une seule. */
    private const ALERTES_SEPAREES_MAX = 3;

    /** Tranche des points sans échéance proche : à confirmer, valider ou décider. */
    public const A_DECIDER = 'decider';

    public function __construct(private Veilles $veilles) {}

    /**
     * Points ouverts, les plus pressés d'abord. Les points mis de côté sont
     * absents ; ceux reportés à plus tard aussi, sauf demande contraire.
     *
     * @param  bool  $avecEcheances  ajoute ce qui arrive bientôt sans rien réclamer encore
     * @return Collection<int, PointAttention>
     */
    public function points(bool $avecReportes = false, bool $avecEcheances = false): Collection
    {
        return $this->lire()[0]
            ->filter(fn (PointAttention $p): bool => ($avecReportes || $p->reporteAu === null) && ($avecEcheances || ! $p->aVenir))
            ->sortBy(fn (PointAttention $p): int => $p->haute ? 0 : 1)
            ->values();
    }

    /**
     * Tout ce qui compte, classé par temps restant : en retard, aujourd'hui,
     * d'ici cinq puis dix jours, et ce qui attend une décision sans date.
     *
     * @return Collection<string, Collection<int, PointAttention>>
     */
    public function parDelai(): Collection
    {
        return self::classer($this->points(avecEcheances: true));
    }

    /**
     * @param  Collection<int, PointAttention>  $points
     * @return Collection<string, Collection<int, PointAttention>>
     */
    public static function classer(Collection $points): Collection
    {
        $tranche = fn (PointAttention $p): string => match (true) {
            $p->reste() !== null && $p->reste()->tranche() !== TempsRestant::PLUS_TARD => $p->reste()->tranche(),
            // Une urgence sans date passe avec la journée ; une échéance lointaine attend surtout une décision.
            $p->haute && $p->echeance === null => TempsRestant::JOUR,
            default => self::A_DECIDER,
        };
        $groupes = $points->reject->estUneInformation()->groupBy($tranche);

        return collect([TempsRestant::RETARD, TempsRestant::JOUR, TempsRestant::CINQ_JOURS, TempsRestant::DIX_JOURS, self::A_DECIDER])
            ->filter(fn (string $cle): bool => $groupes->has($cle))
            ->mapWithKeys(fn (string $cle): array => [$cle => $groupes[$cle]->sortBy(fn (PointAttention $p): array => [
                $p->echeance?->timestamp ?? 0, $p->haute ? 0 : 1,
            ])->values()]);
    }

    public function trouver(string $cle): ?PointAttention
    {
        return $this->lire()[0]->first(fn (PointAttention $p): bool => $p->cle === $cle);
    }

    /**
     * Exécute la prochaine étape choisie par le propriétaire.
     *
     * @param  string  $action  clé d'une action proposée, ou « regler »
     * @return array{ok: bool, message: string, lien: ?string, resultat: array<string, mixed>}
     */
    public function agir(string $cle, string $action): array
    {
        $refus = fn (string $message, array $resultat = []): array => ['ok' => false, 'message' => $message, 'lien' => null, 'resultat' => $resultat];

        // Un double clic ne crée pas deux fois la même chose.
        $verrou = Cache::lock('point-suivi-'.md5($cle), 30);
        if (! $verrou->get()) {
            return $refus('Cette action est déjà en cours.');
        }

        try {
            $point = $this->trouver($cle);
            if ($point === null) {
                return $refus('Ce point est déjà réglé.');
            }

            $proposee = $point->action($action);
            $executer = $action === 'regler' ? $point->regler : $proposee?->executer;
            if ($executer === null) {
                return $refus('Cette action n’est pas proposée pour ce point.');
            }

            try {
                $resultat = $executer();
            } catch (Throwable $exception) {
                report($exception);

                return $refus('L’action a échoué ; rien n’a été modifié.');
            }

            if (($resultat['ok'] ?? false) !== true) {
                return $refus((string) ($resultat['message'] ?? $resultat['erreur'] ?? 'L’action n’a pas abouti.'), $resultat);
            }

            if ($action === 'regler' || $proposee?->clot) {
                $this->etat($cle)->fill(['clos_le' => now(), 'reporte_au' => null])->save();
            }
            AuditLog::noter('suivi.action', null, ['point' => $cle, 'action' => $action]);

            return ['ok' => true, 'message' => (string) ($resultat['resume'] ?? $resultat['message'] ?? 'C’est fait.'), 'lien' => $resultat['lien'] ?? null, 'resultat' => $resultat];
        } finally {
            $verrou->release();
        }
    }

    public function reporter(string $cle, Carbon $quand): void
    {
        $this->etat($cle)->fill(['reporte_au' => $quand, 'rappels' => 0, 'clos_le' => null])->save();
        AuditLog::noter('suivi.reporte', null, ['point' => $cle, 'rappel' => $quand->toDateTimeString()]);
    }

    /**
     * Met le point de côté sans rien changer dans son module.
     */
    public function ecarter(string $cle): void
    {
        $this->etat($cle)->fill(['clos_le' => now(), 'reporte_au' => null])->save();
        AuditLog::noter('suivi.ecarte', null, ['point' => $cle]);
    }

    /**
     * Fait revenir un point mis de côté ; ses rappels repartent de zéro.
     */
    public function rouvrir(string $cle): void
    {
        EtatPoint::query()->where('cle', $cle)->delete();
    }

    /**
     * Alertes immédiates, une seule fois par point.
     *
     * @param  ?string  $source  ne lire que cette source de points ; toutes par défaut
     * @return int Nombre de points signalés
     */
    public function signaler(?string $source = null): int
    {
        return $this->unSeulALaFois(fn (): int => $this->emettreAlertes($source));
    }

    private function emettreAlertes(?string $source): int
    {
        [$points, $etats] = $this->lire($source);
        $urgents = $points->filter(fn (PointAttention $p): bool => $p->immediat && $p->reporteAu === null && $etats->get($p->cle)?->dernier_rappel_le === null)->values();

        $proprietaire = $this->proprietaire();
        if ($urgents->isEmpty() || $proprietaire === null) {
            return 0;
        }

        $this->noterRappel($urgents);

        if ($urgents->count() > self::ALERTES_SEPAREES_MAX) {
            $this->prevenir($proprietaire, new RappelAutonomeNotification($urgents->count().' alertes', $this->lignes($urgents), 'suivi', route('core.suivi'), alerte: true, discret: $urgents->count().' alertes'));
        } else {
            foreach ($urgents as $point) {
                $this->prevenir($proprietaire, new RappelAutonomeNotification($point->titre, (string) ($point->annonce ?? $point->detail), $point->source, $point->lien, alerte: true, cle: $point->cle, discret: $point->discret));
            }
        }

        return $urgents->count();
    }

    /**
     * Rappel groupé : une seule notification pour tout ce qui traîne.
     *
     * @return int Nombre de points rappelés
     */
    public function rappeler(): int
    {
        return $this->unSeulALaFois(fn (): int => $this->emettreRappel());
    }

    private function emettreRappel(): int
    {
        [$points, $etats] = $this->lire();
        $dus = $points->filter(fn (PointAttention $p): bool => $this->estDu($p, $etats->get($p->cle)))
            ->sortBy(fn (PointAttention $p): int => $p->haute ? 0 : 1)
            ->values();

        $proprietaire = $this->proprietaire();
        if ($dus->isEmpty() || $proprietaire === null) {
            return 0;
        }

        $this->noterRappel($dus);

        $seul = $dus->count() === 1 ? $dus->first() : null;
        $this->prevenir($proprietaire, new RappelAutonomeNotification(
            $seul?->titre ?? $dus->count().' points attendent votre retour',
            $seul !== null ? (string) ($seul->annonce ?? $seul->detail) : $this->lignes($dus),
            $seul?->source ?? 'suivi',
            $seul?->lien ?? route('core.suivi'),
            alerte: $dus->contains(fn (PointAttention $p): bool => $p->haute),
            cle: $seul?->cle,
            discret: $seul !== null ? $seul->discret : $dus->count().' points attendent votre retour',
        ));

        return $dus->count();
    }

    /**
     * La relève des courriels et le planificateur peuvent passer à la même
     * minute : le second attend, puis ne trouve plus rien à redire.
     *
     * @param  Closure(): int  $emettre
     */
    private function unSeulALaFois(Closure $emettre): int
    {
        try {
            return Cache::lock('suivi-emission', 60)->block(20, $emettre);
        } catch (LockTimeoutException) {
            return 0;
        }
    }

    private function estDu(PointAttention $point, ?EtatPoint $etat): bool
    {
        if ($etat?->reporte_au !== null) {
            return $etat->reporte_au->isPast();
        }
        if ($point->rappelDes === null || $point->rappelDes->isFuture()) {
            return false;
        }
        if ($etat?->dernier_rappel_le === null) {
            return true;
        }

        return $etat->rappels < self::RAPPELS_MAX && $etat->dernier_rappel_le->lte(now()->subHours($point->relanceHeures));
    }

    /**
     * Points non clos, avec leur mémoire. Un report échu fait revenir le point.
     *
     * @return array{0: Collection<int, PointAttention>, 1: Collection<string, EtatPoint>}
     */
    private function lire(?string $source = null): array
    {
        $points = collect($this->veilles->points($source));
        $etats = $points->pluck('cle')->chunk(500)
            ->flatMap(fn (Collection $cles) => EtatPoint::query()->whereIn('cle', $cles->all())->get())
            ->keyBy('cle');

        $ouverts = $points->filter(function (PointAttention $point) use ($etats): bool {
            $etat = $etats->get($point->cle);
            $point->reporteAu = $etat?->reporte_au?->isFuture() ? $etat->reporte_au : null;

            return $etat?->clos_le === null;
        })->values();

        return [$ouverts, $etats];
    }

    private function etat(string $cle): EtatPoint
    {
        return EtatPoint::query()->firstOrNew(['cle' => $cle]);
    }

    /**
     * @param  Collection<int, PointAttention>  $points
     */
    private function noterRappel(Collection $points): void
    {
        foreach ($points as $point) {
            $etat = $this->etat($point->cle);
            $etat->fill(['rappels' => $etat->rappels + 1, 'dernier_rappel_le' => now(), 'reporte_au' => null])->save();
        }
    }

    /**
     * Une panne d'envoi ne doit pas interrompre la veille.
     */
    private function prevenir(User $proprietaire, RappelAutonomeNotification $notification): void
    {
        try {
            $proprietaire->notify($notification);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function proprietaire(): ?User
    {
        return User::query()->where('role', Role::Proprietaire)->where('actif', true)->first();
    }

    /**
     * @param  Collection<int, PointAttention>  $points
     */
    private function lignes(Collection $points): string
    {
        $lignes = $points->take(6)->map(fn (PointAttention $p): string => Str::limit($p->ligne(), 200));
        $reste = $points->count() - $lignes->count();

        return $lignes->join("\n").($reste > 0 ? "\nEt {$reste} autre(s)." : '');
    }
}
