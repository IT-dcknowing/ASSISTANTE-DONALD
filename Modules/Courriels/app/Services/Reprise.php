<?php

namespace Modules\Courriels\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Modules\Core\Http\Controllers\ReglagesController;
use Modules\Core\Models\Setting;
use Modules\Courriels\Contracts\BoiteAvecHistorique;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Models\CopieCourriel;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Models\CourrielEnvoye;
use Modules\Courriels\Models\RepriseCourriels;
use Modules\Courriels\Support\MessageMime;
use Throwable;

/**
 * Relit les messages d'avant la première lecture, boîte par boîte et par petits
 * lots, du plus récent au plus ancien. Vaut pour une boîte qu'on vient de relier
 * comme pour une boîte lue depuis longtemps ; un message déjà rangé n'est ni
 * téléchargé ni rangé une seconde fois.
 */
class Reprise
{
    public const MOIS_MAX = 2;

    /** Avant ce jour, le mois commence à peine : le mois précédent est repris aussi. */
    private const JOUR_PIVOT = 15;

    private const ESSAIS_MAX = 3;

    public function __construct(private Releve $releve) {}

    /**
     * Le premier du mois ; dans la première quinzaine, le premier du mois précédent.
     */
    public static function debutParDefaut(): Carbon
    {
        return today()->day < self::JOUR_PIVOT ? today()->startOfMonth()->subMonth() : today()->startOfMonth();
    }

    public static function debutMaximal(): Carbon
    {
        return today()->subMonthsNoOverflow(self::MOIS_MAX);
    }

    /**
     * Anciens messages que Donalde peut encore faire expliquer aujourd'hui.
     */
    public static function resteAExpliquerAujourdhui(): int
    {
        $plafond = (int) Setting::lire('courriels.reprise_par_jour', ReglagesController::definitions()['courriels.reprise_par_jour']['defaut']);

        return max(0, $plafond - Courriel::query()->where('ancien', true)->whereNotNull('resume')->where('analyse_le', '>=', today())->count());
    }

    /**
     * Un pas de plus pour chaque boîte, dans le temps donné.
     *
     * @return int Nombre d'anciens courriels rangés
     */
    public function avancer(int $secondes): int
    {
        $fin = microtime(true) + $secondes;
        $ranges = 0;

        foreach ($this->releve->lecteurs() as [$boite, $config]) {
            // Une boîte que la relève vient de trouver en panne n'est pas dérangée une seconde fois.
            if (! $boite instanceof BoiteAvecHistorique || $config?->fresh()?->erreur !== null) {
                continue;
            }

            $dossier = $config?->dossierCle() ?? $boite->dossier();
            $verrou = Cache::lock('courriels.releve.'.md5($dossier), 600);
            if (! $verrou->get()) {
                continue;
            }

            try {
                // Les messages envoyés d'abord : ils disent à quoi le propriétaire a déjà répondu.
                foreach ([true, false] as $envoyes) {
                    if (($reste = (int) ($fin - microtime(true))) > 5) {
                        $ranges += $this->avancerDossier($boite, $config, $dossier, $envoyes, $reste);
                    }
                }
            } catch (Throwable $exception) {
                report($exception);
            } finally {
                $verrou->release();
            }
        }

        return $ranges;
    }

    private function avancerDossier(BoiteAvecHistorique $boite, ?BoiteMailConfig $config, string $dossier, bool $envoyes, int $secondes): int
    {
        $cle = $envoyes ? Str::limit($dossier, 160, '').RepriseCourriels::ENVOYES : $dossier;
        $reprise = RepriseCourriels::query()->firstOrCreate(['dossier' => $cle], [
            'boite_mail_id' => $config?->id, 'depuis' => self::debutParDefaut(), 'prochain_uid' => $this->depart($cle, $config, $envoyes),
        ]);
        if ($reprise->terminee_le !== null) {
            return 0;
        }

        $aVoir = [];
        $connus = [];
        $choisis = [];
        $limite = (int) config('courriels.reprise.par_passage', 60) * ($envoyes ? 5 : 1);
        $choisir = function (array $uids) use ($reprise, $cle, $envoyes, $limite, &$aVoir, &$connus, &$choisis): array {
            $aVoir = array_reverse(array_values(array_filter($uids, fn (int $uid): bool => $reprise->prochain_uid === null || $uid < $reprise->prochain_uid)));
            $connus = $this->connus($cle, $aVoir, $envoyes);
            $reprise->total = count($uids);

            return $choisis = array_slice(array_values(array_filter($aVoir, fn (int $uid): bool => ! isset($connus[$uid]))), 0, $limite);
        };

        try {
            $messages = $boite->reprendre($reprise->depuis, $choisir, $secondes, $envoyes);
        } catch (Throwable $exception) {
            // Un message que le serveur ne sait pas donner ne doit pas arrêter tout le mois.
            if ($choisis !== []) {
                $saute = $reprise->essais + 1 >= self::ESSAIS_MAX;
                $reprise->fill($saute
                    ? ['essais' => 0, 'sautes' => $reprise->sautes + 1, 'prochain_uid' => $choisis[0]]
                    : ['essais' => $reprise->essais + 1])->save();
            }

            throw $exception;
        }

        if ($messages === null) {
            $reprise->fill(['restants' => 0, 'terminee_le' => now()])->save();

            return 0;
        }

        $ranges = 0;
        $lus = [];
        foreach ($messages as $message) {
            if ($message['brut'] !== null) {
                if ($envoyes) {
                    CourrielEnvoye::query()->firstOrCreate(['dossier' => $cle, 'uid' => $message['uid']], MessageMime::analyserEnvoye($message['brut']));
                } else {
                    $ranges += (int) $this->releve->ranger(['uid' => $message['uid'], 'brut' => $message['brut']], $cle, $config);
                }
            }
            $lus[$message['uid']] = true;
        }

        // On avance jusqu'au premier message ni rangé, ni lu.
        $faits = 0;
        foreach ($aVoir as $uid) {
            if (! isset($connus[$uid]) && ! isset($lus[$uid])) {
                break;
            }
            $reprise->prochain_uid = $uid;
            $faits++;
        }
        $reprise->fill(['essais' => 0, 'restants' => count($aVoir) - $faits, 'terminee_le' => $faits === count($aVoir) ? now() : null])->save();

        return $ranges;
    }

