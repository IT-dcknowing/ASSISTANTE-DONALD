<?php

namespace Modules\Integrations\Services;

use Closure;
use Illuminate\Support\Facades\Cache;
use Modules\Core\Models\AuditLog;
use Modules\Core\Support\ContexteOutils;

/**
 * Suppression dans une application Flow, toujours en deux temps : Donalde montre
 * ce qui va disparaître, puis le propriétaire confirme dans son message suivant.
 * L'accord est relu dans son texte et ne vaut qu'une fois, pour cette cible.
 */
class SuppressionFlow
{
    private const MINUTES = 30;

    public function __construct(private ContexteOutils $contexte) {}

    /**
     * @param  array<string, mixed>  $cible  Ce qui identifie exactement la suppression
     * @param  Closure(): string  $decrire  Lit et décrit l'élément visé
     * @param  Closure(): string  $supprimer  Supprime et renvoie le compte rendu
     * @return array<string, mixed>
     */
    public function traiter(array $cible, Closure $decrire, Closure $supprimer): array
    {
        $ordre = $this->contexte->ordreDuProprietaire();
        if ($ordre === null) {
            return ['ok' => false, 'resume' => 'Suppression refusée : seul un ordre du propriétaire, donné dans la discussion, permet de supprimer.'];
        }

        $cle = 'flow.suppression.'.$this->contexte->conversationId().'.'.hash('sha256', (string) json_encode($cible));
        $precedent = $this->contexte->messagePrecedentId();
        $proposeAu = Cache::pull($cle);

        if ($proposeAu !== null && $proposeAu === $precedent && $ordre->confirmeSuppression()) {
            $resume = $supprimer();
            AuditLog::noter('flow.supprime', details: $cible, acteur: 'donalde');

            return ['ok' => true, 'resume' => $resume];
        }

        $description = $decrire();
        Cache::put($cle, $this->contexte->messageUtilisateurId(), now()->addMinutes(self::MINUTES));

        return [
            'ok' => false,
            'a_valider' => true,
            'resume' => "À confirmer — suppression de {$description}",
            'consigne' => 'RIEN n’est encore supprimé. Montre exactement ce qui va disparaître, demande « Je supprime ? », puis, dès que l’utilisateur répond oui, rappelle cet outil avec les mêmes paramètres.',
        ];
    }
}
