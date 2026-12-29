<?php

namespace Modules\Courriels\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Contacts\Models\Contact;
use Modules\Core\Enums\Pole;
use Modules\Courriels\Contracts\Resumeur;
use Modules\Courriels\Enums\AttenduCourriel;
use Modules\Courriels\Enums\CategorieCourriel;
use Modules\Courriels\Enums\SignalCourriel;
use Modules\Courriels\Enums\SuiviCourriel;
use Modules\Courriels\Enums\TypeProposition;
use Modules\Courriels\Enums\UrgenceCourriel;
use Modules\Courriels\Exceptions\MoteurInjoignable;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Support\DocumentJoint;
use Modules\Tiers\Models\Tiers;
use Throwable;

/**
 * Fait lire chaque nouveau courriel une seule fois par Claude (les anciens, par
 * groupes et sans explication : le propriétaire veut un seul résumé), puis range le
 * résultat après l'avoir revérifié : classement, demande, échéance, signal,
 * propositions. Rien d'autre n'est exécuté : une proposition attend la
 * décision du propriétaire.
 */
class Tri
{
    /** Messages lus par Claude à chaque passage. */
    public const PAR_PASSAGE = 20;

    /** Nombre de réponses inexploitables avant de renoncer à analyser un message. */
    public const ESSAIS_MAX = 3;

    /** Pannes d'affilée du moteur avant d'arrêter le passage. */
    private const PANNES_MAX = 2;

    private const PROPOSITIONS_MAX = 3;

    /** Anciens messages lus en un seul appel. */
    public const PAR_GROUPE = 30;

    /** Une nouvelle lecture groupée ne commence pas au-delà de ce temps dans un passage. */
    private const SECONDES_ANCIENS = 240;

    public function __construct(private Resumeur $resumeur, private Documents $documents, private Classement $classement) {}

    /**
     * Analyse les courriels récents qui ne l'ont pas encore été, du plus récent
     * au plus ancien, dans la limite du jour.
     *
     * @return int Nombre de courriels analysés
     */
    public function trierEnAttente(int $limite = self::PAR_PASSAGE): int
    {
        if (! $this->resumeur->estDisponible()) {
            return 0;
        }

        $reste = (int) config('courriels.analyse.maximum_par_jour', 150) - Courriel::query()->where('analyse_le', '>=', today())->where('ancien', false)->count();

        return $this->analyser(Courriel::query()
            ->whereNull('analyse_le')
            ->where('ancien', false)
            ->where('analyse_essais', '<', self::ESSAIS_MAX)
            ->recusDepuis((int) config('courriels.analyse.jours', 7))
            ->latest('recu_le')
            ->limit(max(0, min($limite, $reste)))
            ->get());
    }

    /**
     * Fait lire les anciens messages par groupes, sans leurs documents : assez pour
     * les classer, retrouver ce qui attend et en tirer un seul résumé
     * ({@see AnciensCourriels}). Chacun s'explique ensuite à la demande.
     *
     * @param  bool  $tousLa  faux : la relecture des boîtes continue, on attend un groupe complet
     * @return int Nombre de courriels lus
     */
    public function lireAnciens(bool $tousLa = true): int
    {
        $verrou = Cache::lock('courriels-anciens', 900);
        if (! $this->resumeur->estDisponible() || ! $verrou->get()) {
            return 0;
        }

        try {
            foreach (Reprise::aLire()->where('automatique', true)->latest('recu_le')->limit(300)->get() as $courriel) {
                if (($categorie = $this->classement->sansLecture($courriel)) !== null) {
                    $courriel->update(['categorie' => $categorie, 'analyse_le' => now()]);
                }
            }

            $lus = 0;
            $debut = microtime(true);
            while (($reste = min(self::PAR_GROUPE, Reprise::resteALireAujourdhui())) > 0 && microtime(true) - $debut < self::SECONDES_ANCIENS) {
                $groupe = Reprise::aLire()->latest('recu_le')->latest('id')->limit($reste)->get();
                if ($groupe->isEmpty() || (! $tousLa && $groupe->count() < self::PAR_GROUPE)) {
                    break;
                }
                $lus += $this->lireGroupe($groupe);
            }

            return $lus;
        } catch (MoteurInjoignable) {
            // Le passage suivant reprendra au même endroit.
            return $lus;
        } finally {
            $verrou->release();
        }
    }

