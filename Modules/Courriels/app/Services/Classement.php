<?php

namespace Modules\Courriels\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Modules\Contacts\Models\Contact;
use Modules\Core\Models\AuditLog;
use Modules\Core\Models\Setting;
use Modules\Courriels\Enums\CategorieCourriel;
use Modules\Courriels\Enums\SuiviCourriel;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Models\RegleCourriel;
use Modules\Courriels\Support\Fournisseur;
use Modules\Tiers\Enums\TypeTiers;
use Modules\Tiers\Models\Tiers;

/**
 * Vérifie le classement proposé par la lecture. Trois règles, dans cet ordre :
 * la décision du propriétaire l'emporte ; un robot n'est jamais un client ni un
 * collègue ; un client est une fiche, un contact ou une adresse que le
 * propriétaire a confirmée, sinon il reste « à confirmer ».
 */
class Classement
{
    /** À augmenter quand les règles changent : les messages déjà classés sont revus une fois. */
    private const VERSION = 1;

    private const REGLAGE = 'courriels.classement_version';

    /** Adresses où chacun a la sienne : le domaine n'y désigne personne. */
    private const MESSAGERIES = '/^(gmail|googlemail|hotmail|outlook|live|msn|yahoo|ymail|icloud|me|mac|aol|orange|wanadoo|free|sfr|laposte|gmx|proton|protonmail|aviso|africaonline)\./';

    private const HUMAINES = [CategorieCourriel::Client, CategorieCourriel::AConfirmer, CategorieCourriel::Equipe, CategorieCourriel::Partenaire, CategorieCourriel::Personnel];

    /** @var ?Collection<string, CategorieCourriel> */
    private ?Collection $regles = null;

    /** @var ?array<string, true> adresses et domaines (« @… ») des clients connus */
    private ?array $clients = null;

    public function verifier(Courriel $courriel, CategorieCourriel $proposee): CategorieCourriel
    {
        $regle = $this->regle($courriel->expediteur_email);
        if ($regle !== null) {
            return $regle;
        }
        if (! in_array($proposee, self::HUMAINES, true)) {
            return $proposee;
        }

        $client = $this->estClientConnu($courriel);

        return match (true) {
            ! $client && self::estUnRobot($courriel) => CategorieCourriel::Automatique,
            in_array($proposee, [CategorieCourriel::Client, CategorieCourriel::AConfirmer], true) => $client ? CategorieCourriel::Client : CategorieCourriel::AConfirmer,
            default => $proposee,
        };
    }

    public function regle(string $adresse): ?CategorieCourriel
    {
        $this->regles ??= RegleCourriel::query()->get()->mapWithKeys(fn (RegleCourriel $r): array => [$r->cible => $r->categorie]);
        $adresse = mb_strtolower(trim($adresse));

        return $this->regles->get($adresse) ?? $this->regles->get('@'.self::domaine($adresse));
    }

    /**
     * Un message envoyé par un logiciel : personne ne l'a écrit.
     */
    public static function estUnRobot(Courriel $courriel): bool
    {
        return $courriel->automatique || self::estUneAdresseDeRobot($courriel->expediteur_email);
    }

    public static function estUneAdresseDeRobot(string $adresse): bool
    {
        return preg_match('/^([^@]*[._+-])?(no-?_?reply|do-?not-?reply|ne-?pas-?repondre|notifications?|notify|mailer-daemon|postmaster|alerts?|newsletters?|infolettre|bounces?|automated|robot)([._+-][^@]*)?@/i', $adresse) === 1;
    }

