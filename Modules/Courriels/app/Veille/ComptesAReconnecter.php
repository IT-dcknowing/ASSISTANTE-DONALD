<?php

namespace Modules\Courriels\Veille;

use Modules\Core\Contracts\SourceDePoints;
use Modules\Core\Support\PointAttention;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Services\ComptesRelies;
use Modules\Courriels\Support\Fournisseur;

/**
 * Comptes coupés par Google, Microsoft ou le serveur (mails, agenda et Drive,
 * une seule alerte par compte), boîtes qui se taisent, et accès dont Google a
 * annoncé la fin. Un clic sur l'alerte ouvre la reconnexion du bon compte.
 */
class ComptesAReconnecter implements SourceDePoints
{
    public function __construct(private ComptesRelies $comptes) {}

    public function points(): iterable
    {
        foreach ($this->comptes->coupures() as $coupure) {
            $motDePasse = $coupure['boite'] !== null && $coupure['boite']->fournisseur === Fournisseur::MOT_DE_PASSE;
            $lus = implode(', ', array_map(fn (string $a): string => ['Mails' => 'les mails', 'Agenda' => 'l’agenda', 'Drive' => 'le Drive'][$a], $coupure['acces']));

            yield new PointAttention(
                cle: $coupure['cle'],
                titre: $motDePasse ? "Le mot de passe de « {$coupure['adresse']} » est refusé" : "{$coupure['chez']} a coupé l’accès à « {$coupure['adresse']} »",
                lien: $coupure['lien'],
                detail: "Je ne lis plus {$lus} de ce compte. ".($motDePasse
                    ? 'Touchez pour redonner le mot de passe.'
                    : "Touchez pour le reconnecter : la page de {$coupure['chez']} s’ouvre, il reste à accepter."),
                haute: true,
                immediat: true,
                rappelDes: now(),
                relanceHeures: 24,
                discret: 'Un compte est à reconnecter',
                bouton: $motDePasse ? 'Redonner le mot de passe' : "Reconnecter avec {$coupure['chez']}",
            );
        }

        foreach (BoiteMailConfig::query()->where('actif', true)->where('en_attente', false)->where('acces_refuse', false)->get() as $boite) {
            if (! $boite->aUnAcces() || $boite->estInachevee()) {
                continue;
            }
            if ($boite->finitBientot()) {
                yield $this->finAnnoncee($boite);
            }
            // Une panne passagère attend quelques heures avant d'être signalée.
            if ($boite->estMuette() && ! $boite->created_at?->gt(now()->subMinutes(30))) {
                yield new PointAttention(
                    cle: "boite:{$boite->id}:".($boite->derniere_releve_at?->format('YmdHi') ?? 'jamais'),
                    titre: "Je ne lis plus la boîte « {$boite->identifiant} »",
                    lien: route('core.mes-connexions'),
                    detail: $boite->etatEnClair().' Son état est dans Connexions.',
                    haute: true,
                    rappelDes: now(),
                    relanceHeures: 24,
                    discret: 'Une boîte mail ne répond plus',
                );
            }
        }
    }

    private function finAnnoncee(BoiteMailConfig $boite): PointAttention
    {
        $fin = $boite->oauth_expire_le?->translatedFormat('l j F à H\hi');

        return new PointAttention(
            cle: "boite:{$boite->id}:fin:".substr(sha1((string) $boite->oauth_refresh_token), 0, 16),
            titre: "L’accès Google à « {$boite->identifiant} » s’arrête {$fin}",
            lien: route('core.mes-connexions.reconnecter', ['compte', $boite->id]),
            detail: 'Google l’a annoncé. Reconnectez ce compte avant, et rien ne s’arrêtera.',
            haute: true,
            immediat: true,
            rappelDes: now(),
            relanceHeures: 24,
            discret: 'Un compte est à reconnecter bientôt',
            bouton: 'Reconnecter avec Google',
        );
    }
}
