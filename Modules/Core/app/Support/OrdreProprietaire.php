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

    /** Actions qui touchent des données existantes, contrôlées par {@see OutilControle}. */
    private const VERBES_ACTION = [
        'supprimer' => 'supprime|supprimes|supprimer|supprimez|efface|effaces|effacer|effacez|retire|retires|retirer|retirez|enleve|enleves|enlever|enlevez|annule|annules|annuler|annulez',
        'valider' => 'valide|valides|valider|validez|confirme|confirmes|confirmer|confirmez',
    ];

    private const AMORCE = '(?:(?:bonjour|bonsoir|salut|donald|donalde|stp|svp|s il te plait|s il vous plait|merci de|peux tu|tu peux|pouvez vous|vous pouvez|je veux que tu|je voudrais que tu|il faut|oui|ok|d accord|alors|donc|aussi|et|puis|ensuite|maintenant) )*';

    /** Où que ce soit dans le message, un de ces mots impose de redemander. */
    private const RETENUE = '/\b(?:non|pas|ne|n|jamais|rien|sauf|excepte|hormis|attends|attendez|attendre|stop|plus tard|si|quand|avant|apres|tous|toutes|tout|toute|chaque|plusieurs)\b/';

    /** Le message demande de travailler sur un texte : les verbes qu'il contient ne sont pas des ordres. */
    private const LECTURE = '/^(?:(?:peux tu|tu peux|merci de|donald|donalde|stp|svp|s il te plait) )*(?:resume|resumer|traduis|traduire|lis|lire|analyse|analyser|reponds|repondre|explique|expliquer|corrige|corriger|reformule|reformuler|redige|rediger|ecris|ecrire|envoie|envoyer|transmets|transmettre|dis|note|voici|voila|regarde|tr|fwd|re|de|objet)\b/';

    private const MOTS_VIDES = 'le la l les un une du de des d au aux a ce cet cette moi mon ma mes notre nos son sa ses stp svp merci s il te vous plait donald donalde maintenant directement definitivement dans sur pour avec chez en et numero n intitule intitulee nomme nommee appele appelee titre qui s appelle est prevu prevue';

    private const NOMBRES = ['deux' => 2, 'trois' => 3, 'quatre' => 4, 'cinq' => 5, 'six' => 6, 'sept' => 7, 'huit' => 8, 'neuf' => 9, 'dix' => 10];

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
     * Accord sur l'action montrée au message précédent. « Oui, supprime les
     * trois » ne vaut que si trois éléments ont été montrés.
     *
     * @param  'supprimer'|'valider'  $action
     */
    public function confirmeAction(string $action, int $nombreMontre = 1): bool
    {
        $nombres = implode('|', array_keys(self::NOMBRES));
        $texte = self::normaliser($this->texte);
        if (preg_match_all('/\b(?:'.$nombres.')\b/', $texte, $cites) > 0 && array_unique(array_map(fn (string $n): int => self::NOMBRES[$n], $cites[0])) !== [$nombreMontre]) {
            return false;
        }

        return $this->confirme('(?:'.self::VERBES_ACTION[$action].')', $nombres.'|tous|toutes|tout|contact|contacts|taches|rendez vous|rdv|client|fournisseur|mission|missions|mouvement|mouvements|paiement|projet|objectif|routine|reunion|discussion|travail');
    }

    /**
     * Ordre direct qui désigne un seul élément : « Supprime le contact Koné ».
     * Le verbe ouvre la phrase, le type est nommé (ou le titre cité en entier)
     * et chaque mot utile se retrouve dans la cible et dans elle seule.
     *
     * @param  'supprimer'|'valider'  $action
     * @param  list<string>  $noms  Noms courants du type visé (« contact », « rendez-vous »…)
     * @param  callable(): iterable<int|string, string>  $candidats  Repères de tous les éléments du même type, par identifiant
     */
    public function ordonne(string $action, array $noms, int|string $cible, string $titre, callable $candidats): bool
    {
        // Un message long est souvent un texte collé : au moindre doute, on redemande.
        if (mb_strlen($this->texte) > 300 || preg_match(self::LECTURE, self::normaliser($this->texte)) === 1) {
            return false;
        }
        $texte = str_replace('tout de suite', 'maintenant', self::normaliser($this->texte));
        if (preg_match(self::RETENUE, $texte) === 1) {
            return false;
        }

        $noms = array_map(self::normaliser(...), $noms);
        foreach ($this->phrases() as $phrase) {
            $mots = $this->motsDeLOrdre($action, $phrase, $noms, $titre);
            if ($mots === null) {
                continue;
            }

            $trouves = [];
            foreach ($candidats() as $id => $reperes) {
                if (array_diff($mots, explode(' ', self::normaliser($reperes))) === []) {
                    $trouves[] = (string) $id;
                }
            }
            if ($trouves === [(string) $cible]) {
                return true;
            }
        }

        return false;
    }

    /**
     * Phrases écrites par l'auteur, avant tout texte introduit par deux-points.
     *
     * @return list<string>
     */
    private function phrases(): array
    {
        $propre = (string) preg_split('/:\s/u', $this->texte, 2)[0];

        return preg_split('/(?<=[?!.;])\s+|[,;\n]+|\s+(?:et|puis|mais|ensuite)\s+/iu', $propre, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /**
     * Mots qui désignent la cible dans un ordre, ou null si la phrase n'en est pas un.
     *
     * @param  list<string>  $noms
     * @return ?list<string>
     */
    private function motsDeLOrdre(string $action, string $phrase, array $noms, string $titre): ?array
    {
        $texte = str_replace('tout de suite', 'maintenant', self::normaliser($phrase));
        if (preg_match('/^'.self::AMORCE.'(?:'.self::VERBES_ACTION[$action].')\b(?! (?:moi )?(?:les|mes|ces|leurs)\b)(.*)$/', $texte, $morceaux) !== 1) {
            return null;
        }
        // « Je supprime Koné ? » est une question ; « Peux-tu supprimer Koné ? » est une demande.
        if (str_contains($phrase, '?') && preg_match('/\b(?:peux tu|tu peux|pouvez vous|vous pouvez)\b/', $texte) !== 1) {
            return null;
        }

        $suite = ' '.trim($morceaux[1]).' ';
        $type = false;
        foreach ($noms as $nom) {
            $reste = str_replace(" {$nom} ", ' ', $suite);
            $type = $type || $reste !== $suite;
            $suite = $reste;
        }

        $mots = array_values(array_diff(array_filter(explode(' ', $suite)), explode(' ', self::MOTS_VIDES)));
        $titreEntier = array_diff(explode(' ', self::normaliser($titre)), explode(' ', $texte)) === [];

        return $mots !== [] && ($type || $titreEntier) ? $mots : null;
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

    private function confirme(string $verbes, string $mots = 'tache'): bool
    {
        if (preg_match('/^\s*(?:👍|✅|👌)\s*$/u', $this->texte) === 1) {
            return true;
        }

        // Une question n'est jamais un accord.
        if (str_contains($this->texte, '?')) {
            return false;
        }

        $accord = 'oui|ok|okay|d accord|vas y|allez y|allez|c est (?:bon|ok|parfait)|parfait|tres bien|bien sur|go|je valide|valide|validez|je confirme|confirme|'.$verbes;
        $liaison = 'donald|donalde|merci|stp|svp|s il te plait|s il vous plait|le|la|les|lui|leur|ce|ca|cela|message|sms|texto|whatsapp|tache|'.$mots.'|maintenant|tout de suite|directement|donc|alors|tel quel|comme ca|tu peux|vous pouvez';

        // Tout le message doit être un accord : « ok, lis mes mails » n'en est pas un.
        return preg_match('/^(?:(?:'.$liaison.') )*(?:'.$accord.')(?: (?:'.$accord.'|'.$liaison.'))*$/', self::normaliser($this->texte)) === 1;
    }
}
