<?php

namespace Modules\Core\Services;

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Http\Controllers\ReglagesController;
use Modules\Core\Models\AppareilAlerte;
use Modules\Core\Models\Setting;
use Modules\Core\Support\RappelPrevu;
use Modules\Core\Support\Veilles;
use Throwable;

/**
 * Alertes sur le téléphone et l'ordinateur, application fermée. La cloche reste
 * la seule source : ce qui y entre est poussé aux navigateurs abonnés et relevé
 * par l'application Android.
 */
class Alertes
{
    private const PASSAGE = 'donald.veille.dernier_passage';

    /** Rappels à heure fixe confiés d'avance au téléphone. */
    private const HEURES_D_AVANCE = 72;

    /** Ce qui sonne même pendant les heures de silence. */
    private const TOUJOURS_SONORES = ['agenda', 'essai'];

    public function __construct(private PousseeWeb $poussee, private Veilles $veilles) {}

    /**
     * Pousse une notification de la cloche aux navigateurs abonnés. Une panne
     * ici ne doit jamais empêcher la suite de la veille.
     */
    public function diffuser(User $utilisateur, DatabaseNotification $notification): void
    {
        try {
            $appareils = AppareilAlerte::query()->where('user_id', $utilisateur->id)->where('type', AppareilAlerte::NAVIGATEUR)->get();
            if ($appareils->isEmpty() || ! $utilisateur->actif) {
                return;
            }

            $alerte = $this->mettreEnForme($notification);
            // Un navigateur ne sait pas masquer le détail sur l'écran verrouillé : il ne le reçoit que sur demande.
            $contenu = $this->detailVisible()
                ? array_diff_key($alerte, ['discret' => true])
                : ['titre' => $alerte['discret'], 'texte' => 'Touchez pour ouvrir Donalde.'] + array_diff_key($alerte, ['discret' => true]);
            $duree = $alerte['categorie'] === 'agenda' ? 1800 : 86400;

            foreach ($appareils as $appareil) {
                $this->pousser($appareil, $contenu, $duree, $alerte['alerte']);
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Alertes non lues que l'application Android n'a pas encore relevées.
     *
     * @return list<array<string, mixed>>
     */
    public function aRelever(User $utilisateur, Carbon $depuis): array
    {
        return $utilisateur->unreadNotifications()->reorder('created_at')
            ->where('created_at', '>=', $depuis->max(now()->subDay()))
            ->limit(20)->get()
            ->map(fn (DatabaseNotification $n): array => $this->mettreEnForme($n))
            ->all();
    }

    /**
     * Rappels que le téléphone programme lui-même : ils sonnent à l'heure, même sans réseau.
     *
     * @return list<array{cle: string, quand: string, titre: string, texte: string, discret: string, lien: string, silencieux: bool}>
     */
    public function aProgrammer(): array
    {
        return array_map(fn (RappelPrevu $r): array => [
            'cle' => $r->cle,
            'quand' => $r->quand->toIso8601String(),
            'titre' => $r->titre,
            'texte' => $r->detail,
            'discret' => $r->discret,
            'lien' => self::chemin($r->lien),
            // Comme pour les autres alertes : la nuit, seuls les rendez-vous sonnent et prennent tout l'écran.
            'silencieux' => ! str_starts_with($r->cle, 'evenement:') && $this->heureDeSilence($r->quand),
        ], array_slice($this->veilles->rappels(now()->addHours(self::HEURES_D_AVANCE)), 0, 50));
    }

    public function detailVisible(): bool
    {
        return (bool) Setting::lire('alertes.detail', false);
    }

    public function noterPassage(): void
    {
        Cache::forever(self::PASSAGE, now()->timestamp);
    }

    /**
     * Le serveur travaille-t-il seul ? Dernier passage de la veille, et envois
     * bloqués faute de service de file d'attente.
     *
     * @return array{dernier_passage: ?Carbon, veille_active: bool, file_bloquee: bool}
     */
    public function etat(): array
    {
        $passage = Cache::get(self::PASSAGE);
        $dernier = $passage ? Carbon::createFromTimestamp((int) $passage, config('app.timezone')) : null;

        return [
            'dernier_passage' => $dernier,
            'veille_active' => $dernier !== null && $dernier->gt(now()->subMinutes(20)),
            'file_bloquee' => config('queue.default') === 'database'
                && DB::table((string) config('queue.connections.database.table', 'jobs'))->whereNull('reserved_at')->where('available_at', '<', now()->subMinutes(15)->timestamp)->exists(),
        ];
    }

    /**
     * @param  array<string, mixed>  $contenu
     */
    private function pousser(AppareilAlerte $appareil, array $contenu, int $duree, bool $urgent): void
    {
        try {
            $issue = $this->poussee->envoyer($appareil, $contenu, $duree, $urgent, $contenu['cle']);
        } catch (Throwable $exception) {
            report($exception);

            return;
        }

        match ($issue) {
            PousseeWeb::ENVOYE => $appareil->update(['actif_le' => now()]),
            PousseeWeb::EXPIRE => $appareil->delete(),
            default => null,
        };
    }

    /**
     * @return array{id: string, cle: string, titre: string, texte: string, discret: string, lien: string, categorie: string, alerte: bool, silencieux: bool, date: string}
     */
    private function mettreEnForme(DatabaseNotification $notification): array
    {
        $donnees = $notification->data;
        $categorie = (string) ($donnees['categorie'] ?? 'rappel');
        $titre = (string) ($donnees['titre'] ?? 'Donalde');

        return [
            'id' => (string) $notification->id,
            'cle' => (string) ($donnees['cle'] ?? $notification->id),
            'titre' => Str::limit($titre, 120),
            'texte' => Str::limit((string) ($donnees['resume'] ?? $donnees['message'] ?? ''), 1000),
            'discret' => Str::limit((string) ($donnees['discret'] ?? 'Donalde a une information pour vous'), 120),
            'lien' => self::chemin((string) ($donnees['lien'] ?? '')),
            'categorie' => $categorie,
            'alerte' => (bool) ($donnees['alerte'] ?? false),
            'silencieux' => ! in_array($categorie, self::TOUJOURS_SONORES, true) && $this->heureDeSilence($notification->created_at ?? now()),
            'date' => ($notification->created_at ?? now())->toIso8601String(),
        ];
    }

    private function heureDeSilence(Carbon $moment): bool
    {
        $lire = fn (string $cle): string => (string) Setting::lire($cle, ReglagesController::definitions()[$cle]['defaut']);
        $debut = $lire('alertes.silence_debut');
        $fin = $lire('alertes.silence_fin');
        $heure = $moment->copy()->timezone(config('app.timezone'))->format('H:i');

        return $debut <= $fin ? $heure >= $debut && $heure < $fin : $heure >= $debut || $heure < $fin;
    }

    /**
     * L'appareil n'ouvre que des pages de Donalde : il reçoit un chemin, jamais une adresse complète.
     */
    private static function chemin(string $lien): string
    {
        $chemin = '/'.ltrim((string) parse_url($lien, PHP_URL_PATH), '/');
        $requete = parse_url($lien, PHP_URL_QUERY);

        return $chemin.(is_string($requete) ? '?'.$requete : '');
    }
}
