<?php

namespace Modules\Contacts\Outils;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Contacts\Models\Contact;
use Modules\Core\Support\OutilControle;

/**
 * @extends OutilControle<Contact>
 */
class SupprimerContact extends OutilControle
{
    public function nom(): string
    {
        return 'supprimer_contact';
    }

    public function description(): string
    {
        return 'Supprime définitivement un ou plusieurs contacts (identifiants obtenus via rechercher_contacts). Appelle dès que la suppression est demandée : l’outil agit aussitôt si l’ordre désigne clairement le contact, sinon il renvoie ce qu’il faut faire confirmer.';
    }

    protected function noms(): array
    {
        return ['contact', 'contacts'];
    }

    protected function requete(): Builder
    {
        return Contact::query();
    }

    protected function titre(Model $element): string
    {
        return $element->nom;
    }

    protected function reperes(Model $element): string
    {
        return "{$element->civilite} {$element->nom} ".(Contact::RELATIONS[$element->relation] ?? '')." {$element->telephone} {$element->email}";
    }

    protected function journal(): string
    {
        return 'contact.supprime';
    }

    protected function agir(Model $element): void
    {
        $element->delete();
    }
}
