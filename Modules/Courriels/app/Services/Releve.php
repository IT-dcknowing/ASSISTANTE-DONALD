<?php

namespace Modules\Courriels\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Core\Models\Setting;
use Modules\Core\Support\MarqueInterne;
use Modules\Courriels\Contracts\BoiteAvecEnvoyes;
use Modules\Courriels\Contracts\BoiteMail;
use Modules\Courriels\Exceptions\AccesRefuse;
use Modules\Courriels\Exceptions\ServeurInjoignable;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Models\CopieCourriel;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Models\CourrielEnvoye;
use Modules\Courriels\Support\MessageMime;
use RuntimeException;
use Throwable;

/**
 * Relève les nouveaux messages des boîtes mail et les range, puis lit les
 * en-têtes des messages envoyés pour savoir ce qui a reçu une réponse.
 */
class Releve
{
    /** Un accès refusé n'est retenté que de loin en loin : trop d'essais feraient bloquer l'adresse du serveur. */
    private const HEURES_AVANT_NOUVEL_ESSAI = 6;

    public function __construct(private BoiteMail $boite, private Boites $boites) {}

    /**
     * @return int Nombre de nouveaux courriels rangés
     */
    public function executer(): int
    {
        return $this->releverDepuis($this->boite);
    }

    /**
     * Relève la boîte principale (si configurée) puis toutes les boîtes actives (Mail DCK / Mail Google).
     * Une boîte en panne n'empêche pas de relever les autres ; l'erreur ne
     * remonte que si aucune boîte n'a pu être lue.
     */
    public function releverTout(): int
    {
        // Un message de 15 Mo occupe plus de 100 Mo le temps d'être découpé.
        $limite = ini_parse_quantity((string) ini_get('memory_limit'));
        if ($limite > 0 && $limite < 512 * 1024 * 1024) {
            ini_set('memory_limit', '512M');
        }

        $boites = $this->lecteurs();
        $total = 0;
        $lues = 0;
        $panne = null;
        foreach ($boites as [$boite, $boiteConfig]) {
            // Le planificateur et la page Connexions peuvent demander la même boîte au même moment.
            $verrou = Cache::lock('courriels.releve.'.md5($boiteConfig?->dossierCle() ?? $boite->dossier()), 600);
            if (! $verrou->get()) {
                $lues++;

                continue;
            }

            try {
                $total += $this->releverDepuis($boite, $boiteConfig);
                $boiteConfig?->forceFill(['derniere_releve_at' => now(), 'acces_refuse' => false, 'erreur' => null, 'erreur_le' => null])->saveQuietly();
                $lues++;
                $this->releverEnvoyes($boite, $boiteConfig?->dossierCle() ?? $boite->dossier());
            } catch (Throwable $exception) {
                report($exception);
                $boiteConfig?->noterEchec($this->enClair($exception), $exception instanceof AccesRefuse);
                $panne = $exception;
            } finally {
                $verrou->release();
            }
        }

        if ($lues === 0 && $panne !== null) {
            throw $panne;
        }

        return $total;
    }

    /**
     * Boîtes à lire : la principale si elle est réglée, puis les boîtes actives qui ont un accès.
     *
     * @return list<array{0: BoiteMail, 1: ?BoiteMailConfig}>
     */
    public function lecteurs(): array
    {
        $boites = $this->boite->estConfiguree() ? [[$this->boite, null]] : [];
        foreach (BoiteMailConfig::query()->where('actif', true)->where('en_attente', false)->get() as $boiteConfig) {
            if ($boiteConfig->aUnAcces() && ! $this->attendUneReconnexion($boiteConfig)) {
                $boites[] = [$this->boites->lecteur($boiteConfig), $boiteConfig];
            }
        }

        return $boites;
    }

    private function attendUneReconnexion(BoiteMailConfig $boite): bool
    {
        return $boite->acces_refuse && $boite->erreur_le?->gt(now()->subHours(self::HEURES_AVANT_NOUVEL_ESSAI)) === true;
    }

