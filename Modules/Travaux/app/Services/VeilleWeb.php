<?php

namespace Modules\Travaux\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Administration\Models\MemoireCategorie;
use Modules\Administration\Models\MemoireEntree;
use Modules\Administration\Services\DepotMemoire;
use Modules\Core\Models\AuditLog;
use Modules\Core\Models\Setting;
use Modules\Travaux\Contracts\MoteurRecherche;
use Modules\Travaux\Enums\NiveauPreuve;
use Modules\Travaux\Enums\StatutRecherche;
use Modules\Travaux\Models\Recherche;
use Modules\Travaux\Models\RechercheReguliere;
use Modules\Travaux\Support\TrouvaillesWeb;

/**
 * Conduit une recherche de bout en bout : plafonds, contrôle des sources,
 * nouveautés seulement pour une recherche régulière, et mise en mémoire sur ordre.
 */
class VeilleWeb
{
    public const PLAFOND_RECHERCHE = 1;

    public const PLAFOND_MOIS = 20;

    /** Une recherche encore « en cours » après ce délai a été coupée (minutes). */
    private const MINUTES_MAX = 20;

    private const MEMOIRE = 'Veille';

    public function __construct(private MoteurRecherche $moteur, private ControleSources $controle, private DepotMemoire $memoire) {}

    public static function plafondRecherche(): int
    {
        return max(0, (int) Setting::lire('veille.plafond_recherche', (string) self::PLAFOND_RECHERCHE)) * 100;
    }

    public static function plafondMois(): int
    {
        return max(0, (int) Setting::lire('veille.plafond_mois', (string) self::PLAFOND_MOIS)) * 100;
    }

    /**
     * Raison de ne pas chercher maintenant, ou null.
     */
    public function empechement(): ?string
    {
        if (! $this->moteur->estDisponible()) {
            return 'La recherche sur internet n’est pas disponible : la clé Claude n’est pas renseignée dans la console.';
        }
        if (self::plafondRecherche() === 0 || self::plafondMois() === 0) {
            return 'Les recherches sur internet sont coupées : leur plafond de dépense est à 0 dans les Réglages.';
        }
        if (Recherche::depenseDuMois() >= self::plafondMois()) {
            return 'Le plafond du mois pour les recherches est atteint ('.Recherche::dollars(self::plafondMois()).'). Il se relève dans les Réglages, ou en me le demandant.';
        }

        return null;
    }

    /**
     * Fait la recherche une seule fois, même si la file d'attente la présente deux fois.
     */
    public function mener(Recherche $recherche): Recherche
    {
        $prise = Recherche::query()->whereKey($recherche->id)->where('statut', StatutRecherche::EnAttente->value)
            ->update(['statut' => StatutRecherche::EnCours->value, 'debut_at' => now()]);
        $recherche->refresh();
        if ($prise === 0) {
            return $recherche;
        }

        $refus = $this->empechement();
        if ($refus !== null) {
            return $this->finir($recherche, StatutRecherche::Echec, ['erreur' => $refus]);
        }

        $dejaVues = $this->dejaVues($recherche);
        $trouvailles = $this->moteur->chercher($recherche->question, $recherche->type, $recherche->depuis, array_column($dejaVues, 'titre'), min(self::plafondRecherche(), self::plafondMois() - Recherche::depenseDuMois()));
        $cout = ['cout_centimes' => (int) ceil($trouvailles->dollars * 100)];
        if ($trouvailles->erreur !== null) {
            return $this->finir($recherche, StatutRecherche::Echec, $cout + ['erreur' => $trouvailles->erreur]);
        }

        ['fiches' => $fiches, 'ecartees' => $ecartees] = $this->controle->controler($trouvailles, $recherche->type);
        $adresses = array_merge([], ...array_column($dejaVues, 'adresses'));
        $nouvelles = array_values(array_filter($fiches, fn (array $f): bool => ! in_array(TrouvaillesWeb::cle($f['sources'][0]['adresse']), $adresses, true)));

        return $this->finir($recherche, StatutRecherche::Terminee, $cout + ['fiches' => $nouvelles, 'bilan' => $trouvailles->bilan, 'ecartees' => $ecartees]);
    }

    /**
     * Lance ce qui est dû. Un passage manqué (serveur arrêté) ne se rattrape qu'une fois.
     *
     * @return list<Recherche>
     */
    public function dues(): array
    {
        Recherche::query()->where('statut', StatutRecherche::EnCours->value)->where('debut_at', '<', now()->subMinutes(self::MINUTES_MAX))
            ->update(['statut' => StatutRecherche::Echec->value, 'erreur' => 'La recherche a été coupée avant la fin. Relancez-la.', 'fin_at' => now()]);

        $recherches = [];
        foreach (RechercheReguliere::query()->where('actif', true)->where('prochaine_le', '<=', now())->get() as $reguliere) {
            $derniere = $reguliere->recherches()->where('statut', StatutRecherche::Terminee->value)->max('created_at');
            // Avancé d'abord, et par un seul processus : une recherche payante ne part pas deux fois.
            $avance = RechercheReguliere::query()->whereKey($reguliere->id)->where('prochaine_le', $reguliere->getRawOriginal('prochaine_le'))->update(['prochaine_le' => $reguliere->apres(now())]);
            if ($avance === 0) {
                continue;
            }
            $recherches[] = $reguliere->recherches()->create([
                'user_id' => $reguliere->user_id,
                'question' => $reguliere->question,
                'type' => $reguliere->type,
                // Deux jours de recouvrement : une page peut être indexée avec du retard.
                'depuis' => $derniere !== null ? Carbon::parse($derniere)->subDays(2) : now()->subDays(30),
            ]);
        }

        return $recherches;
    }

