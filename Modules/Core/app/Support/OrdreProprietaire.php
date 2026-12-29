<?php

namespace Modules\Core\Support;

use Illuminate\Support\Str;

/**
 * Lecture stricte, côté serveur, de ce que le propriétaire a écrit : donne-t-il
 * un ordre d'envoi, ou confirme-t-il ce qui vient de lui être montré ? Au
 * moindre doute la réponse est non, et Donalde redemande.
 */
final class OrdreProprietaire
{
    private const POLITESSE = '(?:(?:bonjour|bonsoir|salut|donald|donalde|stp|svp|s il te plait|s il vous plait|merci de|peux tu|pouvez vous|tu peux) )*';

    private const VERBES_ENVOI = '(?:envoie|envoies|envoyer|envoyez|ecris|ecrire|ecrivez|transmets|transmettez)';

    /** Un mot qui nie, corrige, questionne ou diffère annule la confirmation. */
    private const RESERVES = '/\b(?:non|pas|ne|n|jamais|rien|mais|sauf|plutot|change|changer|changez|modifie|modifier|modifiez|remplace|remplacer|corrige|corriger|ajoute|ajouter|enleve|retire|attends|attendez|attendre|annule|annuler|annulez|stop|avant|demain|quand|si|plus tard|tout a l heure|pourquoi|a qui|combien|lequel|laquelle)\b/';

    public function __construct(private readonly string $texte) {}

    /**
     * « Oui », « vas-y », « envoie-le »… : accord sur l'envoi qui vient d'être montré.
     */
    public function confirmeEnvoi(): bool
    {
        return $this->confirme(self::VERBES_ENVOI);
    }

    /**
     * « Oui », « supprime », « efface-la »… : accord sur la suppression qui vient d'être montrée.
     */
    public function confirmeSuppression(): bool
    {
        return $this->confirme('(?:supprime|supprimer|supprimez|efface|effacer|effacez)');
    }

    /**
     * Le message demande lui-même une suppression (« supprime la tâche de demain »), ou accepte celle qui vient d'être montrée.
     */
    public function demandeSuppression(): bool
    {
        $texte = self::normaliser($this->texte);
        $verbe = '(?:supprim|efface|effacer|enleve|enlever|retire|retirer|annule|annuler)[a-z]*';

        return $this->confirmeSuppression()
            || (preg_match('/\b'.$verbe.'\b/', $texte) === 1 && preg_match('/\b(?:ne|n|sans|jamais)(?: [a-z]+){0,2} '.$verbe.'\b/', $texte) !== 1);
    }

    /**
     * « Relance Awa », « relance-les », « relance toute l'équipe » : ordre de relancer
     * cette personne avec le message proposé. Un autre nom ne vaut pas pour elle.
     */
    public function demandeRelance(string $nom): bool
    {
        $texte = self::normaliser($this->texte);
        if (str_contains($this->texte, '?') || preg_match(self::RESERVES, $texte) === 1
            || preg_match('/^'.self::POLITESSE.'(?:relance|relancer|relancez)\b(.*)$/', $texte, $morceaux) !== 1) {
            return false;
        }

        $cible = trim($morceaux[1]);
        $mots = array_filter(explode(' ', self::normaliser($nom)), fn (string $mot): bool => strlen($mot) >= 3);

        return preg_match('/^(?:le|la|les|(?:les )?tous|toutes|tout le monde|(?:toute )?l equipe)(?: maintenant| directement| stp| svp)*$/', $cible) === 1
            || array_intersect($mots, explode(' ', $cible)) !== [];
    }

    /**
     * Ordre complet dans une seule phrase : « Envoie un SMS à Koné : je serai en retard. »
     * Le canal et le destinataire sont dans la consigne, le texte est dicté mot pour mot.
     *
     * @param  callable(string $consigne): bool  $designeLeDestinataire
     */
    public function dicteEnvoi(string $canal, string $texte, callable $designeLeDestinataire): bool
    {
        if (preg_match('/^(.{1,200}?)\s*(?::|«|“|")\s*(.+)$/su', trim($this->texte), $morceaux) !== 1) {
            return false;
        }

        $consigne = self::normaliser($morceaux[1]);
        $motCanal = $canal === 'sms' ? '(?:sms|texto)' : 'whatsapp';

        return preg_match('/^'.self::POLITESSE.self::VERBES_ENVOI.'\b/', $consigne) === 1
            && preg_match('/\b'.$motCanal.'\b/', $consigne) === 1
            && preg_match(self::RESERVES, $consigne) !== 1
            && self::normaliser($texte) !== ''
            && self::normaliser($texte) === self::normaliser($morceaux[2])
            && $designeLeDestinataire($morceaux[1]);
    }

    /**
     * Minuscules sans accents ni ponctuation, mots séparés par une espace.
     */
    public static function normaliser(string $texte): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($texte))));
    }

    private function confirme(string $verbes): bool
    {
        if (preg_match('/^\s*(?:👍|✅|👌)\s*$/u', $this->texte) === 1) {
            return true;
        }

        // Une question n'est jamais un accord.
        if (str_contains($this->texte, '?')) {
            return false;
        }

        $accord = 'oui|ok|okay|d accord|vas y|allez y|allez|c est (?:bon|ok|parfait)|parfait|tres bien|bien sur|go|je valide|valide|validez|je confirme|confirme|'.$verbes;
        $liaison = 'donald|donalde|merci|stp|svp|s il te plait|s il vous plait|le|la|les|lui|leur|ce|ca|cela|message|sms|texto|whatsapp|tache|maintenant|tout de suite|directement|donc|alors|tel quel|comme ca|tu peux|vous pouvez';

        // Tout le message doit être un accord : « ok, lis mes mails » n'en est pas un.
        return preg_match('/^(?:(?:'.$liaison.') )*(?:'.$accord.')(?: (?:'.$accord.'|'.$liaison.'))*$/', self::normaliser($this->texte)) === 1;
    }
}