    /**
     * Les pannes de lecture ont une phrase faite pour l'écran ; une panne
     * interne (base, fichier) reste dans le journal technique.
     */
    private function enClair(Throwable $exception): string
    {
        return get_class($exception) === RuntimeException::class || $exception instanceof AccesRefuse || $exception instanceof ServeurInjoignable
            ? $exception->getMessage()
            : 'La lecture s’est arrêtée sur une erreur interne, notée dans le journal technique.';
    }

    /**
     * En-têtes des messages envoyés depuis la boîte. Sans incidence sur la
     * relève : si le dossier est absent ou illisible, on le note seulement.
     */
    private function releverEnvoyes(BoiteMail $boite, string $cle): void
    {
        if (! $boite instanceof BoiteAvecEnvoyes) {
            return;
        }

        $dossier = Str::limit($cle, 160, '').':envoyes';
        $dernierUid = CourrielEnvoye::query()->where('dossier', $dossier)->max('uid');

        try {
            $messages = $boite->releverEnvoyes(
                $dernierUid !== null ? (int) $dernierUid : null,
                today()->subDays((int) config('courriels.releve.premiers_jours', 7)),
                (int) config('courriels.releve.maximum', 100),
            );
        } catch (Throwable $exception) {
            report($exception);
            $messages = null;
        }

        self::noterVisibilite($cle, $messages !== null);

        foreach ($messages ?? [] as $message) {
            CourrielEnvoye::query()->firstOrCreate(
                ['dossier' => $dossier, 'uid' => $message['uid']],
                MessageMime::analyserEnvoye($message['entetes']),
            );
        }
    }

    /**
     * Boîtes (clé de dossier) dont les réponses envoyées sont invisibles pour
     * l'application : l'écran le dit, et les rappels en tiennent compte.
     *
     * @return list<string>
     */
    public static function envoyesInvisibles(): array
    {
        return array_keys(array_filter((array) Setting::lire('courriels.envoyes_visibles', []), fn (mixed $visible): bool => $visible === false));
    }

    private static function noterVisibilite(string $cle, bool $visible): void
    {
        $etats = (array) Setting::lire('courriels.envoyes_visibles', []);
        if (($etats[$cle] ?? null) !== $visible) {
            Setting::ecrire('courriels.envoyes_visibles', [...$etats, $cle => $visible]);
        }
    }

    public function releverDepuis(BoiteMail $boite, ?BoiteMailConfig $boiteConfig = null): int
    {
        $dossier = $boiteConfig ? $boiteConfig->dossierCle() : $boite->dossier();
        $dernierUid = max((int) Courriel::query()->where('dossier', $dossier)->max('uid'), (int) $boiteConfig?->dernier_uid);

        $messages = $boite->relever(
            $dernierUid > 0 ? $dernierUid : null,
            today()->subDays((int) config('courriels.releve.premiers_jours', 7)),
            (int) config('courriels.releve.maximum', 100),
        );

        // Première lecture d'une boîte : ce qu'elle contient déjà fait partie des anciens messages, résumés ensemble.
        $avant = $dernierUid > 0 ? null : ($boiteConfig?->connectee_le ?? now());
        $nouveaux = 0;
        foreach ($messages as $message) {
            $nouveaux += $this->ranger($message, $dossier, $boiteConfig, $avant) ? 1 : 0;
            // Un doublon n'est pas rangé, mais il est vu : la relève suivante repart après lui.
            $boiteConfig?->forceFill(['dernier_uid' => max((int) $boiteConfig->dernier_uid, $message['uid'])])->saveQuietly();
        }

        return $nouveaux;
    }

