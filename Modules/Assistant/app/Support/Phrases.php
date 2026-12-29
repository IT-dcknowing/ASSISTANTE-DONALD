<?php

namespace Modules\Assistant\Support;

/**
 * Phrases fixes de Donalde. Elles sont pré-enregistrées avec la voix clonée
 * (commande donald:voix:preparer) pour être lues avec cette voix même quand
 * le moteur ou ElevenLabs ne répondent pas.
 */
final class Phrases
{
    public const MOTEUR_INJOIGNABLE = 'Je n\'arrive pas à joindre mon moteur pour le moment. Votre demande n\'est pas perdue : réessayez dans un instant.';

    public const MOTEUR_NON_BRANCHE = 'Mon moteur n\'est pas encore branché. En attendant, vous pouvez saisir vos tâches et rendez-vous dans les écrans Tâches et Agenda.';

    public const SATUREE = 'Je suis momentanément saturée. Réessayez dans une minute.';

    public const REFUS = 'Je ne peux pas traiter cette demande telle quelle. Pouvez-vous la reformuler ?';

    public const ACTIONS_MULTIPLES = 'J\'ai effectué plusieurs actions ; vérifiez le détail ci-dessous.';

    public const NOTE = 'C\'est noté.';

    public const SANS_REPONSE = 'Je n\'ai pas réussi à formuler ma réponse. Pouvez-vous reposer votre question ?';

    /**
     * @return list<string>
     */
    public static function toutes(): array
    {
        return [self::MOTEUR_INJOIGNABLE, self::MOTEUR_NON_BRANCHE, self::SATUREE, self::REFUS, self::ACTIONS_MULTIPLES, self::NOTE, self::SANS_REPONSE];
    }
}