    /**
     * Tout ce que la relève ordinaire n'ira plus chercher : jusqu'au dernier message vu, compris.
     */
    private function depart(string $cle, ?BoiteMailConfig $config, bool $envoyes): ?int
    {
        $dernier = $envoyes
            ? (int) CourrielEnvoye::query()->where('dossier', $cle)->max('uid')
            : max((int) Courriel::query()->where('dossier', $cle)->max('uid'), (int) $config?->dernier_uid);

        return $dernier > 0 ? $dernier + 1 : null;
    }

    /**
     * @param  list<int>  $uids
     * @return array<int, true>
     */
    private function connus(string $cle, array $uids, bool $envoyes): array
    {
        $connus = [];
        foreach (array_chunk($uids, 500) as $lot) {
            $trouves = $envoyes
                ? CourrielEnvoye::query()->where('dossier', $cle)->whereIn('uid', $lot)->pluck('uid')
                : Courriel::query()->where('dossier', $cle)->whereIn('uid', $lot)->pluck('uid')
                    ->merge(CopieCourriel::query()->where('dossier', $cle)->whereIn('uid', $lot)->pluck('uid'));
            $connus += array_fill_keys($trouves->map(fn (mixed $uid): int => (int) $uid)->all(), true);
        }

        return $connus;
    }

    /**
     * Remonte toutes les boîtes jusqu'à cette date, deux mois au plus.
     */
    public function remonterJusqua(Carbon $depuis): Carbon
    {
        $depuis = $depuis->copy()->startOfDay()->max(self::debutMaximal());

        foreach ($this->releve->lecteurs(memeRefusees: true) as [$boite, $config]) {
            $dossier = $config?->dossierCle() ?? $boite->dossier();
            foreach ([$dossier => false, Str::limit($dossier, 160, '').RepriseCourriels::ENVOYES => true] as $cle => $envoyes) {
                $reprise = RepriseCourriels::query()->firstOrNew(['dossier' => $cle], ['boite_mail_id' => $config?->id]);
                if ($reprise->exists && $reprise->depuis->lte($depuis)) {
                    continue;
                }
                $reprise->fill(['depuis' => $depuis, 'prochain_uid' => $this->depart($cle, $config, $envoyes), 'terminee_le' => null, 'essais' => 0])->save();
            }
        }

        return $depuis;
    }

    /**
     * Avancement pour l'écran, le bilan et Donalde.
     *
     * @return array{commencee: bool, terminee: bool, depuis: ?Carbon, total: int, lus: int, a_expliquer: int, sautes: int, boites: Collection<int, array{nom: string, depuis: Carbon, total: int, lus: int, terminee: bool}>}
     */
    public function etat(): array
    {
        $reprises = RepriseCourriels::query()->orderBy('id')->get()->reject->concerneLesEnvoyes();
        $noms = BoiteMailConfig::query()->pluck('identifiant', 'id');
        $terminee = $reprises->isNotEmpty() && $reprises->every(fn (RepriseCourriels $r): bool => $r->terminee_le !== null);

        return [
            'commencee' => $reprises->isNotEmpty(),
            'terminee' => $terminee,
            'depuis' => $reprises->min('depuis'),
            'total' => $reprises->sum('total'),
            'lus' => $reprises->sum(fn (RepriseCourriels $r): int => $r->total - $r->restants),
            'a_expliquer' => self::aExpliquer()->count(),
            'sautes' => $reprises->sum('sautes'),
            'boites' => $reprises->map(fn (RepriseCourriels $r): array => [
                'nom' => (string) ($noms[$r->boite_mail_id] ?? 'Boîte principale'),
                'depuis' => $r->depuis, 'total' => $r->total, 'lus' => $r->total - $r->restants, 'terminee' => $r->terminee_le !== null,
            ])->values(),
        ];
    }

    /**
     * Moment où la dernière boîte a fini d'être relue.
     */
    public static function termineeDepuis(): ?Carbon
    {
        $fin = RepriseCourriels::query()->max('terminee_le');

        return $fin === null ? null : Carbon::parse($fin);
    }

    /**
     * Anciens messages rangés, pas encore lus par Donalde.
     */
    public static function aExpliquer(): Builder
    {
        return Courriel::query()->where('ancien', true)->whereNull('analyse_le')->where('analyse_essais', '<', Tri::ESSAIS_MAX);
    }
}
