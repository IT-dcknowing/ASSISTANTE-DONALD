<?php

namespace Modules\Courriels\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Core\Models\Setting;
use Modules\Courriels\Contracts\BoiteAvecEnvoyes;
use Modules\Courriels\Contracts\BoiteMail;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Models\CourrielEnvoye;
use Modules\Courriels\Support\MessageMime;
use Throwable;

/**
 * Relève les nouveaux messages des boîtes mail et les range, puis lit les
 * en-têtes des messages envoyés pour savoir ce qui a reçu une réponse.
 */
class Releve
{
    public function __construct(private BoiteMail $boite) {}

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

        /** @var list<array{0: BoiteMail, 1: ?BoiteMailConfig}> $boites */
        $boites = $this->boite->estConfiguree() ? [[$this->boite, null]] : [];
        foreach (BoiteMailConfig::query()->where('actif', true)->get() as $boiteConfig) {
            $boites[] = [new ClientImap($boiteConfig->versConfigImap(), (int) config('courriels.releve.taille_max', 15_000_000)), $boiteConfig];
        }

        $total = 0;
        $lues = 0;
        $panne = null;
        foreach ($boites as [$boite, $boiteConfig]) {
            try {
                $total += $this->releverDepuis($boite, $boiteConfig);
                $boiteConfig?->forceFill(['derniere_releve_at' => now()])->saveQuietly();
                $lues++;
            } catch (Throwable $exception) {
                report($exception);
                $panne = $exception;

                continue;
            }
            $this->releverEnvoyes($boite, $boiteConfig?->dossierCle() ?? $boite->dossier());
        }

        if ($lues === 0 && $panne !== null) {
            throw $panne;
        }

        return $total;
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
        $dernierUid = Courriel::query()->where('dossier', $dossier)->max('uid');

        $messages = $boite->relever(
            $dernierUid !== null ? (int) $dernierUid : null,
            today()->subDays((int) config('courriels.releve.premiers_jours', 7)),
            (int) config('courriels.releve.maximum', 100),
        );

        $nouveaux = 0;
        foreach ($messages as $message) {
            if (Courriel::query()->where('dossier', $dossier)->where('uid', $message['uid'])->exists()) {
                continue;
            }

            $donnees = MessageMime::analyser($message['brut']);

            if ($donnees['message_id'] !== null && Courriel::query()->where('message_id', $donnees['message_id'])->exists()) {
                continue;
            }

            $courriel = Courriel::query()->create([
                ...$donnees,
                'boite_mail_id' => $boiteConfig?->id,
                'dossier' => $dossier,
                'uid' => $message['uid'],
                'recu_le' => $donnees['recu_le'] ?? now(),
                'extrait' => Str::limit((string) preg_replace('/\s+/', ' ', $donnees['corps']), 290),
            ]);

            $pieces = [];
            // Le message a atteint la taille maximale : son dernier document est coupé.
            $incomplet = strlen($message['brut']) >= (int) config('courriels.releve.taille_max', 15_000_000);
            foreach (MessageMime::piecesJointes($message['brut']) as $index => $piece) {
                $nomFichier = preg_replace('/[^A-Za-z0-9._-]/', '_', $piece['nom']) ?: "piece_{$index}";
                $chemin = "courriels-pieces/{$courriel->id}/{$index}_{$nomFichier}";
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

            $nouveaux++;
        }

        return $nouveaux;
    }
}