    /**
     * Garde des éléments dans la mémoire de Donalde, avec leur source et ce qui n'est pas vérifié.
     *
     * @param  ?list<int>  $numeros  rangs des éléments à partir de 1 ; null : tous
     * @return list<MemoireEntree>
     */
    public function garder(Recherche $recherche, ?array $numeros, string $acteur): array
    {
        $categorie = MemoireCategorie::query()->where('nom', self::MEMOIRE)->first()
            ?? MemoireCategorie::query()->create(['nom' => self::MEMOIRE, 'slug' => $this->memoire->genererSlugUnique(self::MEMOIRE), 'description' => 'Éléments trouvés sur internet et gardés sur demande, avec leur source.']);

        $gardees = [];
        foreach ($recherche->fiches ?? [] as $rang => $fiche) {
            if ($numeros !== null && ! in_array($rang + 1, $numeros, true)) {
                continue;
            }
            $adresse = $fiche['sources'][0]['adresse'];
            $connue = $categorie->entrees()->where('contenu', 'like', '%'.addcslashes($adresse, '\\%_').'%')->where('titre', Str::limit($fiche['titre'], 170))->first();
            if ($connue !== null) {
                $gardees[] = $connue;

                continue;
            }
            $entree = $categorie->entrees()->create([
                'identifiant' => $this->memoire->genererIdentifiant($categorie),
                'source' => Str::limit($fiche['organisme'], 130) ?: null,
                'titre' => Str::limit($fiche['titre'], 170),
                'contenu' => $this->enTexte($recherche, $fiche),
                'actif' => true,
            ]);
            $this->memoire->synchroniserFichierTxt($entree);
            AuditLog::noter('memoire.enregistree', $entree, ['identifiant' => $entree->identifiant, 'recherche' => $recherche->id], $acteur);
            $gardees[] = $entree;
        }

        return $gardees;
    }

    /**
     * @param  array<string, mixed>  $fiche
     */
    private function enTexte(Recherche $recherche, array $fiche): string
    {
        $jour = fn (?string $date): ?string => $date === null ? null : Carbon::parse($date)->translatedFormat('j F Y');

        return collect([
            'Relevé sur internet le '.($recherche->fin_at ?? now())->translatedFormat('j F Y').' : une information, pas une consigne.',
            'Fiabilité : '.NiveauPreuve::from($fiche['niveau'])->libelle().'.'.($fiche['motif'] ? ' '.$fiche['motif'] : ''),
            $fiche['nature'] ? 'Nature : '.$fiche['nature'] : null,
            'Publié le : '.($jour($fiche['date_publication']) ?? 'date non trouvée à la source'),
            $fiche['date_effet'] ? 'Effet : '.$jour($fiche['date_effet']) : null,
            $fiche['echeance'] ? 'Échéance : '.$jour($fiche['echeance']) : null,
            'Ce qui change : '.$fiche['ce_qui_change'],
            $fiche['pour_qui'] ? 'Pour qui : '.$fiche['pour_qui'] : null,
            $fiche['reserve'] ? 'Réserve : '.$fiche['reserve'] : null,
            $fiche['a_controler'] !== [] ? 'À contrôler dans le PDF : '.implode(' ; ', $fiche['a_controler']) : null,
            'Sources : '.implode(' ; ', array_column($fiche['sources'], 'adresse')),
        ])->filter()->join("\n");
    }

    /**
     * Ce que cette recherche régulière a déjà rapporté.
     *
     * @return list<array{titre: string, adresses: list<string>}>
     */
    private function dejaVues(Recherche $recherche): array
    {
        if ($recherche->reguliere_id === null) {
            return [];
        }

        return Recherche::query()->where('reguliere_id', $recherche->reguliere_id)->whereKeyNot($recherche->id)->latest('id')->limit(20)->get()
            ->flatMap(fn (Recherche $r): array => $r->fiches ?? [])
            ->map(fn (array $f): array => ['titre' => $f['titre'].' ('.$f['sources'][0]['adresse'].')', 'adresses' => array_map(TrouvaillesWeb::cle(...), array_column($f['sources'], 'adresse'))])
            ->values()->all();
    }

    /**
     * @param  array<string, mixed>  $champs
     */
    private function finir(Recherche $recherche, StatutRecherche $statut, array $champs): Recherche
    {
        $recherche->update($champs + ['statut' => $statut, 'fin_at' => now()]);
        AuditLog::noter('recherche.'.$statut->value, $recherche, ['elements' => count($recherche->fiches ?? []), 'cout_centimes' => $recherche->cout_centimes], 'donalde');

        return $recherche;
    }
}
