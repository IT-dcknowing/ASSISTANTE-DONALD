<?php

namespace Donalde\Suite;

use App\Http\Controllers\Api\DashboardApiController;
use App\Http\Controllers\Api\HubRapportsController;
use App\Modules\Admin\Modeles\BrouillonVente;
use App\Modules\Admin\Modeles\Client;
use App\Modules\Admin\Modeles\Entreprise;
use App\Modules\Admin\Modeles\PaiementAbonnement;
use App\Modules\Admin\Modeles\PointDeVente;
use App\Modules\Admin\Modeles\Vente;
use App\Modules\Authentification\Modeles\Utilisateur;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * SelFlow : entreprises, abonnements, ventes et clients. Donalde y prépare des
 * brouillons ; aucune fonction d'ici ne crée de facture ni ne parle à la DGI.
 */
class Selflow extends Acces
{
    private const A_REGLER = ['Crédit', 'Avance'];

    /** Codes de TVA de SelFlow pour une ligne libre (DuplicationPieceService). */
    private const CODES_TVA = [18 => 'TVA', 9 => 'TVAB', 0 => 'TVAD'];

    public function comptes(array $mots): array
    {
        $requete = fn (): Builder => Utilisateur::query()->with('entreprise')->whereIn('role', ['superadmin', 'admin', 'admin_secondaire']);
        $trouves = $mots === [] ? collect() : $this->chercherComptes($requete(), ['nom', 'prenom', 'email'], 'entreprise_id', $mots)->limit(50)->get();
        if ($trouves->isEmpty()) {
            $trouves = $requete()->where('role', 'superadmin')->limit(20)->get();
        }

        return $trouves->filter(fn (Utilisateur $u): bool => $this->motifDeRefus($u) === null)
            ->map(fn (Utilisateur $u): array => $this->identite($u) + ['company' => $u->entreprise?->nom])->values()->all();
    }

    protected function chercherCompte(int $id): ?Authenticatable
    {
        return Utilisateur::query()->find($id);
    }

    protected function motifDeRefus(Authenticatable $compte): ?string
    {
        return match (true) {
            ($compte->statut ?? 'actif') !== 'actif' => 'Ce compte SelFlow n’est pas actif.',
            ! in_array($compte->role, ['superadmin', 'admin', 'admin_secondaire'], true) => 'Ce compte SelFlow n’est pas administrateur : reliez un compte administrateur ou super administrateur.',
            $compte->role !== 'superadmin' && ($compte->entreprise === null || $compte->entreprise->estEnCorbeille() || in_array($compte->entreprise->statut, ['bloque', 'en_attente'], true)) => 'L’entreprise de ce compte SelFlow n’est pas en service.',
            default => null,
        };
    }

    protected function identite(Authenticatable $compte): array
    {
        return [
            'id' => $compte->id,
            'name' => trim("{$compte->prenom} {$compte->nom}"),
            'role' => ['superadmin' => 'Super administrateur', 'admin' => 'Administrateur', 'admin_secondaire' => 'Administrateur secondaire'][$compte->role] ?? (string) $compte->role,
        ];
    }

    protected function perimetre(): ?array
    {
        return $this->compte->role === 'superadmin' ? null : [(int) $this->compte->entreprise_id];
    }

    protected function entrepriseDuCompte(): int
    {
        return (int) $this->compte->entreprise_id;
    }

    protected function requeteEntreprises(): Builder
    {
        return Entreprise::query()->whereNull('corbeille_le')->where('nom', 'not like', '[PENDING_ONBOARDING]%');
    }

    protected function nomEntreprise(): string
    {
        return 'nom';
    }