    /**
     * @param  array{uid: int, brut: string}  $message
     * @param  ?Carbon  $avant  reçu avant ce moment, un message est un ancien message
     * @return bool vrai si un nouveau courriel a été rangé
     */
    public function ranger(array $message, string $dossier, ?BoiteMailConfig $boiteConfig, ?Carbon $avant = null): bool
    {
        if (Courriel::query()->where('dossier', $dossier)->where('uid', $message['uid'])->exists()) {
            return false;
        }

        // Un code de connexion envoyé par Donalde n'est pas du courrier : ni rangé, ni résumé, ni annoncé.
        if (MarqueInterne::reconnaitre($message['brut'])) {
            return false;
        }

        $donnees = MessageMime::analyser($message['brut']);

        $dejaRange = $this->dejaRange($donnees);
        if ($dejaRange !== null) {
            if ($boiteConfig !== null && $dejaRange->boite_mail_id !== $boiteConfig->id) {
                CopieCourriel::query()->firstOrCreate(['dossier' => $dossier, 'uid' => $message['uid']], ['courriel_id' => $dejaRange->id, 'boite_mail_id' => $boiteConfig->id]);
            }

            return false;
        }

        $place = ['boite_mail_id' => $boiteConfig?->id, 'dossier' => $dossier, 'uid' => $message['uid']];
        try {
            $courriel = Courriel::query()->create([
                ...$donnees,
                ...$place,
                'recu_le' => $recuLe = $donnees['recu_le'] ?? now(),
                'ancien' => $recuLe->lt($avant ?? today()->subDays((int) config('courriels.analyse.jours', 7))),
                'extrait' => Str::limit((string) preg_replace('/\s+/u', ' ', $donnees['corps']), 290),
            ]);
        } catch (Throwable $exception) {
            // Un seul message illisible ne doit pas arrêter toute la boîte : sa place est gardée, avec un mot d'explication.
            // Si même cela échoue, la panne vient de la base et la relève s'arrête ici.
            report($exception);
            $texte = 'Ce message n’a pas pu être lu ici. Ouvrez-le dans votre messagerie.';
            Courriel::query()->create([...$place, 'expediteur_email' => 'inconnu', 'sujet' => 'Message illisible', 'recu_le' => now(), 'corps' => $texte, 'extrait' => $texte]);

            return true;
        }

        try {
            $this->rangerPieces($courriel, $message['brut']);
        } catch (Throwable $exception) {
            report($exception);
        }

        return true;
    }

    /**
     * Le même message, déjà rangé depuis une autre boîte ou avant un changement de serveur :
     * il ne sera pas expliqué, donc payé, deux fois. Sans identifiant, il faut que
     * l'expéditeur, la date, l'objet et le texte soient les mêmes.
     *
     * @param  array<string, mixed>  $donnees
     */
    private function dejaRange(array $donnees): ?Courriel
    {
        if ($donnees['message_id'] !== null) {
            return Courriel::query()->where('message_id', $donnees['message_id'])->first();
        }

        return $donnees['recu_le'] === null ? null : Courriel::query()->whereNull('message_id')->where('expediteur_email', $donnees['expediteur_email'])->where('recu_le', $donnees['recu_le'])->get()
            ->first(fn (Courriel $c): bool => $c->sujet === $donnees['sujet'] && $c->corps === $donnees['corps']);
    }

    private function rangerPieces(Courriel $courriel, string $brut): void
    {
        $pieces = [];
        // Le message a atteint la taille maximale : son dernier document est coupé.
        $incomplet = strlen($brut) >= (int) config('courriels.releve.taille_max', 15_000_000);
        foreach (MessageMime::piecesJointes($brut) as $index => $piece) {
            $nomFichier = preg_replace('/[^A-Za-z0-9._-]/', '_', $piece['nom']) ?: "piece_{$index}";
            $chemin = "{$courriel->dossierPieces()}/{$index}_{$nomFichier}";
            Storage::disk('local')->put($chemin, $piece['contenu']);
            $pieces[] = [
                'nom' => $piece['nom'],
                'type' => $piece['type'],
                'taille' => $piece['taille'],
                'chemin' => $chemin,
            ];
        }
        if ($pieces !== []) {
            if ($incomplet) {
                $pieces[array_key_last($pieces)]['incomplet'] = true;
            }
            $courriel->update(['pieces_jointes' => $pieces]);
        }
    }
}