    /**
     * Un groupe sans réponse exploitable est coupé en deux : un seul message
     * difficile ne doit pas priver les autres de lecture.
     *
     * @param  Collection<int, Courriel>  $groupe
     *
     * @throws MoteurInjoignable
     */
    private function lireGroupe(Collection $groupe): int
    {
        $parNumero = $groupe->values()->mapWithKeys(fn (Courriel $c, int $i): array => [$i + 1 => $c]);
        $lignes = $this->resumeur->lireEnsemble($parNumero->map(fn (Courriel $c): array => [
            ...$this->pourLecture($c),
            'reperes' => $this->reperes($c),
        ])->all());

        if ($lignes === null && $groupe->count() > 1) {
            return $groupe->split(2)->sum(fn (Collection $moitie): int => $this->lireGroupe($moitie));
        }

        $lus = 0;
        foreach ($parNumero as $numero => $courriel) {
            $ligne = $lignes[$numero] ?? null;
            if ($ligne === null || $this->texte($ligne['resume'] ?? null, 400) === '') {
                $courriel->increment('analyse_essais');

                continue;
            }
            DB::transaction(fn () => $this->ranger($courriel, [...$ligne, 'resume' => $this->texte($ligne['resume'], 400), 'explication' => null, 'propositions' => []], []));
            $lus++;
        }

        return $lus;
    }

    /**
     * @param  Collection<int, Courriel>  $courriels
     */
    private function analyser(Collection $courriels): int
    {
        $analyses = 0;
        $pannes = 0;
        foreach ($courriels as $courriel) {
            try {
                $analyses += (int) $this->trier($courriel);
                $pannes = 0;
            } catch (MoteurInjoignable) {
                if (++$pannes >= self::PANNES_MAX) {
                    break;
                }
            }
        }

        return $analyses;
    }

    /**
     * @throws MoteurInjoignable
     */
    public function trier(Courriel $courriel): bool
    {
        if ($this->vientDeDonald($courriel)) {
            $courriel->update(['categorie' => CategorieCourriel::Automatique, 'analyse_le' => now()]);

            return false;
        }

        $verrou = Cache::lock("courriel-analyse-{$courriel->id}", 600);
        if (! $verrou->get()) {
            return false;
        }

        try {
            if ($courriel->fresh()?->analyse_le !== null) {
                return false;
            }

            $documents = $this->documentsDuJour($courriel);
            $analyse = $this->resumeur->analyser($this->pourLecture($courriel), $this->reperes($courriel), $documents);

            if ($analyse === null || blank($analyse['resume'] ?? null)) {
                $courriel->increment('analyse_essais');

                return false;
            }

            DB::transaction(fn () => $this->ranger($courriel, $analyse, $documents));

            return true;
        } finally {
            $verrou->release();
        }
    }

    /**
     * Relit un message déjà classé, avec ses documents, à la demande du
     * propriétaire : l'explication et l'échéance sont complétées, le suivi et
     * les propositions restent tels quels. Un ancien message, lu avec d'autres,
     * reçoit alors ses premières propositions.
     */
    public function relireAvecDocuments(Courriel $courriel): bool
    {
        $documents = $this->documents->pour($courriel);

        try {
            $analyse = $this->resumeur->analyser($this->pourLecture($courriel), $this->reperes($courriel), $documents);
        } catch (MoteurInjoignable) {
            return false;
        }
        if ($analyse === null || blank($analyse['resume'] ?? null)) {
            return false;
        }

        $jamaisExplique = $courriel->ancien && $courriel->explication === null;
        $courriel->update([
            ...$this->explication($analyse, $documents),
            'echeance_le' => $courriel->suivi === SuiviCourriel::ATraiter ? ($this->date($analyse['echeance'] ?? null)?->startOfDay() ?? $courriel->echeance_le) : $courriel->echeance_le,
            'suspect' => $courriel->suspect || ($analyse['suspect'] ?? false) === true,
        ]);
        if ($jamaisExplique && $courriel->suivi === SuiviCourriel::ATraiter && $courriel->propositions()->doesntExist()) {
            $this->proposerTout($courriel, $analyse);
        }

        return true;
    }

