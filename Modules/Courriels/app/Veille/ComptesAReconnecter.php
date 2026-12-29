<?php

namespace Modules\Courriels\Veille;

use Modules\Administration\Models\DriveGoogle;
use Modules\Core\Contracts\SourceDePoints;
use Modules\Core\Support\PointAttention;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Support\Fournisseur;

/**
 * Boîtes et Drive qui ne répondent plus : sans cela, leur silence passerait
 * inaperçu. Google Agenda a sa propre alerte dans le module Agenda.
 */
class ComptesAReconnecter implements SourceDePoints
{
    public function points(): iterable
    {
        $boites = BoiteMailConfig::query()->where('actif', true)->get()->filter(fn (BoiteMailConfig $b): bool => $b->aUnAcces());
        $refusees = $boites->filter(fn (BoiteMailConfig $b): bool => $b->acces_refuse);

        foreach ($boites as $boite) {
            // Une panne passagère attend quelques heures ; un accès refusé ne reviendra pas tout seul.
            if ((! $boite->acces_refuse && ! $boite->estMuette()) || $boite->created_at?->gt(now()->subMinutes(30))) {
                continue;
            }

            yield new PointAttention(
                cle: "boite:{$boite->id}:".($boite->derniere_releve_at?->format('YmdHi') ?? 'jamais'),
                titre: "Je ne lis plus la boîte « {$boite->identifiant} »",
                lien: route('core.mes-connexions'),
                detail: $boite->etatEnClair().' '.($boite->acces_refuse ? 'Reconnectez-la depuis Connexions.' : 'Son état est dans Connexions.'),
                haute: true,
                immediat: $boite->acces_refuse,
                rappelDes: now(),
                relanceHeures: 24,
                discret: 'Une boîte mail est à reconnecter',
            );
        }

        foreach (DriveGoogle::query()->where('actif', true)->where('acces_refuse', true)->get() as $drive) {
            // La boîte du même compte a déjà son alerte : un seul clic répare les deux.
            if ($refusees->contains(fn (BoiteMailConfig $b): bool => Fournisseur::memeAdresse($b->identifiant, (string) $drive->email))) {
                continue;
            }

            yield new PointAttention(
                cle: "drive:{$drive->id}:".sha1((string) $drive->refresh_token),
                titre: 'Je n’ouvre plus le Drive « '.($drive->email ?: $drive->libelle).' »',
                lien: route('core.mes-connexions'),
                detail: 'Google n’accepte plus l’autorisation. Reconnectez ce compte depuis Connexions.',
                rappelDes: now(),
                discret: 'Un Drive est à reconnecter',
            );
        }
    }
}
