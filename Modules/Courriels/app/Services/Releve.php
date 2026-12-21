<?php

namespace Modules\Courriels\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Courriels\Contracts\BoiteMail;
use Modules\Courriels\Jobs\ResumerCourriel;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Support\MessageMime;

/**
 * Relève les nouveaux messages de la boîte mail, les range, puis les fait résumer.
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
     */
    public function releverTout(): int
    {
        $total = 0;

        if ($this->boite->estConfiguree()) {
            $total += $this->releverDepuis($this->boite);
        }

        foreach (BoiteMailConfig::query()->where('actif', true)->get() as $boiteConfig) {
            $client = new ClientImap($boiteConfig->versConfigImap());
            $total += $this->releverDepuis($client, $boiteConfig);
            $boiteConfig->forceFill(['derniere_releve_at' => now()])->saveQuietly();
        }

        return $total;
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
                $courriel->update(['pieces_jointes' => $pieces]);
            }

            $nouveaux++;
        }

        return $nouveaux;
    }

    /**
     * Résume les courriels récents qui n'ont pas encore de résumé.
     *
     * @return int Nombre de courriels traités
     */
    public function resumerEnAttente(int $limite = 20): int
    {
        $ids = Courriel::query()->whereNull('resume')->recusDepuis(30)->latest('recu_le')->limit($limite)->pluck('id');

        foreach ($ids as $id) {
            ResumerCourriel::dispatchSync($id);
        }

        return $ids->count();
    }
}