    /**
     * Au-delà du plafond du jour, le message est lu sans ses documents : ils
     * restent lisibles à la demande.
     *
     * @return list<DocumentJoint>
     */
    private function documentsDuJour(Courriel $courriel): array
    {
        $documents = $this->documents->pour($courriel);
        $reste = (int) config('courriels.documents.maximum_par_jour', 60)
            - ($documents === [] ? 0 : (int) Courriel::query()->where('analyse_le', '>=', today())->where('ancien', false)->sum('documents_lus'));

        foreach ($documents as $document) {
            if ($document->estLisible() && --$reste < 0) {
                $document->probleme = 'limite de lecture du jour atteinte';
            }
        }

        return $documents;
    }

    /**
     * @param  array<string, mixed>  $analyse
     * @param  list<DocumentJoint>  $documents
     * @return array<string, mixed>
     */
    private function explication(array $analyse, array $documents): array
    {
        $contenus = [];
        foreach (array_filter((array) ($analyse['documents'] ?? []), is_array(...)) as $lu) {
            $contenus[(int) ($lu['numero'] ?? 0)] = $this->texte($lu['contenu'] ?? null, 1500);
        }

        $numero = 0;
        $lignes = [];
        foreach ($documents as $document) {
            $lu = $document->estLisible();
            $lignes[] = [
                'nom' => $document->nom,
                'contenu' => $lu ? ($contenus[++$numero] ?? '') ?: null : null,
                'probleme' => $lu ? null : $document->probleme,
            ];
        }

        return [
            'resume' => $this->texte($analyse['resume'], 1500),
            'explication' => $this->texte($analyse['explication'] ?? null, 5000) ?: null,
            'documents' => $lignes === [] ? null : $lignes,
            'documents_lus' => $numero,
        ];
    }

    /**
     * Briefings et rapports que Donalde envoie dans la boîte du propriétaire
     * (« Donald · » : objet des messages envoyés avant le changement de nom).
     */
    private function vientDeDonald(Courriel $courriel): bool
    {
        return Str::startsWith((string) $courriel->sujet, ['Donalde · ', 'Donald · '])
            && strcasecmp($courriel->expediteur_email, (string) config('mail.from.address')) === 0;
    }

    /**
     * @return array{expediteur: string, adresse: string, repondre_a: ?string, destinataires: string, sujet: string, recu_le: string, corps: string, automatique: bool, pieces: list<string>}
     */
    private function pourLecture(Courriel $courriel): array
    {
        return [
            'expediteur' => $courriel->expediteur(),
            'adresse' => $courriel->expediteur_email,
            'repondre_a' => $courriel->repondre_a,
            'destinataires' => Str::limit((string) $courriel->destinataires, 500),
            'sujet' => (string) $courriel->sujet,
            'recu_le' => (string) $courriel->recu_le?->translatedFormat('l j F Y à H\hi'),
            'corps' => (string) ($courriel->corps ?: $courriel->extrait),
            'automatique' => $courriel->automatique,
            'pieces' => collect($courriel->pieces_jointes ?? [])->pluck('nom')->filter()->map(fn (mixed $nom): string => (string) $nom)->values()->all(),
        ];
    }

    /**
     * Ce que l'application sait de l'expéditeur : fiche, contact, classement corrigé à la main.
     *
     * @return list<string>
     */
    private function reperes(Courriel $courriel): array
    {
        $reperes = [];
        $adresses = array_unique([$courriel->expediteur_email, $courriel->adresseDeReponse()]);

        $tiers = Tiers::query()->whereIn('email', $adresses)->first();
        if ($tiers !== null) {
            $reperes[] = "Fiche {$tiers->type->value} de l'application : {$tiers->raison_sociale}.";
        }

        $contact = Contact::query()->whereIn('email', $adresses)->first();
        if ($contact !== null) {
            $reperes[] = "Contact de l'application : {$contact->nom} (".mb_strtolower(Contact::RELATIONS[$contact->relation] ?? $contact->relation).').';
        }

        $regle = $this->classement->regle($courriel->expediteur_email);
        if ($regle !== null) {
            $reperes[] = "Constant a décidé que cet expéditeur se classe dans « {$regle->value} » : garde cette catégorie.";
        } elseif (Classement::estUnRobot($courriel)) {
            $reperes[] = 'Adresse ou en-têtes d’un envoi automatique : ce n’est ni un client, ni un collaborateur, ni un partenaire.';
        }

        return $reperes;
    }

