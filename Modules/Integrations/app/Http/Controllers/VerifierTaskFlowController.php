<?php

namespace Modules\Integrations\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Modules\Integrations\Contracts\TaskFlow;
use Modules\Integrations\Services\LiaisonTaskFlow;

class VerifierTaskFlowController
{
    public function __invoke(LiaisonTaskFlow $liaison, TaskFlow $taskFlow): RedirectResponse
    {
        $retour = redirect()->route('admin.connexions.index', ['section' => 'flow', 'sous' => 'taskflow']);
        if (! $taskFlow->estConfigure()) {
            return $retour->with('alerte', 'TaskFlow : configuration pas terminée.');
        }

        $resultat = $liaison->demander();

        return match (true) {
            $resultat === null => $retour->with('succes', 'Vérification lancée. Le résultat s’affiche ici dans une minute : rechargez la page.'),
            $resultat['ok'] => $retour->with('succes', 'TaskFlow est relié à '.($resultat['nom'] ?? 'un compte sans nom').'.'),
            default => $retour->with('alerte', 'TaskFlow : configuration pas terminée. '.ucfirst($resultat['message']).'.'),
        };
    }
}
