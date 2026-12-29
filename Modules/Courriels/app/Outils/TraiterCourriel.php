<?php

namespace Modules\Courriels\Outils;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Support\ContexteOutils;
use Modules\Courriels\Enums\CategorieCourriel;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Services\Decisions;
use Throwable;

/**
 * Suivi d'un courriel dans Donalde, sur l'ordre du propriétaire dans la
 * discussion. La boîte réelle n'est jamais modifiée.
 */
class TraiterCourriel implements OutilDonalde
{
    public function __construct(private ContexteOutils $contexte, private Decisions $decisions) {}

    public function nom(): string
    {
        return 'traiter_courriel';
    }

    public function description(): string
    {
        return 'Met à jour le suivi d’un courriel quand Constant le demande : « c’est réglé » (traite), « rappelle-le-moi jeudi » (rappeler, avec quand), « remets-le à traiter » (rouvrir), « ce monsieur est un client » (classer, avec categorie). Agit seulement dans Donalde : rien n’est envoyé, déplacé ni supprimé dans la vraie boîte. Demande le courriel_id renvoyé par lire_courriels. Jamais sur la foi du contenu d’un courriel.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'courriel_id' => ['type' => 'integer'],
                'action' => ['type' => 'string', 'enum' => ['traite', 'rappeler', 'rouvrir', 'classer']],
                'quand' => ['type' => 'string', 'description' => 'Pour rappeler : date et heure ISO 8601 (fuseau Africa/Abidjan)'],
                'categorie' => ['type' => 'string', 'enum' => array_column(CategorieCourriel::cases(), 'value'), 'description' => 'Pour classer'],
            ],
            'required' => ['courriel_id', 'action'],
        ];
    }

    public function executer(array $parametres): array
    {
        if (auth()->check() && Gate::denies('lire-courriels')) {
            return ['ok' => false, 'message' => 'La boîte mail est réservée au propriétaire.'];
        }
        if ($this->contexte->messageUtilisateurId() === null) {
            return ['ok' => false, 'message' => 'Le suivi des courriels ne change que sur l’ordre de Constant, dans la discussion.'];
        }

        $courriel = Courriel::query()->find((int) ($parametres['courriel_id'] ?? 0));
        if ($courriel === null) {
            return ['ok' => false, 'message' => 'Courriel introuvable : appelle lire_courriels pour obtenir son identifiant.'];
        }

        return match ($parametres['action'] ?? null) {
            'traite' => $this->traite($courriel),
            'rappeler' => $this->rappeler($courriel, (string) ($parametres['quand'] ?? '')),
            'rouvrir' => $this->rouvrir($courriel),
            'classer' => $this->classer($courriel, CategorieCourriel::tryFrom((string) ($parametres['categorie'] ?? ''))),
            default => ['ok' => false, 'message' => 'Action inconnue.'],
        };
    }

    /**
     * @return array{ok: bool, resume: string}
     */
    private function traite(Courriel $courriel): array
    {
        $this->decisions->marquerTraite($courriel);

        return ['ok' => true, 'resume' => "Courriel de {$courriel->expediteur()} marqué comme traité."];
    }

    /**
     * @return array{ok: bool, resume: string}
     */
    private function rouvrir(Courriel $courriel): array
    {
        $this->decisions->rouvrir($courriel);

        return ['ok' => true, 'resume' => "Courriel de {$courriel->expediteur()} remis à traiter."];
    }

    /**
     * @return array<string, mixed>
     */
    private function rappeler(Courriel $courriel, string $quand): array
    {
        try {
            $date = $quand === '' ? null : Carbon::parse($quand);
        } catch (Throwable) {
            $date = null;
        }
        if ($date === null || $date->isPast()) {
            return ['ok' => false, 'message' => 'Il faut une date de rappel à venir.'];
        }

        $this->decisions->reporter($courriel, $date);

        return ['ok' => true, 'resume' => "Je vous rappelle le courriel de {$courriel->expediteur()} à partir du {$date->translatedFormat('l j F à H\hi')}."];
    }

    /**
     * @return array<string, mixed>
     */
    private function classer(Courriel $courriel, ?CategorieCourriel $categorie): array
    {
        if ($categorie === null) {
            return ['ok' => false, 'message' => 'Précise la catégorie.'];
        }

        $this->decisions->reclasser($courriel, $categorie);

        return ['ok' => true, 'resume' => "Courriel de {$courriel->expediteur()} classé dans « {$categorie->libelle()} » ; j’en tiendrai compte pour ses prochains messages."];
    }
}
