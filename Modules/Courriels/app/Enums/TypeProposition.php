<?php

namespace Modules\Courriels\Enums;

enum TypeProposition: string
{
    case Tache = 'tache';
    case RendezVous = 'rendez_vous';
    case Reponse = 'reponse';

    public function libelle(): string
    {
        return match ($this) {
            self::Tache => 'Tâche',
            self::RendezVous => 'Rendez-vous',
            self::Reponse => 'Réponse',
        };
    }

    /**
     * Libellé du bouton qui accepte la proposition.
     */
    public function bouton(): string
    {
        return match ($this) {
            self::Tache => 'Créer la tâche',
            self::RendezVous => 'Ajouter à l’agenda',
            self::Reponse => 'Relire et envoyer',
        };
    }

    public function icone(): string
    {
        return match ($this) {
            self::Tache => 'tache',
            self::RendezVous => 'agenda',
            self::Reponse => 'mail',
        };
    }
}
