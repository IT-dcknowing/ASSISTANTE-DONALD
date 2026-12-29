<?php

namespace Modules\Documents\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Modules\Courriels\Enums\CategorieCourriel;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Support\Fournisseur;
use Modules\Documents\Enums\Espace;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\DossierDocuments;
use Modules\Documents\Support\Texte;
use Modules\Tiers\Enums\TypeTiers;
use Modules\Tiers\Models\Tiers;

/**
 * Choisit l'espace et le dossier d'un document, avec ce que l'application sait
 * déjà : fiches clients, adresse de l'expéditeur, classement du courriel, et
 * rangements faits à la main. Au moindre doute, le document va dans « À classer ».
 */
class Classeur
{
    private const DOMAINES_PUBLICS = ['gmail.com', 'googlemail.com', 'yahoo.fr', 'yahoo.com', 'ymail.com', 'icloud.com', 'me.com', 'aol.com', 'orange.fr', 'orange.ci', 'free.fr', 'sfr.fr', 'laposte.net', 'wanadoo.fr', 'aviso.ci', 'proton.me', 'protonmail.com', 'gmx.fr', 'gmx.com', 'mail.com'];

    /** Mots qui disent la forme d'une société, pas son nom. */
    private const FORMES = '/\b(?:sarl|sarlu|suarl|sas|sasu|sa|snc|gie|ets|etablissements?|entreprise|societe|groupe|cabinet|cote d ivoire|ci)\b/';

    /** @var array<string, array{0: string, 1: string}> nom affiché, mots qui le désignent */
    private const ORGANISMES = [
        'dgi' => ['DGI (impôts)', 'dgi|impots?|e impots'],
        'cnps' => ['CNPS', 'cnps|e cnps'],
        'fdfp' => ['FDFP', 'fdfp'],
        'cnam' => ['CNAM et CMU', 'cnam|ipscnam|cmu|ipsgouv'],
        'douanes' => ['Douanes', 'douanes?'],
        'travail' => ['Inspection du travail', 'inspection du travail'],
        'tribunal' => ['Tribunaux', 'tribunal|tribunaux|greffe'],
        'cepici' => ['CEPICI', 'cepici'],
        'mairie' => ['Mairies', 'mairie'],
        'ministere' => ['Ministères', 'ministere'],
    ];

    /** @var ?Collection<int, array{tiers: Tiers, noms: list<string>}> */
    private ?Collection $fiches = null;

    /** @var ?list<string> */
    private ?array $domainesInternes = null;

    /**
     * @return array{0: Espace, 1: ?DossierDocuments}
     */
    public function pourCourriel(Courriel $courriel, string $nom): array
    {
        if ($courriel->suspect || $courriel->categorie === CategorieCourriel::Indesirable) {
            return [Espace::AClasser, null];
        }

        $expediteur = $this->ficheDe($courriel->expediteur_email);
        if ($expediteur?->type === TypeTiers::Client) {
            return $this->chezLeTiers($expediteur);
        }
        if ($client = $this->clientCite($nom) ?? $this->clientCite((string) $courriel->sujet)) {
            return $this->chezLeTiers($client);
        }
        if ($expediteur !== null) {
            return $this->chezLeTiers($expediteur);
        }

        return $this->commeLaDerniereFois($courriel->expediteur_email) ?? $this->selonLeClassement($courriel);
    }

    /**
     * @param  list<string>  $textes  Du plus précis (nom du fichier) au plus large (discussion)
     * @return array{0: Espace, 1: ?DossierDocuments}
     */
    public function pourTextes(array $textes): array
    {
        foreach ($textes as $texte) {
            if ($client = $this->clientCite($texte)) {
                return $this->chezLeTiers($client);
            }
        }

        return [Espace::AClasser, null];
    }

    /**
     * Dossier de ce nom dans l'espace, créé s'il manque. Deux écritures du même nom donnent le même dossier.
     */
    public function dossier(Espace $espace, string $nom, ?string $cle = null, ?Tiers $tiers = null): DossierDocuments
    {
        $nom = Str::limit(trim((string) preg_replace('/[\p{C}<>]+/u', ' ', $nom)), 150, '') ?: 'Sans nom';
        $dossier = $cle === null ? null : DossierDocuments::query()->where('cle', $cle)->first();
        $dossier ??= DossierDocuments::query()->where('espace', $espace)->where('recherche', Texte::simplifier($nom))
            ->when($tiers, fn ($q) => $q->where(fn ($q) => $q->whereNull('tiers_id')->orWhere('tiers_id', $tiers->id)))->first();

        if ($dossier === null) {
            return DossierDocuments::query()->create(['espace' => $espace, 'nom' => $nom, 'cle' => $cle, 'tiers_id' => $tiers?->id]);
        }
        if ($tiers !== null && ($dossier->tiers_id !== $tiers->id || $dossier->espace !== $espace)) {
            $dossier->update(['tiers_id' => $tiers->id, 'nom' => $nom, 'espace' => $espace, 'cle' => $cle ?? $dossier->cle]);
        }

        return $dossier;
    }

    /**
     * @return array{0: Espace, 1: DossierDocuments}
     */
    private function chezLeTiers(Tiers $tiers): array
    {
        $espace = Espace::duTiers($tiers->type);

        return [$espace, $this->dossier($espace, $tiers->raison_sociale, 'tiers:'.$tiers->id, $tiers)];
    }

