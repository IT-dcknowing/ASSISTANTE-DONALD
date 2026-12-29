<?php

namespace Modules\Courriels\Services;

use Modules\Courriels\Enums\StatutProposition;
use Modules\Courriels\Enums\SuiviCourriel;
use Modules\Courriels\Enums\TypeProposition;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Models\CourrielEnvoye;
use Modules\Messages\Enums\StatutEnvoi;
use Modules\Messages\Models\Envoi;

/**
 * Repère les courriels auxquels le propriétaire a déjà répondu, d'après ce
 * que l'application voit réellement.
 */
class Reponses
{
    /**
     * Clôt les demandes satisfaites par une réponse vue par l'application :
     * dossier des messages envoyés de la boîte, ou envois faits par Donalde.
     *
     * @return int Nombre de courriels auxquels une réponse a été trouvée
     */
    public function rapprocher(): int
    {
        $ouverts = Courriel::query()->aTraiter()->whereNull('repondu_le')->where('recu_le', '>=', now()->subDays(60))->with('propositions')->get();
        if ($ouverts->isEmpty()) {
            return 0;
        }

        $depuis = $ouverts->min('recu_le');
        $envoyes = CourrielEnvoye::query()->where('envoye_le', '>=', $depuis)->orderBy('envoye_le')->get();
        $envois = Envoi::query()->where('statut', StatutEnvoi::Envoye->value)->where('canal', 'mail')->where('envoye_le', '>=', $depuis)->orderBy('envoye_le')->get();

        $trouves = 0;
        foreach ($ouverts as $courriel) {
            $reponduLe = $envoyes->first(fn (CourrielEnvoye $e): bool => $e->repondA($courriel))?->envoye_le
                ?? $envois->first(fn (Envoi $e): bool => $this->envoiRepondA($e, $courriel))?->envoye_le;

            if ($reponduLe === null) {
                continue;
            }

            $courriel->update([
                'repondu_le' => $reponduLe,
                'suivi' => ($courriel->attendu?->estClosParUneReponse() ?? true) ? SuiviCourriel::Repondu : $courriel->suivi,
            ]);
            // Une réponse encore proposée n'a plus lieu d'être.
            $courriel->propositions()->enAttente()->where('type', TypeProposition::Reponse->value)
                ->update(['statut' => StatutProposition::Ecartee->value, 'decide_le' => $reponduLe]);
            $trouves++;
        }

        return $trouves;
    }

    private function envoiRepondA(Envoi $envoi, Courriel $courriel): bool
    {
        if ($envoi->envoye_le === null || $courriel->recu_le === null || $envoi->envoye_le->lte($courriel->recu_le)) {
            return false;
        }

        $prepare = $courriel->propositions->contains(fn ($p): bool => $p->type === TypeProposition::Reponse && $p->resultat_id === $envoi->id);
        $sujet = Courriel::normaliserSujet($courriel->sujet);

        return $prepare || ($sujet !== ''
            && $sujet === Courriel::normaliserSujet($envoi->objet)
            && in_array(mb_strtolower($envoi->destinataire_adresse), [mb_strtolower($courriel->expediteur_email), mb_strtolower($courriel->adresseDeReponse())], true));
    }
}
