<?php

namespace Modules\Courriels\Veille;

use Modules\Core\Contracts\SourceDePoints;
use Modules\Core\Support\Configuration;
use Modules\Core\Support\PointAttention;
use Modules\Messages\Enums\StatutEnvoi;
use Modules\Messages\Models\Envoi;
use Modules\Messages\Services\Expedition;

/**
 * Messages préparés (e-mail, SMS, WhatsApp) qui attendent la validation du
 * propriétaire ou dont l'envoi a échoué. Ceux d'un canal pas encore relié sont
 * listés sans rappel ; le jour où il l'est, ils reviennent, à relire avant d'envoyer.
 */
class EnvoisASuivre implements SourceDePoints
{
    public function __construct(private Expedition $expedition) {}

    public function points(): iterable
    {
        $envois = Envoi::query()->whereIn('statut', [StatutEnvoi::AValider->value, StatutEnvoi::Valide->value, StatutEnvoi::Echec->value])
            ->where(fn ($q) => $q->where('created_at', '>=', now()->subDays(30))->orWhere(fn ($q) => $q->where('canal', '!=', 'mail')->where('created_at', '>=', now()->subDays(90))))
            ->oldest()->limit(30)->get();

        foreach ($envois as $envoi) {
            $echec = $envoi->statut === StatutEnvoi::Echec;
            $pret = $this->expedition->estConfiguree($envoi->canal);
            $quoi = $envoi->canal === 'mail' ? "E-mail « {$envoi->objet} »" : Expedition::LIBELLES[$envoi->canal].' à '.($envoi->destinataire_nom ?: $envoi->destinataire_adresse);
            $texte = 'À '.($envoi->destinataire_nom ?: $envoi->destinataire_adresse).', préparé le '.$envoi->created_at->translatedFormat('l j F');

            yield new PointAttention(
                cle: "envoi:{$envoi->id}:{$envoi->statut->value}".($pret ? '' : ':attente'),
                titre: $quoi.' : '.match (true) {
                    ! $pret => 'gardé, pas parti',
                    $echec => 'non parti',
                    default => 'à relire et envoyer',
                },
                lien: route('messages.index'),
                detail: $pret ? $texte : Configuration::PAS_TERMINEE.'. '.$texte,
                haute: $echec && $pret,
                rappelDes: match (true) {
                    ! $pret => null,
                    $echec => $envoi->updated_at,
                    default => $envoi->created_at->copy()->addHours(4),
                },
                relanceHeures: 24,
            );
        }
    }
}
