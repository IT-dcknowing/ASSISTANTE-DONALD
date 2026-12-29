<?php

namespace Modules\Core\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Modules\Administration\Models\MemoireEntree;
use Modules\Assistant\Contracts\MoteurDonalde;
use Modules\Assistant\Models\Conversation;
use Modules\Core\Enums\Role;
use Modules\Core\Notifications\RappelAutonomeNotification;
use Modules\Core\Support\PointAttention;
use Throwable;

/**
 * Veille proactive autonome sur la Mémoire IA :
 * s'il n'y a rien en mémoire, Donalde ne dit rien ; dès que de nouvelles données
 * apparaissent, elle analyse urgences, échéances et propositions et notifie le propriétaire.
 */
class AnalyseProactive
{
    public function __construct(private MoteurDonalde $moteur) {}

    public function analyserMemoire(): int
    {
        $entrees = MemoireEntree::query()
            ->with('categorie')
            ->where('actif', true)
            ->orderByDesc('updated_at')
            ->limit(25)
            ->get();

        if ($entrees->isEmpty()) {
            return 0;
        }

        $empreinte = sha1($entrees->map(fn (MemoireEntree $e) => $e->id.':'.$e->updated_at?->timestamp)->join('|'));
        if (Cache::get('donald.memoire.dernier_hash') === $empreinte) {
            return 0;
        }

        $proprietaire = User::query()->where('role', Role::Proprietaire)->where('actif', true)->first();
        if (! $proprietaire) {
            return 0;
        }

        $synthese = $this->synthetiser($entrees);
        Cache::forever('donald.memoire.dernier_hash', $empreinte);

        if ($synthese === null) {
            return 0;
        }

        $point = new PointAttention(
            cle: 'memoire.analyse.'.substr($empreinte, 0, 12),
            titre: 'Analyse proactive de votre mémoire',
            detail: Str::limit($synthese, 280),
            lien: route('memoire.index'),
            haute: true,
        );

        $proprietaire->notify(new RappelAutonomeNotification(
            titre: 'Analyse proactive · Mémoire Donalde',
            message: $synthese,
            lien: route('memoire.index'),
            haute: true,
            points: [$point],
        ));

        return 1;
    }

    /**
     * @param  Collection<int, MemoireEntree>  $entrees
     */
    private function synthetiser($entrees): ?string
    {
        $extrait = $entrees->map(function (MemoireEntree $e): string {
            $cat = $e->categorie?->nom ?? 'Mémoire';

            return "[{$cat} / {$e->source}] {$e->titre} : ".Str::limit($e->contenu, 350);
        })->join("\n");

        if ($this->moteur->estConfigure()) {
            try {
                $reponse = $this->moteur->repondre(
                    conversation: new Conversation(['canal' => 'veille']),
                    message: $extrait,
                    consigne: "Tu es Donalde, assistante de direction proactive du cabinet DC-KNOWING. Analyse ces éléments injectés en mémoire et rédige 3 points très concrets : urgences détectées, échéances proches ou dépassées, et actions proposées. Sois directe, sans blabla. S'il n'y a rien d'actionnable, réponds uniquement : RAS.",
                );
                $texte = trim((string) $reponse->texte);
                if ($texte !== '' && strtoupper($texte) !== 'RAS') {
                    return $texte;
                }

                return null;
            } catch (Throwable) {
                // Repli local ci-dessous si le moteur est momentanément indisponible.
            }
        }

        $urgentes = $entrees->filter(fn (MemoireEntree $e) => preg_match('/urgent|échéance|echeance|retard|impayé|impaye|relance|demain|bloqué|bloque/iu', $e->titre.' '.$e->contenu) === 1);
        if ($urgentes->isEmpty()) {
            return null;
        }

        return 'Points sensibles détectés en mémoire : '.$urgentes->take(3)->map(fn (MemoireEntree $e) => "{$e->titre} ({$e->source})")->join(', ').'. Ouvrez la Mémoire pour décider des actions.';
    }
}