    /**
     * Un document de cet expéditeur a été déplacé à la main : les suivants vont au même endroit.
     * Pas pour l'équipe, qui écrit au sujet de tous les clients.
     *
     * @return ?array{0: Espace, 1: ?DossierDocuments}
     */
    private function commeLaDerniereFois(string $email): ?array
    {
        if ($this->estInterne($email)) {
            return null;
        }
        $precedent = Document::query()->with('dossier')->where('auteur_email', mb_strtolower($email))->where('range_a_la_main', true)->latest('updated_at')->first();

        return $precedent === null || $precedent->espace === Espace::AClasser ? null : [$precedent->espace, $precedent->dossier];
    }

    /**
     * @return array{0: Espace, 1: ?DossierDocuments}
     */
    private function selonLeClassement(Courriel $courriel): array
    {
        $espace = Espace::duCourriel($courriel->categorie);
        if ($espace === Espace::Administrations) {
            $texte = Texte::simplifier($courriel->expediteur_email.' '.$courriel->expediteur_nom.' '.$courriel->sujet);
            foreach (self::ORGANISMES as $cle => [$nom, $mots]) {
                if (preg_match('/\b(?:'.$mots.')\b/', $texte) === 1) {
                    return [$espace, $this->dossier($espace, $nom, 'organisme:'.$cle)];
                }
            }

            return [$espace, null];
        }
        if ($espace !== Espace::Clients) {
            return [$espace, null];
        }

        // Classé « client » sans fiche dans l'application : un dossier à son nom, relié à sa fiche dès qu'elle existe.
        if ($courriel->automatique || ! $courriel->accepteUneReponse() || $this->estInterne($courriel->expediteur_email)) {
            return [Espace::AClasser, null];
        }
        $domaine = Fournisseur::domaine($courriel->expediteur_email);

        return [$espace, $this->estPublic($domaine)
            ? $this->dossier($espace, $courriel->expediteur(), 'email:'.mb_strtolower($courriel->expediteur_email))
            : $this->dossier($espace, self::nomDuDomaine($domaine), 'domaine:'.$domaine)];
    }

    private function ficheDe(string $email): ?Tiers
    {
        $domaine = Fournisseur::domaine($email);
        $parAdresse = $this->fiches()->first(fn (array $f): bool => filled($f['tiers']->email) && Fournisseur::memeAdresse($f['tiers']->email, $email));
        if ($parAdresse !== null || $domaine === '' || $this->estPublic($domaine) || $this->estInterne($email)) {
            return $parAdresse['tiers'] ?? null;
        }

        return $this->fiches()->first(fn (array $f): bool => Fournisseur::domaine((string) $f['tiers']->email) === $domaine
            || preg_match('#^(?:https?://)?(?:www\.)?'.preg_quote($domaine, '#').'(?:/|$)#i', (string) $f['tiers']->site_web) === 1)['tiers'] ?? null;
    }

    /**
     * Le seul client dont le nom ou le sigle est écrit dans ce texte ; null s'il y en a plusieurs ou aucun.
     */
    private function clientCite(string $texte): ?Tiers
    {
        $texte = ' '.Texte::simplifier($texte).' ';
        $cites = $this->fiches()->filter(fn (array $f): bool => $f['tiers']->type === TypeTiers::Client
            && array_filter($f['noms'], fn (string $nom): bool => str_contains($texte, " {$nom} ")) !== []);

        return $cites->count() === 1 ? $cites->first()['tiers'] : null;
    }

    /**
     * @return Collection<int, array{tiers: Tiers, noms: list<string>}>
     */
    private function fiches(): Collection
    {
        return $this->fiches ??= Tiers::query()->where('actif', true)->get(['id', 'type', 'raison_sociale', 'sigle', 'email', 'site_web'])
            ->map(fn (Tiers $t): array => ['tiers' => $t, 'noms' => array_values(array_unique(array_filter(
                [self::nomCourt($t->raison_sociale), Texte::simplifier($t->sigle)],
                fn (string $nom): bool => strlen($nom) >= 3,
            )))]);
    }

    private static function nomCourt(string $raisonSociale): string
    {
        $entier = Texte::simplifier($raisonSociale);
        $court = trim((string) preg_replace('/\s+/', ' ', (string) preg_replace(self::FORMES, ' ', $entier)));

        return strlen($court) >= 3 ? $court : $entier;
    }

    /** « l2isa.ci » donne « L2ISA », « orange-bank.com » donne « Orange bank ». */
    private static function nomDuDomaine(string $domaine): string
    {
        $parties = explode('.', $domaine);
        $suffixe = in_array($parties[count($parties) - 2] ?? '', ['co', 'com', 'gouv', 'org', 'net'], true) ? 3 : 2;
        $nom = $parties[max(0, count($parties) - $suffixe)];

        return strlen($nom) <= 6 ? mb_strtoupper($nom) : ucfirst(str_replace(['-', '_'], ' ', $nom));
    }

    private function estPublic(string $domaine): bool
    {
        return in_array($domaine, self::DOMAINES_PUBLICS, true) || Fournisseur::estMicrosoftPersonnel('x@'.$domaine);
    }

    private function estInterne(string $email): bool
    {
        $this->domainesInternes ??= BoiteMailConfig::query()->pluck('identifiant')->push((string) config('courriels.imap.identifiant'))
            ->map(fn (string $a): string => Fournisseur::domaine($a))->filter()->reject(fn (string $d): bool => $this->estPublic($d))->unique()->values()->all();

        return in_array(Fournisseur::domaine($email), $this->domainesInternes, true);
    }
}