    public function ensemble(array $donnees): array
    {
        $aujourdhui = today();
        $entreprises = $this->suivies();
        $ids = (clone $entreprises)->select('id');
        $duMois = Vente::query()->whereIn('point_de_vente_id', PointDeVente::query()->whereIn('entreprise_id', $ids)->select('id'))
            ->where('etape', 'Facture')->where(fn (Builder $r) => $r->whereNull('type_facture')->orWhere('type_facture', '!=', 'avoir'))
            ->whereBetween('date_vente', [$aujourdhui->copy()->startOfMonth(), $aujourdhui->copy()->endOfMonth()]);

        return ['data' => [
            'entreprises' => (clone $entreprises)->count(),
            'nouvelles_ce_mois' => (clone $entreprises)->where('created_at', '>=', $aujourdhui->copy()->startOfMonth())->count(),
            'par_statut' => (clone $entreprises)->selectRaw("COALESCE(statut, 'actif') as cle, COUNT(*) as nb")->groupBy('cle')->pluck('nb', 'cle')->all(),
            'par_offre' => (clone $entreprises)->selectRaw("COALESCE(plan_abonnement, 'aucune') as cle, COUNT(*) as nb")->groupBy('cle')->pluck('nb', 'cle')->all(),
            'par_etat_abonnement' => (clone $entreprises)->selectRaw("COALESCE(abonnement_statut, 'non renseigné') as cle, COUNT(*) as nb")->groupBy('cle')->pluck('nb', 'cle')->all(),
            'abonnements_echus' => (clone $entreprises)->where('abonnement_expire_le', '<', $aujourdhui)->count(),
            'echeances_30_jours' => (clone $entreprises)->whereBetween('abonnement_expire_le', [$aujourdhui, $aujourdhui->copy()->addDays(30)->endOfDay()])->count(),
            'sans_echeance' => (clone $entreprises)->whereNull('abonnement_expire_le')->count(),
            'paiements_a_verifier' => PaiementAbonnement::query()->whereIn('entreprise_id', $ids)->whereIn('statut', PaiementAbonnement::A_TRAITER)->count(),
            'utilisateurs' => Utilisateur::query()->whereIn('entreprise_id', $ids)->count(),
            'points_de_vente' => PointDeVente::query()->whereIn('entreprise_id', $ids)->count(),
            'entreprises_qui_ont_facture_ce_mois' => PointDeVente::query()->whereIn('entreprise_id', $ids)->whereIn('id', (clone $duMois)->select('point_de_vente_id'))->distinct()->count('entreprise_id'),
            'factures_du_mois' => (clone $duMois)->count(),
            'total_ttc_facture_ce_mois' => (float) (clone $duMois)->sum('montant_ttc'),
        ], 'portee' => $this->portee()];
    }

    public function entreprises(array $donnees): array
    {
        $d = $this->valider($donnees, ['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer']]);

