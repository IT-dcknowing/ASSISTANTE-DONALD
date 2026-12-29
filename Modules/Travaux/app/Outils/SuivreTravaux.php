<?php

namespace Modules\Travaux\Outils;

use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Support\ContexteOutils;
use Modules\Travaux\Models\FichierTravail;
use Modules\Travaux\Models\Travail;
use Modules\Travaux\Services\AnnulationTravail;

class SuivreTravaux implements OutilDonalde
{
    public function __construct(private ContexteOutils $contexte, private AnnulationTravail $annulation) {}

    public function nom(): string
    {
        return 'suivre_travaux';
    }

    public function description(): string
    {
        return 'Travaux de fond lancés avec lancer_travail : « lister » donne leur état, leurs fichiers produits et le lien ; « annuler » arrête un travail en cours (avec id).';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'action' => ['type' => 'string', 'enum' => ['lister', 'annuler']],
                'id' => ['type' => 'integer', 'description' => 'Obligatoire pour annuler'],
            ],
            'required' => ['action'],
        ];
    }

    public function executer(array $parametres): array
    {
        if ($parametres['action'] === 'annuler') {
            return $this->annuler((int) ($parametres['id'] ?? 0));
        }

        $travaux = $this->travaux()->with('sorties')->latest()->limit(15)->get();

        return [
            'ok' => true,
            'resume' => $travaux->isEmpty() ? 'Aucun travail de fond.' : $travaux->count().' travail(aux) de fond.',
            'travaux' => $travaux->map(fn (Travail $t): array => [
                'id' => $t->id,
                'titre' => $t->titre,
                'statut' => $t->statut->libelle(),
                'lance_le' => $t->created_at->format('d/m/Y H:i'),
                'duree' => $t->duree(),
                'fichiers' => $t->sorties->map(fn (FichierTravail $f): string => $f->nom)->all(),
                'lien' => route('travaux.show', $t),
            ])->all(),
        ];
    }

    /**
     * Dans une discussion, chacun ne voit que ses travaux (le propriétaire, tous).
     *
     * @return Builder<Travail>
     */
    private function travaux(): Builder
    {
        $auteur = $this->contexte->auteur();

        return Travail::query()->when($auteur !== null, fn (Builder $q) => $q->visiblesPar($auteur));
    }

    /**
     * @return array<string, mixed>
     */
    private function annuler(int $id): array
    {
        if ($this->contexte->messageUtilisateurId() === null) {
            return ['ok' => false, 'erreur' => 'Un travail ne s’annule que sur demande, dans la discussion.'];
        }

        $travail = $this->travaux()->find($id);
        if ($travail === null) {
            return ['ok' => false, 'erreur' => 'Travail introuvable.'];
        }

        return $this->annulation->annuler($travail, 'donalde')
            ? ['ok' => true, 'resume' => "Travail « {$travail->titre} » annulé.", 'lien' => route('travaux.show', $travail)]
            : ['ok' => false, 'erreur' => 'Ce travail est déjà fini.'];
    }
}