    private function estClientConnu(Courriel $courriel): bool
    {
        if ($this->clients === null) {
            $adresses = Tiers::query()->where('type', TypeTiers::Client->value)->whereNotNull('email')->pluck('email')
                ->merge(Contact::query()->where('relation', 'client')->whereNotNull('email')->pluck('email'));
            $this->clients = $adresses->map(fn (string $a): string => mb_strtolower(trim($a)))->filter()
                ->flatMap(fn (string $a): array => array_filter([$a, self::domainePropre($a) !== null ? '@'.self::domainePropre($a) : null]))
                ->mapWithKeys(fn (string $cle): array => [$cle => true])->all();
        }

        foreach (array_unique([$courriel->expediteur_email, $courriel->adresseDeReponse()]) as $adresse) {
            $adresse = mb_strtolower($adresse);
            $domaine = self::domainePropre($adresse);
            if (isset($this->clients[$adresse]) || ($domaine !== null && isset($this->clients['@'.$domaine]))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Domaine sans ses sous-domaines : « mail.exemple.com » et « exemple.com » sont la même maison.
     */
    public static function domaine(string $adresse): string
    {
        $morceaux = explode('.', Fournisseur::domaine($adresse));
        $garde = count($morceaux) > 2 && preg_match('/^(co|com|org|net|gouv|gov|ac|edu|go)$/', $morceaux[count($morceaux) - 2]) === 1 && strlen((string) end($morceaux)) === 2 ? 3 : 2;

        return implode('.', array_slice($morceaux, -$garde));
    }

    /**
     * Domaine d'une organisation, ou null chez une messagerie ouverte à tous.
     */
    public static function domainePropre(string $adresse): ?string
    {
        $domaine = self::domaine($adresse);

        return $domaine === '' || preg_match(self::MESSAGERIES, $domaine) === 1 ? null : $domaine;
    }

    /**
     * La correction doit-elle, sauf avis contraire, valoir pour tout le domaine ? Un robot change
     * d'adresse à chaque message, et un client écrit rarement seul.
     */
    public static function viseLeDomaine(string $adresse, CategorieCourriel $categorie): bool
    {
        $domaine = self::domainePropre($adresse);
        // Chez le propriétaire lui-même, une correction ne vise qu'une personne.
        if ($domaine === null || in_array($domaine, once(fn (): array => BoiteMailConfig::query()->pluck('identifiant')->map(self::domaine(...))->all()), true)) {
            return false;
        }

        return self::estUneAdresseDeRobot($adresse) || $categorie === CategorieCourriel::Client;
    }

    /**
     * Décision du propriétaire : elle vaut pour tous les messages de cette
     * adresse (ou de ce domaine), passés et à venir.
     *
     * @return int Nombre de messages reclassés
     */
    public function corriger(Courriel $courriel, CategorieCourriel $categorie, ?bool $toutLeDomaine = null): int
    {
        $adresse = mb_strtolower($courriel->expediteur_email);
        $domaine = self::domainePropre($adresse);
        $large = $domaine !== null && ($toutLeDomaine ?? self::viseLeDomaine($adresse, $categorie));
        $cible = $large ? '@'.$domaine : $adresse;

        if ($large) {
            // Une règle plus fine, plus ancienne, contredirait celle-ci.
            RegleCourriel::query()->where('cible', 'like', '%@%')->where('cible', '!=', $cible)->get()
                ->filter(fn (RegleCourriel $r): bool => self::domaine($r->cible) === $domaine)->each(fn (RegleCourriel $r) => $r->delete());
        }
        RegleCourriel::query()->updateOrCreate(['cible' => $cible], ['categorie' => $categorie]);
        $this->regles = null;

        $courriels = Courriel::query()
            ->when($large, fn ($q) => $q->where('expediteur_email', 'like', '%'.$domaine), fn ($q) => $q->where('expediteur_email', $courriel->expediteur_email))
            ->get()->filter(fn (Courriel $c): bool => ! $large || self::domaine($c->expediteur_email) === $domaine);
        foreach ($courriels as $concerne) {
            $this->ranger($concerne, $categorie, true);
        }
        AuditLog::noter('courriel.reclasse', $courriel, ['categorie' => $categorie->value, 'domaine' => $large, 'messages' => $courriels->count()]);

        return $courriels->count();
    }

    /**
     * Passe régulière : une fiche client créée depuis confirme ses messages, et
     * les anciens classements sont revus une fois quand les règles changent.
     */
    public function mettreAJour(): void
    {
        $this->clients = $this->regles = null;
        $tout = (int) Setting::lire(self::REGLAGE, 0) < self::VERSION;

        Courriel::query()->whereNotNull('analyse_le')
            ->whereIn('categorie', array_column($tout ? self::HUMAINES : [CategorieCourriel::AConfirmer], 'value'))
            ->select(['id', 'expediteur_email', 'repondre_a', 'automatique', 'categorie', 'suivi'])
            ->chunkById(300, function (Collection $lot): void {
                foreach ($lot as $courriel) {
                    $juste = $this->verifier($courriel, $courriel->categorie);
                    if ($juste !== $courriel->categorie) {
                        $this->ranger($courriel, $juste, false);
                    }
                }
            });

        if ($tout) {
            Setting::ecrire(self::REGLAGE, self::VERSION);
        }
    }

    /**
     * Un ancien envoi en nombre, sans document ni expéditeur officiel, se range
     * d'après son adresse : le faire lire coûterait sans rien apprendre.
     */
    public function sansLecture(Courriel $courriel): ?CategorieCourriel
    {
        if (! $courriel->ancien || ! $courriel->automatique || ! empty($courriel->pieces_jointes)
            || $this->estClientConnu($courriel)
            || Str::contains(Fournisseur::domaine($courriel->expediteur_email), (array) config('courriels.reprise.toujours_lire', []))) {
            return null;
        }

        return $this->regle($courriel->expediteur_email)
            ?? (self::estUneAdresseDeRobot($courriel->expediteur_email) ? CategorieCourriel::Automatique : CategorieCourriel::Infolettre);
    }

    /**
     * Nombre de clients, et non de messages : deux personnes d'une même entreprise comptent pour un.
     *
     * @param  iterable<string>  $adresses
     */
    public static function compter(iterable $adresses): int
    {
        return collect($adresses)->map(fn (string $a): string => self::domainePropre($a) ?? mb_strtolower($a))->unique()->count();
    }

    private function ranger(Courriel $courriel, CategorieCourriel $categorie, bool $corrige): void
    {
        $courriel->update([
            'categorie' => $categorie,
            ...($corrige ? ['categorie_corrigee' => true] : []),
            ...($categorie->estSansSuite() && $courriel->suivi === SuiviCourriel::ATraiter ? ['suivi' => SuiviCourriel::Aucun] : []),
        ]);
    }
}