        return $this->paginer($this->rechercher($this->suivies(), ['nom'], $d['q'] ?? null)->orderBy('nom'), $d, fn (Entreprise $e): array => $this->resumeEntreprise($e)) + ['portee' => $this->portee()];
    }

    public function entreprise(string $id, array $donnees): array
    {
        $e = $this->suivies()->findOrFail((int) $id);
        $sites = PointDeVente::query()->where('entreprise_id', $e->id);
        if (! $this->visibles()->whereKey($e->id)->exists()) {
            // Entreprise d'un autre client : de quoi suivre son abonnement, rien de plus.
            return ['data' => $this->resumeEntreprise($e) + [
                'points_de_vente' => $sites->count(),
                'utilisateurs' => Utilisateur::query()->where('entreprise_id', $e->id)->count(),
            ], 'portee' => 'suivi seulement : le compte relié n’ouvre pas cette entreprise'];
        }

        return ['data' => $this->resumeEntreprise($e) + [
            'responsable' => trim("{$e->gerant_prenom} {$e->gerant_nom}") ?: null,
            'telephone' => $e->telephone,
            'email' => $e->email,
            'adresse' => $e->adresse,
            'regime_imposition' => $e->regime_imposition,
            'comptabilite_reliee' => (bool) $e->comptaflow_company_id,
            'points_de_vente' => (clone $sites)->orderBy('nom')->limit(50)->pluck('nom')->all(),
            'utilisateurs' => Utilisateur::query()->where('entreprise_id', $e->id)->count(),
            'clients' => Client::query()->where('entreprise_id', $e->id)->count(),
            'derniere_facture' => $this->jour($this->ventes($e->id)->where('etape', 'Facture')->max('date_vente')),
        ]];
    }

    public function abonnements(array $donnees): array
    {
        $d = $this->valider($donnees, ['state' => ['nullable', 'in:expired,soon,active,to_pay'], 'q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer']]);
        $aujourdhui = today();
        $requete = $this->rechercher($this->suivies(), ['nom'], $d['q'] ?? null);
        match ($d['state'] ?? null) {
            'expired' => $requete->where('abonnement_expire_le', '<', $aujourdhui),
            'soon' => $requete->whereBetween('abonnement_expire_le', [$aujourdhui, $aujourdhui->copy()->addDays(30)->endOfDay()]),
            'active' => $requete->where('abonnement_statut', 'actif')->where(fn (Builder $r) => $r->whereNull('abonnement_expire_le')->orWhere('abonnement_expire_le', '>=', $aujourdhui)),
            'to_pay' => $requete->where('abonnement_statut', 'a_regler'),
            default => null,
        };

        return $this->paginer($requete->orderByRaw('abonnement_expire_le IS NULL, abonnement_expire_le')->orderBy('nom'), $d, function (Entreprise $e): array {
            $paiement = PaiementAbonnement::query()->where('entreprise_id', $e->id)->latest()->first();

            return $this->resumeEntreprise($e) + ['dernier_paiement' => $paiement === null ? null : [
                'montant' => (float) $paiement->montant, 'etat' => $paiement->libelleStatut(), 'declare_le' => $this->jour($paiement->created_at),
            ]];
        });
    }

    public function chiffres(array $donnees): array
    {
        return $this->lire($this->appeler([DashboardApiController::class, 'getKpis'], 'GET', $this->periode($donnees)));
    }

    public function rapport(array $donnees): array
    {
        $rapport = (string) ($donnees['report'] ?? '');
        if (! in_array($rapport, ['analyse-activite', 'factures-vente', 'factures-achat', 'resultat-par-site'], true)) {
            throw new Refus('report doit valoir analyse-activite, factures-vente, factures-achat ou resultat-par-site.');
        }
        unset($donnees['report']);

        return $this->lire($this->appeler([HubRapportsController::class, 'show'], 'GET', $this->periode($donnees), $rapport));
    }

    public function factures(array $donnees): array
    {
        $entreprise = $this->entrepriseVisee($donnees);
        $d = $this->valider($donnees, $this->ciblage() + [
            'q' => ['nullable', 'string', 'max:100'], 'state' => ['nullable', 'in:unpaid'], 'page' => ['nullable', 'integer'],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $requete = $this->ventes($entreprise)->sansDoublonRecu()->where('etape', 'Facture')->with(['client', 'pointDeVente'])
            ->when($d['from'] ?? null, fn (Builder $r, string $j) => $r->where('date_vente', '>=', $j))
            ->when($d['to'] ?? null, fn (Builder $r, string $j) => $r->where('date_vente', '<=', $j.' 23:59:59'))
            ->when($d['state'] ?? null, fn (Builder $r) => $r->whereIn('statut', self::A_REGLER)->where(fn (Builder $t) => $t->whereNull('type_facture')->orWhere('type_facture', '!=', 'avoir')));
        if (filled($d['q'] ?? null)) {
            $texte = '%'.addcslashes($d['q'], '%_\\').'%';
            $requete->where(fn (Builder $r) => $r->where('numero_facture', 'like', $texte)->orWhereHas('client', fn (Builder $c) => $c->where('nom', 'like', $texte)));
        }

        return $this->paginer($requete->orderByDesc('date_vente')->orderByDesc('id'), $d, fn (Vente $v): array => $this->resumeFacture($v)) + ['company' => $this->libelleEntreprise($entreprise)];
    }

    public function facture(string $id, array $donnees): array
    {
        $vente = Vente::query()->whereIn('point_de_vente_id', PointDeVente::query()->whereIn('entreprise_id', $this->visibles()->select('id'))->select('id'))
            ->with(['client', 'pointDeVente', 'details.produit'])->findOrFail((int) $id);

        return ['data' => $this->resumeFacture($vente) + ['lignes' => $vente->details->map(fn ($l): array => [
            'libelle' => $l->libelle_virtuel ?: $l->produit?->nom,
            'quantite' => (float) $l->quantite,
            'prix_unitaire' => (float) $l->prix_unitaire,
            'montant_ttc' => (float) $l->montant_ttc,
        ])->all()]];
    }

    public function clients(array $donnees): array
    {
        $entreprise = $this->entrepriseVisee($donnees);
        $d = $this->valider($donnees, $this->ciblage() + ['q' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer']]);

        return $this->paginer($this->rechercher(Client::query()->where('entreprise_id', $entreprise), ['nom', 'telephone', 'email', 'ncc'], $d['q'] ?? null)->orderBy('nom'), $d, fn (Client $c): array => $this->resumeClient($c))
            + ['company' => $this->libelleEntreprise($entreprise)];
    }

    public function client(string $id, array $donnees): array
    {
        return ['data' => $this->resumeClient($this->clientVisible((int) $id))];
    }

    public function creerClient(array $donnees): array
    {
        $entreprise = Entreprise::query()->findOrFail($this->entrepriseVisee($donnees));
        if (isset($donnees['ncc'])) {
            $donnees['ncc'] = strtoupper((string) preg_replace('/\s+/', '', (string) $donnees['ncc']));
        }
        $d = $this->valider($donnees, $this->ciblage() + [
            'name' => ['required', 'string', 'max:150'], 'type' => ['nullable', 'in:B2B,B2C,B2G,B2F'], ...$this->reglesCoordonnees(),
            'ncc' => ['required_if:type,B2B', 'nullable', 'string', 'regex:/^[A-Z0-9]{7}[A-Z]$/'],
        ]);
        $type = $d['type'] ?? 'B2C';
        if (Client::query()->where('entreprise_id', $entreprise->id)->where('nom', $d['name'])->exists()) {
            throw new Refus("Un client « {$d['name']} » existe déjà chez {$entreprise->nom}.", 409);
        }

        // Le compte collectif et le numéro de tiers sont posés par SelFlow à la création.
        $client = Client::create([
            'entreprise_id' => $entreprise->id,
            'nom' => trim($d['name']),
            'type_facturation' => $type,
            'telephone' => $d['phone'] ?? null,
            'email' => $d['email'] ?? null,
            'adresse' => $d['address'] ?? null,
            'ncc' => Client::nccRetenu($type, $d['ncc'] ?? null),
        ]);

        return ['data' => $this->resumeClient($client->fresh())];
    }

    public function modifierClient(string $id, array $donnees): array
    {
        $d = $this->valider($donnees, ['name' => ['sometimes', 'required', 'string', 'max:150'], ...$this->reglesCoordonnees()]);
        $client = $this->clientVisible((int) $id);
        if ($client->numero_tiers === Client::NUMERO_DIVERS) {
            throw new Refus('La fiche « Client divers » est commune à toutes les ventes de comptoir, elle ne se modifie pas.');
        }
        $client->update(collect(['name' => 'nom', 'phone' => 'telephone', 'email' => 'email', 'address' => 'adresse'])
            ->filter(fn (string $colonne, string $champ): bool => array_key_exists($champ, $d))
            ->mapWithKeys(fn (string $colonne, string $champ): array => [$colonne => $d[$champ]])->all());

        return ['data' => $this->resumeClient($client->fresh())];
    }

    public function supprimerClient(string $id, array $donnees): array
    {
        $client = $this->clientVisible((int) $id);
        $lie = $client->numero_tiers === Client::NUMERO_DIVERS
            || Vente::withoutGlobalScopes()->where(fn (Builder $r) => $r->where('client_id', $client->id)->orWhere('beneficiaire_id', $client->id)->orWhere('apporteur_id', $client->id))->exists();
        if ($lie) {
            throw new Refus('Ce client est lié à des ventes enregistrées : SelFlow ne permet pas de le supprimer.', 409);
        }
        $client->delete();

        return ['ok' => true];
    }

    public function brouillons(array $donnees): array
    {
        $entreprise = $this->entrepriseVisee($donnees);
        $d = $this->valider($donnees, $this->ciblage() + ['page' => ['nullable', 'integer']]);

        return $this->paginer(BrouillonVente::query()->where('entreprise_id', $entreprise)->with('utilisateur')->latest('updated_at'), $d, fn (BrouillonVente $b): array => $this->resumeBrouillon($b))
            + ['company' => $this->libelleEntreprise($entreprise)];
    }

    public function brouillon(string $id, array $donnees): array
    {
        $b = $this->brouillonVisible((int) $id);

        return ['data' => $this->resumeBrouillon($b) + ['lignes' => collect((array) ($b->donnees['panier'] ?? []))->map(fn ($l): array => [
            'libelle' => $l['nom'] ?? null, 'quantite' => (float) ($l['qte'] ?? 0), 'prix_ht' => (float) ($l['prix'] ?? 0),
            'tva' => (float) ($l['tva'] ?? 0), 'remise' => (float) ($l['remise_taux'] ?? 0),
        ])->values()->all()]];
    }

    public function creerBrouillon(array $donnees): array
    {
        $entreprise = Entreprise::query()->findOrFail($this->entrepriseVisee($donnees));
        $d = $this->valider($donnees, $this->ciblage() + [
            'customer_id' => ['nullable', 'integer'],
            'date' => ['nullable', 'date_format:Y-m-d'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.label' => ['required', 'string', 'max:255'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'lines.*.price' => ['required', 'numeric', 'min:0', 'max:100000000000'],
            'lines.*.vat' => ['required', 'in:0,9,18'],
            'lines.*.discount' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);
        $client = isset($d['customer_id']) ? Client::query()->where('entreprise_id', $entreprise->id)->findOrFail((int) $d['customer_id']) : null;
        $site = $this->compte->entreprise_id === $entreprise->id ? ($this->compte->pointDeVenteDOuverture() ?: null) : null;
        $site ??= PointDeVente::query()->where('entreprise_id', $entreprise->id)->orderBy('id')->value('id');
        if ($site === null) {
            throw new Refus("{$entreprise->nom} n’a pas de point de vente dans SelFlow.");
        }

        $panier = [];
        $debut = (int) round(microtime(true) * 1000);
        foreach (array_values($d['lines']) as $i => $ligne) {
            $tva = (int) $ligne['vat'];
            // Ligne libre, telle que l'écran de vente l'enregistre.
            $panier['v_'.($debut + $i)] = [
                'nom' => trim($ligne['label']), 'prix' => (float) $ligne['price'], 'qte' => (float) $ligne['quantity'],
                'stock' => 99999, 'stock_minimum' => 0, 'unite' => 'Unité', 'tva' => (float) $tva,
                'remise_taux' => (float) ($ligne['discount'] ?? 0), 'code_tva' => self::CODES_TVA[$tva],
                'taxes' => [], 'isVirtual' => true, 'ajouter_catalogue' => false,
            ];
        }

        $brouillon = BrouillonVente::create([
            'entreprise_id' => $entreprise->id,
            'point_de_vente_id' => $site,
            'utilisateur_id' => $this->compte->id,
            'libelle' => mb_substr($client?->nom ?? 'Client de passage', 0, 250),
            'total' => round(collect($panier)->sum(fn (array $l): float => $l['prix'] * $l['qte'] * (1 - $l['remise_taux'] / 100)), 2),
            'lignes' => count($panier),
            // À crédit : sans précision, SelFlow la passerait en espèces.
            'donnees' => array_filter(['client_id' => $client?->id, 'date_vente' => $d['date'] ?? today()->toDateString(), 'type_piece' => 'facture', 'etape' => 'Facture', 'mode_paiement' => 'Crédit']) + ['panier' => $panier],
        ]);

        return $this->brouillon((string) $brouillon->id, []);
    }

    public function supprimerBrouillon(string $id, array $donnees): array
    {
        $this->brouillonVisible((int) $id)->delete();

        return ['ok' => true];
    }

    private function portee(): string
    {
        return $this->vueEnsemble || $this->perimetre() === null ? 'toutes les entreprises de SelFlow' : 'entreprises du compte relié';
    }

    private function ventes(int $entreprise): Builder
    {
        return Vente::query()->whereIn('point_de_vente_id', PointDeVente::query()->where('entreprise_id', $entreprise)->select('id'));
    }

    private function clientVisible(int $id): Client
    {
        return Client::query()->whereIn('entreprise_id', $this->visibles()->select('id'))->findOrFail($id);
    }

    private function brouillonVisible(int $id): BrouillonVente
    {
        return BrouillonVente::query()->whereIn('entreprise_id', $this->visibles()->select('id'))->with('utilisateur')->findOrFail($id);
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    private function periode(array $donnees): array
    {
        $entreprise = $this->entrepriseVisee($donnees);
        $d = $this->valider($donnees, $this->ciblage() + ['year' => ['nullable', 'integer', 'between:2000,2100'], 'month' => ['nullable', 'integer', 'between:1,12']]);

        return ['company_id' => $entreprise, 'exercice_id' => $d['year'] ?? null, 'month' => $d['month'] ?? null];
    }

    private function ciblage(): array
    {
        return ['company_id' => ['nullable'], 'company' => ['nullable', 'string', 'max:190']];
    }

    private function reglesCoordonnees(): array
    {
        return ['phone' => ['nullable', 'string', 'max:30'], 'email' => ['nullable', 'email', 'max:150'], 'address' => ['nullable', 'string', 'max:255']];
    }

    private function resumeEntreprise(Entreprise $e): array
    {
        $fin = $e->abonnement_expire_le;

        return [
            'id' => $e->id, 'name' => $e->nom, 'statut' => $e->statut ?: 'actif', 'offre' => $e->plan_abonnement,
            'abonnement' => $e->abonnement_statut, 'expire_le' => $this->jour($fin),
            'jours_restants' => $fin === null ? null : (int) today()->diffInDays(Carbon::parse($fin)->startOfDay(), false),
            'inscrite_le' => $this->jour($e->created_at),
        ];
    }

    private function resumeFacture(Vente $v): array
    {
        return [
            'id' => $v->id, 'numero' => $v->numero_facture, 'date' => $this->jour($v->date_vente), 'client' => $v->nomDuClient(),
            'point_de_vente' => $v->pointDeVente?->nom, 'type' => $v->type_facture === 'avoir' ? 'avoir' : 'facture', 'statut' => $v->libelleStatut(),
            'montant_ht' => (float) $v->montant_ht, 'montant_tva' => (float) $v->montant_tva, 'montant_ttc' => (float) $v->montant_ttc,
            'reste_a_payer' => $v->type_facture !== 'avoir' && in_array($v->statut, self::A_REGLER, true) ? $v->resteAPayer() : 0.0,
            'normalisee' => (bool) $v->normalise,
        ];
    }

    private function resumeClient(Client $c): array
    {
        return [
            'id' => $c->id, 'name' => $c->nom, 'type' => $c->type_facturation, 'phone' => $c->telephone, 'email' => $c->email,
            'address' => $c->adresse, 'ncc' => $c->ncc, 'numero_tiers' => $c->numero_tiers, 'company' => $this->libelleEntreprise((int) $c->entreprise_id),
        ];
    }

    private function resumeBrouillon(BrouillonVente $b): array
    {
        return [
            'id' => $b->id, 'name' => $b->libelle, 'total' => (float) $b->total, 'nombre_de_lignes' => (int) $b->lignes, 'date' => $this->jour($b->donnees['date_vente'] ?? null),
            'prepare_par' => trim("{$b->utilisateur?->prenom} {$b->utilisateur?->nom}") ?: null, 'company' => $this->libelleEntreprise((int) $b->entreprise_id),
            'etat' => 'brouillon, ni facture ni DGI', 'total_est' => 'hors taxes, comme dans SelFlow',
        ];
    }
}