    /**
     * @param  array<string, mixed>  $analyse
     * @param  list<DocumentJoint>  $documents
     */
    private function ranger(Courriel $courriel, array $analyse, array $documents): void
    {
        $categorie = $this->classement->verifier($courriel, CategorieCourriel::tryFrom($this->texte($analyse['categorie'] ?? null, 30)) ?? CategorieCourriel::Automatique);
        $attendu = $categorie->estSansSuite() ? AttenduCourriel::Rien : (AttenduCourriel::tryFrom($this->texte($analyse['attendu'] ?? null, 20)) ?? AttenduCourriel::Rien);
        $signal = $categorie->estSansSuite() ? null : SignalCourriel::tryFrom($this->texte($analyse['signal'] ?? null, 20));
        $suspect = ($analyse['suspect'] ?? false) === true;
        $aSuivre = $attendu !== AttenduCourriel::Rien || $signal !== null;

        $courriel->update([
            ...$this->explication($analyse, $documents),
            'categorie' => $categorie,
            'urgence' => $signal !== null ? UrgenceCourriel::Haute : (UrgenceCourriel::tryFrom($this->texte($analyse['urgence'] ?? null, 10)) ?? UrgenceCourriel::Normale),
            'attendu' => $attendu,
            'action' => $aSuivre ? ($this->texte($analyse['action'] ?? null, 250) ?: null) : null,
            'echeance_le' => $aSuivre ? $this->date($analyse['echeance'] ?? null)?->startOfDay() : null,
            'signal' => $signal,
            'signal_extrait' => $signal !== null ? ($this->texte($analyse['signal_extrait'] ?? null, 280) ?: null) : null,
            'suspect' => $suspect,
            'suivi' => $aSuivre ? SuiviCourriel::ATraiter : SuiviCourriel::Aucun,
            'analyse_le' => now(),
        ]);

        if (! $categorie->estSansSuite()) {
            $this->proposerTout($courriel, $analyse);
        }
    }

    /**
     * @param  array<string, mixed>  $analyse
     */
    private function proposerTout(Courriel $courriel, array $analyse): void
    {
        $propositions = array_slice(array_filter((array) ($analyse['propositions'] ?? []), is_array(...)), 0, self::PROPOSITIONS_MAX);
        foreach ($propositions as $proposition) {
            $this->proposer($courriel, $proposition, $courriel->suspect);
        }
    }

    /**
     * @param  array<string, mixed>  $proposition
     */
    private function proposer(Courriel $courriel, array $proposition, bool $suspect): void
    {
        $type = TypeProposition::tryFrom($this->texte($proposition['type'] ?? null, 20));
        $titre = $this->texte($proposition['titre'] ?? null, 180);
        $texte = $this->texte($proposition['texte'] ?? null, 8000);
        $date = $this->date($proposition['date'] ?? null);

        $utile = match ($type) {
            TypeProposition::Tache => $titre !== '',
            TypeProposition::RendezVous => $titre !== '' && ! $suspect && $date?->isFuture() === true,
            // Jamais de réponse préparée à un message suspect ou à une adresse qui ne lit pas les réponses.
            TypeProposition::Reponse => $texte !== '' && ! $suspect && $courriel->accepteUneReponse(),
            null => false,
        };

        if (! $utile) {
            return;
        }

        $courriel->propositions()->create([
            'type' => $type,
            'titre' => $type === TypeProposition::Reponse ? 'Répondre à '.Str::limit($courriel->expediteur(), 150) : $titre,
            'pole' => Pole::tryFrom($this->texte($proposition['pole'] ?? null, 20)) ?? Pole::Cabinet,
            'date_le' => $type === TypeProposition::Reponse ? null : $date,
            'lieu' => $type === TypeProposition::RendezVous ? ($this->texte($proposition['lieu'] ?? null, 180) ?: null) : null,
            'texte' => $type === TypeProposition::Reponse ? $texte : null,
        ]);
    }

    private function texte(mixed $valeur, int $maximum): string
    {
        return is_string($valeur) ? mb_substr(trim($valeur), 0, $maximum) : '';
    }

    /**
     * Date plausible (de 2 mois en arrière à 2 ans en avant), sinon null.
     */
    private function date(mixed $valeur): ?Carbon
    {
        if (! is_string($valeur) || ! preg_match('/^\d{4}-\d{2}-\d{2}([T ]\d{2}:\d{2})?/', $valeur, $m)) {
            return null;
        }

        try {
            $date = Carbon::parse($m[0], config('app.timezone'));
        } catch (Throwable) {
            return null;
        }

        return $date->between(now()->subMonths(2), now()->addYears(2)) ? $date : null;
    }
}
