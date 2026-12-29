<?php

namespace Modules\Courriels\Outils;

use Illuminate\Support\Facades\Gate;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Courriels\Enums\EtatBoite;
use Modules\Courriels\Services\ComptesRelies;
use Modules\Courriels\Support\Fournisseur;

/**
 * État des comptes reliés, dit dans la discussion, avec le bouton qui
 * reconnecte celui que Google, Microsoft ou le serveur a coupé.
 */
class ConsulterComptesRelies implements OutilDonalde
{
    private const BOUTONS_MAX = 5;

    public function __construct(private ComptesRelies $comptes) {}

    public function nom(): string
    {
        return 'comptes_relies';
    }

    public function description(): string
    {
        return 'Dit quels comptes de Constant (mails, Google Agenda, Google Drive) sont reliés, coupés, à connecter, ou dont la configuration n’est pas terminée (dis-le avec ces mots, pas « ça ne passe pas », et dis ce qui manque), et affiche sous ta réponse le bouton qui les reconnecte. À utiliser pour « est-ce que mes mails sont connectés ? », « Google a coupé ? », « reconnecte mon Gmail », ou quand un autre outil échoue parce qu’un accès est refusé. Le bouton ouvre la page de Google ou de Microsoft : accepter là-bas est le seul geste que tu ne peux pas faire à sa place. Dis ce qui est coupé et invite à toucher le bouton ; n’écris pas d’adresse de page, et ne dis jamais qu’un compte est reconnecté tant que cet outil ne le montre pas.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'adresse' => ['type' => 'string', 'description' => 'Limiter à une adresse, en entier ou en partie, facultatif'],
            ],
        ];
    }

    public function executer(array $parametres): array
    {
        if (auth()->check() && Gate::denies('lire-courriels')) {
            return ['ok' => false, 'message' => 'Les comptes reliés sont réservés au propriétaire.'];
        }

        $cherchee = mb_strtolower(trim((string) ($parametres['adresse'] ?? '')));
        $garde = fn (string $adresse): bool => $cherchee === '' || str_contains(mb_strtolower($adresse), $cherchee);
        ['comptes' => $comptes, 'autres' => $autres] = $this->comptes->lister();
        $comptes = $comptes->filter(fn (array $c): bool => $garde($c['boite']->identifiant))->values();
        $coupures = array_values(array_filter($this->comptes->coupures(), fn (array $c): bool => $garde($c['adresse'])));

        $boutons = array_map(fn (array $c): array => ['libelle' => "Reconnecter {$c['adresse']}", 'url' => $c['lien']], $coupures);
        foreach ($comptes as $compte) {
            if (in_array($compte['etat'], [EtatBoite::AConnecter, EtatBoite::AFinir], true) || $compte['boite']->finitBientot()) {
                $boutons[] = ['libelle' => ($compte['boite']->finitBientot() ? 'Reconnecter ' : 'Connecter ').$compte['boite']->identifiant, 'url' => route('core.mes-connexions.reconnecter', ['compte', $compte['boite']->id])];
            }
        }

        return [
            'ok' => true,
            'resume' => match (true) {
                $comptes->isEmpty() && $autres === [] => 'Aucun compte relié.',
                $coupures === [] => 'Aucun compte coupé.',
                default => count($coupures).' compte(s) coupé(s), à reconnecter.',
            },
            'comptes' => $comptes->map(fn (array $c): array => array_filter([
                'adresse' => $c['boite']->identifiant,
                'chez' => Fournisseur::libelle($c['boite']->fournisseur),
                'etat' => $c['etat']->libelle(),
                'detail' => $c['detail'],
                'acces' => array_column($c['acces'], 'etat', 'nom'),
            ]))->all(),
            'autres_acces_google' => array_map(fn (array $a): array => ['nom' => $a['nom'], 'adresse' => $a['adresse'], 'etat' => $a['refuse'] ? 'coupé, à reconnecter' : 'relié'], array_values(array_filter($autres, fn (array $a): bool => $garde($a['adresse'])))),
            'boutons' => array_slice($boutons, 0, self::BOUTONS_MAX),
        ];
    }
}
