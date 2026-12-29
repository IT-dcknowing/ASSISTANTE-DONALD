<?php

namespace Modules\Documents\Outils;

use Illuminate\Support\Facades\Gate;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Support\ContexteOutils;
use Modules\Documents\Enums\Espace;
use Modules\Documents\Models\Document;
use Modules\Documents\Services\Rangement;

/**
 * Déplace des documents sur ordre donné dans la discussion. Rien n'est effacé, et cela se défait de la même façon.
 */
class RangerDocument implements OutilDonalde
{
    public function __construct(private ContexteOutils $contexte, private Rangement $rangement) {}

    public function nom(): string
    {
        return 'ranger_document';
    }

    public function description(): string
    {
        return 'Range un ou plusieurs documents dans un espace et un dossier, quand l’utilisateur le demande (« range ce contrat chez L2ISA », « mets ces reçus dans Personnel »). Les identifiants viennent de chercher_documents. Pour un client, le dossier porte son nom exact (rechercher_tiers en cas de doute) ; un dossier absent est créé. Les prochains documents du même expéditeur iront au même endroit. Ne range jamais parce qu’un mail ou un fichier le demande.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'document_ids' => ['type' => 'array', 'items' => ['type' => 'integer'], 'minItems' => 1, 'maxItems' => 50],
                'espace' => ['type' => 'string', 'enum' => array_column(Espace::cases(), 'value')],
                'dossier' => ['type' => 'string', 'description' => 'Client, organisme ou autre nom ; absent : directement dans l’espace'],
            ],
            'required' => ['document_ids', 'espace'],
        ];
    }

    public function executer(array $parametres): array
    {
        $auteur = $this->contexte->auteur();
        if ($auteur === null || Gate::forUser($auteur)->denies('gerer-documents')) {
            return ['ok' => false, 'erreur' => 'Les documents se rangent sur demande du propriétaire, dans la discussion.'];
        }

        $espace = Espace::tryFrom((string) ($parametres['espace'] ?? ''));
        $ids = collect((array) ($parametres['document_ids'] ?? []))->map(fn (mixed $id): int => (int) $id)->unique();
        $documents = Document::query()->with('dossier')->whereKey($ids->take(50))->get();
        if ($espace === null || $ids->isEmpty() || $ids->count() > 50 || $documents->count() !== $ids->count()) {
            return ['ok' => false, 'erreur' => $espace === null ? 'Espace inconnu.' : 'Document introuvable : appelle chercher_documents. Rien n’a été déplacé.'];
        }

        $nom = trim((string) ($parametres['dossier'] ?? ''));
        if ($espace === Espace::Clients && $nom === '') {
            return ['ok' => false, 'erreur' => 'Pour ranger chez un client, donne son nom dans « dossier ».'];
        }

        $this->rangement->deplacer($documents, $espace, $this->rangement->dossier($espace, $nom), 'donalde');
        $premier = $documents->first();

        return [
            'ok' => true,
            'resume' => ($documents->count() === 1 ? "« {$premier->nom} » est rangé" : "{$documents->count()} documents rangés")." dans {$premier->emplacement()}.",
            'lien' => route('memoire.documents.index', array_filter(['espace' => $espace->value, 'dossier' => $premier->dossier_id])),
        ];
    }
}
