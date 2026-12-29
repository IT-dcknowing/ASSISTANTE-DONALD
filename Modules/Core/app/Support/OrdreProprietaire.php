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

    /** Chaque phrase d'un message d'ordres s'ouvre sur l'un de ces verbes ; sinon c'est peut-être un texte rapporté. */
    private const COMMANDES = '(?:supprim|effac|retir|enlev|annul|ajout|cree|creer|met|marqu|note|planifi|plac|deplac|modifi|chang|renomm|valid|confirm|enregistr|bloqu|report|corrig|rappel|prevo|archiv|termin|retiens|oubli)\w*';

    private const COURTOISIE = '/^(?:(?:bonjour|bonsoir|salut|donald|donalde|merci|stp|svp|s il te plait|s il vous plait|ok|oui) ?)*$/';

    private const MOIS = 'janvier|fevrier|mars|avril|mai|juin|juillet|aout|septembre|octobre|novembre|decembre';

    private const MOTS_VIDES = 'le la l les un une du de des d au aux a ce cet cette moi mon ma mes notre nos son sa ses stp svp merci s il te vous plait donald donalde maintenant directement definitivement dans sur pour avec chez en et intitule intitulee nomme nommee appele appelee qui s appelle est prevu prevue';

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
     * Accord sur l'action montrée au message précédent. Un type cité doit être
     * celui de l'élément, et « oui, supprime les trois » ne vaut que si trois
     * éléments ont été montrés.
     *
     * @param  'supprimer'|'valider'  $action
     * @param  list<string>  $noms  Noms courants du type montré
     * @param  array{type: int, total: int}  $nombres  Éléments montrés, de ce type et en tout
     * @param  bool  $verbeExige  Vrai quand un simple « oui » pourrait répondre à autre chose
     */
    public function confirmeAction(string $action, array $noms, array $nombres, bool $verbeExige = false): bool
    {
        $texte = self::normaliser($this->texte);
        $noms = array_map(self::normaliser(...), $noms);
        $types = implode('|', array_merge(...array_map(fn (string $n): array => [$n.'s', $n], $noms)));
        $typeCite = preg_match('/\b(?:'.$types.')\b/', $texte) === 1;

        if (preg_match_all('/\b(?:'.implode('|', array_keys(self::NOMBRES)).')\b/', $texte, $cites) > 0
            && array_unique(array_map(fn (string $n): int => self::NOMBRES[$n], $cites[0])) !== [$nombres[$typeCite ? 'type' : 'total']]) {
            return false;
        }
        if ($verbeExige && preg_match('/\b(?:'.self::VERBES_ACTION[$action].')\b/', $texte) !== 1) {
            return false;
        }

        return $this->confirme('(?:'.self::VERBES_ACTION[$action].')', implode('|', array_keys(self::NOMBRES)).'|tous|toutes|tout|'.$types);
    }

    /**
     * Le message parle-t-il de supprimer (ou de valider), même sans désigner quoi ?
     *
     * @param  'supprimer'|'valider'  $action
     */
    public function evoque(string $action): bool
    {
        $racines = $action === 'supprimer'
            ? 'supprim|suppression|effac|retir|enlev|annul|vire|vide|nettoy|menage|debarrass|oubli|jette|doublon'
            : 'valid|confirm';

        return preg_match('/\b(?:'.$racines.')/', self::normaliser($this->texte)) === 1;
    }

    /**
     * Le message contient-il un mot commençant par l'une de ces racines (sans accents) ?
     */
    public function parleDe(string ...$racines): bool
    {
        return preg_match('/\b(?:'.implode('|', $racines).')/', self::normaliser($this->texte)) === 1;
    }

    /**
     * Le message retient, nie ou remet à plus tard : à ne pas prendre pour un ordre d'agir tout de suite.
     */
    public function hesite(): bool
    {
        return preg_match('/\b(?:non|ne|n|pas|jamais|attends|attendez|attendre|stop|plus tard)\b/', self::normaliser($this->texte)) === 1;
    }

    /**
     * Ordre direct qui désigne un seul élément : « Supprime le contact Koné ».
     * Le verbe est suivi du type (ou du titre entier) et chaque mot utile se
     * retrouve dans la cible et dans elle seule. Tout le message doit être fait
     * d'ordres : au moindre signe d'un texte rapporté, on redemande.
     *
     * @param  'supprimer'|'valider'  $action
     * @param  list<string>  $noms  Noms courants du type visé (« contact », « rendez-vous »…)
     * @param  callable(): iterable<string>  $candidats  Repères de tous les éléments du même type, par identité
     */
    public function ordonne(string $action, array $noms, string $cible, string $titre, callable $candidats): bool
    {
        if (mb_strlen($this->texte) > 300 || preg_match('/[\n>]|:\s|^\s*["«“]/u', trim($this->texte)) === 1
            || preg_match(self::RETENUE, str_replace('tout de suite', 'maintenant', self::normaliser($this->texte))) === 1) {
            return false;
        }

        $noms = array_map(self::normaliser(...), $noms);
        usort($noms, fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $ordres = [];
        foreach (preg_split('/(?<=[?!.;])\s+|[,;]+|\s+(?:et|puis|mais|ensuite)\s+/iu', $this->texte, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $phrase) {
            $texte = self::canoniser($phrase);
            if (preg_match(self::COURTOISIE, $texte) === 1) {
                continue;
            }
            $demandePolie = preg_match('/\b(?:peux tu|tu peux|pouvez vous|vous pouvez)\b/', $texte) === 1;
            if (preg_match('/^'.self::AMORCE.self::COMMANDES.'\b/', $texte) !== 1 || (str_contains($phrase, '?') && ! $demandePolie)) {
                return false;
            }
            if (($mots = $this->motsDeLOrdre($action, $texte, $noms, self::canoniser($titre))) !== null) {
                $ordres[] = $mots;
            }
        }

        foreach ($ordres as $mots) {
            $trouves = [];
            foreach ($candidats() as $identite => $reperes) {
                if (array_diff($mots, explode(' ', self::canoniser($reperes))) === []) {
                    $trouves[(string) $identite] = true;
                }
            }
            if (count($trouves) === 1 && isset($trouves[$cible])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Texte normalisé où un montant et une heure ne font qu'un mot :
     * « 25 000 » devient « 25000 », « 08 h 00 » et « 8 heures » deviennent « 8h ».
     */
    private static function canoniser(string $texte): string
    {
        $texte = str_replace('tout de suite', 'maintenant', self::normaliser($texte));
        $texte = (string) preg_replace_callback('/\b\d{1,3}(?: \d{3})+\b/', fn (array $m): string => str_replace(' ', '', $m[0]), $texte);

        return (string) preg_replace_callback(
            '/\b0?(\d{1,2}) ?(?:heures?|h) ?(\d{2})?\b/',
            fn (array $m): string => $m[1].'h'.(in_array($m[2] ?? '', ['', '00'], true) ? '' : $m[2]),
            $texte,
        );
    }

    /**
     * Mots qui désignent la cible dans un ordre, ou null si la phrase n'en est pas un.
     *
     * @param  list<string>  $noms
     * @return ?list<string>
     */
    private function motsDeLOrdre(string $action, string $texte, array $noms, string $titre): ?array
    {
        $debut = '/^'.self::AMORCE.'(?:'.self::VERBES_ACTION[$action].')(?: moi| definitivement| directement| maintenant)*';
        $suite = null;
        // Le type vient juste après le verbe : « retire Koné de la tâche » ou « supprime le numéro du contact » visent autre chose.
        if (preg_match($debut.'(?: le| la| l| un| une| ce| cet| cette| mon| ma| notre)? (?:'.implode('|', $noms).')\b(.*)$/', $texte, $morceaux) === 1) {
            $suite = $morceaux[1];
        } elseif ($titre !== '' && preg_match($debut.'(?: le| la| l)? '.preg_quote($titre, '/').'((?: stp| svp| merci| maintenant| s il te plait| s il vous plait)*)$/', $texte, $morceaux) === 1) {
            $suite = $titre;
        }
        if ($suite === null) {
            return null;
        }

        // Un nombre court peut être un jour, une heure ou un début de montant : il doit être accompagné du mois ou faire partie du titre.
        preg_match_all('/\b(\d{1,2})\b(?! (?:'.self::MOIS.')\b)/', $suite, $seuls);
        if (array_diff($seuls[1], explode(' ', $titre)) !== []) {
            return null;
        }
        // Le type peut se répéter : « la fiche client SOTRA ».
        $suite = ' '.trim($suite).' ';
        foreach ($noms as $nom) {
            $suite = str_replace(" {$nom} ", ' ', $suite);
        }
        $mots = array_values(array_diff(array_filter(explode(' ', $suite), fn (string $m): bool => $m !== ''), explode(' ', self::MOTS_VIDES)));

        return $mots !== [] ? $mots : null;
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
     * La personne demande elle-même que ce soit aussi dans l'outil du cabinet.
     */
    public function citeTaskFlow(): bool
    {
        return preg_match('/\b(?:task ?flow|tache ?flux|taches? flux|(?:des|les) deux cotes)\b/', self::normaliser($this->texte)) === 1;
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

    private function confirme(string $verbes, string $mots = 'message|sms|texto|whatsapp|tache'): bool
    {
        if (preg_match('/^\s*(?:👍|✅|👌)\s*$/u', $this->texte) === 1) {
            return true;
        }

        // Une question n'est jamais un accord.
        if (str_contains($this->texte, '?')) {
            return false;
        }

        $accord = 'oui|ok|okay|d accord|vas y|allez y|allez|c est (?:bon|ok|parfait)|parfait|tres bien|bien sur|go|je valide|valide|validez|je confirme|confirme|'.$verbes;
        $liaison = 'donald|donalde|merci|stp|svp|s il te plait|s il vous plait|le|la|les|lui|leur|ce|ca|cela|'.$mots.'|maintenant|tout de suite|directement|donc|alors|tel quel|comme ca|tu peux|vous pouvez';

        // Tout le message doit être un accord : « ok, lis mes mails » n'en est pas un.
        return preg_match('/^(?:(?:'.$liaison.') )*(?:'.$accord.')(?: (?:'.$accord.'|'.$liaison.'))*$/', self::normaliser($this->texte)) === 1;
    }
}
