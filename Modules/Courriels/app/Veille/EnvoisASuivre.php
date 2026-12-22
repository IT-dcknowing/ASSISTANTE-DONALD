<?php

namespace Modules\Courriels\Veille;

use Modules\Core\Contracts\SourceDePoints;
use Modules\Core\Support\PointAttention;
use Modules\Messages\Enums\StatutEnvoi;
use Modules\Messages\Models\Envoi;

/**
 * E-mails préparés qui attendent la validation du propriétaire, ou dont l'envoi a échoué.
 */
class EnvoisASuivre implements SourceDePoints
{
    public function points(): iterable
    {
        $envois = Envoi::query()->whereIn('statut', [StatutEnvoi::AValider->value, StatutEnvoi::Echec->value])
            ->where('created_at', '>=', now()->subDays(30))->oldest()->limit(30)->get();

        foreach ($envois as $envoi) {
            $echec = $envoi->statut === StatutEnvoi::Echec;

            yield new PointAttention(
                cle: "envoi:{$envoi->id}:{$envoi->statut->value}",
                titre: ($echec ? 'E-mail non parti : ' : 'E-mail à relire et envoyer : ').$envoi->objet,
                lien: route('messages.index'),
                detail: 'À '.($envoi->destinataire_nom ?: $envoi->destinataire_adresse).', préparé le '.$envoi->created_at->translatedFormat('l j F'),
                haute: $echec,
                rappelDes: $echec ? $envoi->updated_at : $envoi->created_at->copy()->addHours(4),
                relanceHeures: 24,
            );
        }
    }
}
