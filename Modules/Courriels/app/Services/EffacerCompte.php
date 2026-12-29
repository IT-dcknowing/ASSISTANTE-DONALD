<?php

namespace Modules\Courriels\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Modules\Administration\Models\DriveGoogle;
use Modules\Administration\Services\Connexions;
use Modules\Agenda\Models\Evenement;
use Modules\Agenda\Services\PlacesAgenda;
use Modules\Core\Events\FichiersEffaces;
use Modules\Core\Models\AuditLog;
use Modules\Core\Models\EtatPoint;
use Modules\Core\Models\Setting;
use Modules\Courriels\Enums\StatutProposition;
use Modules\Courriels\Enums\TypeProposition;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Models\CopieCourriel;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Models\CourrielEnvoye;
use Modules\Courriels\Models\PropositionCourriel;
use Modules\Courriels\Models\RepriseCourriels;
use Modules\Courriels\Models\ResumeAnciens;
use Modules\Courriels\Support\Fournisseur;
use Modules\Messages\Enums\StatutEnvoi;
use Modules\Messages\Models\Envoi;
use Modules\Taches\Models\Tache;

/**
 * Efface tout ce que Donalde garde d'un compte : boîte, messages, documents
 * joints, propositions, alertes, agenda et Drive reliés au même compte. Rien
 * n'est supprimé chez Google, Microsoft ou l'hébergeur.
 */
class EffacerCompte
{
    public function __construct(private PlacesAgenda $places, private Connexions $connexions) {}

    /**
     * Ce qui partirait, sans rien toucher.
     *
     * @return array{adresse: string, boites: int, courriels: int, gardes: int, documents: int, propositions: int, envoyes: int, suites: int, drives: int, agenda: bool, rendez_vous: int, boite_env: bool}
     */
    public function apercu(string $adresse): array
    {
        $boites = $this->boites($adresse);
        $courriels = $this->courriels($adresse, $boites);
        $ids = (clone $courriels)->pluck('id');
        $place = $this->places->placeDe($adresse);

        return [
            'adresse' => $adresse,
            'boites' => $boites->count(),
            'courriels' => $ids->count(),
            'gardes' => $this->copiesAGarder($ids, $boites)->pluck('courriel_id')->unique()->count(),
            'documents' => (clone $courriels)->whereNotNull('pieces_jointes')->get(['id', 'pieces_jointes'])->sum(fn (Courriel $c): int => count($c->pieces_jointes ?? [])),
            'propositions' => $this->propositions($ids)->count(),
            'envoyes' => $this->envoyes($boites, $adresse)->count(),
            'suites' => $this->suites($ids)->flatten()->count(),
            'drives' => $this->drives($adresse)->count(),
            'agenda' => $place !== null,
            'rendez_vous' => $place !== null ? $this->places->rendezVousLus($place) : 0,
            'boite_env' => $this->estLaBoitePrincipale($adresse),
        ];
    }

    /**
     * @param  bool  $avecSuites  supprime aussi les tâches, rendez-vous et brouillons créés à partir de ces messages
     * @return list<string> ce qui n'a pas pu être fait d'ici
     */
    public function effacer(string $adresse, bool $avecSuites = false, ?int $auteur = null): array
    {
        $boites = $this->boites($adresse);
        $restes = [];
        $autorisations = $boites->where('fournisseur', Fournisseur::GOOGLE)->pluck('oauth_refresh_token')
            ->merge($this->drives($adresse)->pluck('refresh_token'))->filter()->unique()->values();

        $ids = $this->courriels($adresse, $boites)->pluck('id');
        if ($avecSuites) {
            $this->supprimerSuites($this->suites($ids));
        }

        $dossiersPieces = DB::transaction(function () use ($adresse, $boites, $ids): array {
            // Un message aussi reçu dans une autre boîte y reste, avec ce que Donalde en a tiré.
            $copies = $this->copiesAGarder($ids, $boites)->get()->unique('courriel_id');
            foreach ($copies as $copie) {
                Courriel::query()->whereKey($copie->courriel_id)->update(['boite_mail_id' => $copie->boite_mail_id, 'dossier' => $copie->dossier, 'uid' => $copie->uid]);
                $copie->delete();
            }

            $dossiersPieces = $this->effacerCourriels($ids->diff($copies->pluck('courriel_id')));

            $this->envoyes($boites, $adresse)->delete();
            if ($this->estLaBoitePrincipale($adresse)) {
                $principal = config('courriels.imap.dossier') ?: 'INBOX';
                RepriseCourriels::query()->whereNull('boite_mail_id')->whereIn('dossier', [$principal, $principal.RepriseCourriels::ENVOYES])->delete();
            }
            RepriseCourriels::query()->whereIn('boite_mail_id', $boites->pluck('id')->all())->delete();
            foreach ($boites as $boite) {
                EtatPoint::query()->where('cle', 'like', "boite:{$boite->id}:%")->delete();
                CopieCourriel::query()->where('boite_mail_id', $boite->id)->delete();
                app(AccesOAuth::class)->oublier($boite);
                AuditLog::noter('courriels.boite_supprimee', $boite, ['identifiant' => $boite->identifiant]);
                $boite->delete();
            }
            $this->oublierVisibilite($boites);
            $this->effacerAlertesDuCompte($adresse, $boites);

            return $dossiersPieces;
        });
        $this->effacerPieces($dossiersPieces);

        foreach ($this->drives($adresse) as $drive) {
            AuditLog::noter('administration.drive_supprime', $drive, ['libelle' => $drive->libelle]);
            $drive->delete();
        }

        $place = $this->places->placeDe($adresse);
        if ($place !== null) {
            if ($this->places->vientDuEnv($place)) {
                $restes[] = 'L’agenda de ce compte est écrit dans le fichier .env : retirez la ligne GOOGLE_REFRESH_TOKEN'.($place === 2 ? '_2' : '').'.';
            } else {
                $autorisations->push(config('agenda.google.refresh_token'.($place === 2 ? '_2' : '')));
            }
            $this->places->delier($place, $auteur);
        }

        if ($this->estLaBoitePrincipale($adresse)) {
            if ($this->connexions->source('courriels.imap.identifiant') === 'env') {
                $restes[] = 'Cette adresse est aussi la boîte principale du fichier .env : retirez les lignes COURRIELS_IMAP_, sinon ses messages reviendront.';
            } else {
                $this->connexions->enregistrer('boite_mail', [], array_keys($this->connexions->catalogue()['boite_mail']['champs']), $auteur);
            }
        }

        // Plus rien n'utilise ce compte : Google oublie aussi l'autorisation donnée à Donalde.
        foreach ($autorisations->unique() as $autorisation) {
            rescue(fn () => Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/revoke', ['token' => $autorisation]), report: false);
        }

        return $restes;
    }

    /**
     * Messages d'une boîte supprimée autrefois, quand la suppression laissait ses messages.
     *
     * @return Builder<Courriel>
     */
    public function orphelins(): Builder
    {
        return Courriel::query()->whereNull('boite_mail_id')->where('dossier', 'like', 'b%:%');
    }

    public function effacerOrphelins(): void
    {
        $this->effacerPieces(DB::transaction(fn (): array => $this->effacerCourriels($this->orphelins()->pluck('id'))));
    }

    /**
     * @param  Collection<int, int>  $ids
     * @return list<string> dossiers de documents joints, à effacer une fois la base à jour
     */
    private function effacerCourriels(Collection $ids): array
    {
        $dossiers = [];
        // Le résumé des anciens messages cite peut-être ceux-ci : il se refera avec les autres.
        if ($ids->isNotEmpty()) {
            ResumeAnciens::query()->delete();
        }
        foreach ($ids->chunk(200) as $lot) {
            $courriels = Courriel::query()->whereKey($lot->all())->get();
            $this->effacerAlertes($courriels);
            EtatPoint::query()->whereIn('cle', $courriels->map(fn (Courriel $c): string => $c->clePoint())->all())->delete();
            PropositionCourriel::query()->whereIn('courriel_id', $lot->all())->delete();
            CopieCourriel::query()->whereIn('courriel_id', $lot->all())->delete();
            Courriel::query()->whereKey($lot->all())->delete();
            array_push($dossiers, ...$courriels->map(fn (Courriel $c): string => $c->dossierPieces())->all());
        }

        return $dossiers;
    }

    /**
     * Après la base : un fichier effacé ne reviendrait pas si la transaction échouait.
     *
     * @param  list<string>  $dossiers
     */
    private function effacerPieces(array $dossiers): void
    {
        foreach ($dossiers as $dossier) {
            Storage::disk('local')->deleteDirectory($dossier);
        }
        FichiersEffaces::dispatch();
    }

    /**
     * @return Collection<int, BoiteMailConfig>
     */
    private function boites(string $adresse): Collection
    {
        return BoiteMailConfig::query()->get()->filter(fn (BoiteMailConfig $b): bool => Fournisseur::memeAdresse($b->identifiant, $adresse))->values();
    }

    /**
     * @return Collection<int, DriveGoogle>
     */
    private function drives(string $adresse): Collection
    {
        return DriveGoogle::query()->whereNotNull('email')->get()->filter(fn (DriveGoogle $d): bool => Fournisseur::memeAdresse((string) $d->email, $adresse))->values();
    }

    /**
     * @param  Collection<int, BoiteMailConfig>  $boites
     * @return Builder<Courriel>
     */
    private function courriels(string $adresse, Collection $boites): Builder
    {
        return Courriel::query()->where(fn (Builder $q) => $q
            ->whereIn('boite_mail_id', $boites->pluck('id')->all())
            ->when($this->estLaBoitePrincipale($adresse), fn (Builder $q) => $q->orWhere(fn (Builder $q) => $q
                ->whereNull('boite_mail_id')->where('dossier', config('courriels.imap.dossier') ?: 'INBOX'))));
    }

    /**
     * @param  Collection<int, BoiteMailConfig>  $boites
     * @return Builder<CourrielEnvoye>
     */
    private function envoyes(Collection $boites, string $adresse): Builder
    {
        $dossiers = $boites->map(fn (BoiteMailConfig $b): string => $b->dossierCle().':envoyes');
        if ($this->estLaBoitePrincipale($adresse)) {
            $dossiers->push((config('courriels.imap.dossier') ?: 'INBOX').':envoyes');
        }

        return CourrielEnvoye::query()->whereIn('dossier', $dossiers->all());
    }

    /**
     * @param  Collection<int, int>  $ids
     * @param  Collection<int, BoiteMailConfig>  $boites
     * @return Builder<CopieCourriel>
     */
    private function copiesAGarder(Collection $ids, Collection $boites): Builder
    {
        return CopieCourriel::query()->whereIn('courriel_id', $ids->all())->whereNotIn('boite_mail_id', $boites->pluck('id')->all());
    }

    /**
     * @param  Collection<int, int>  $ids
     * @return Builder<PropositionCourriel>
     */
    private function propositions(Collection $ids): Builder
    {
        return PropositionCourriel::query()->whereIn('courriel_id', $ids->all());
    }

    /**
     * Tâches, rendez-vous et brouillons nés d'une proposition acceptée. Un message déjà parti n'en fait pas partie.
     *
     * @param  Collection<int, int>  $ids
     * @return Collection<string, Collection<int, int>> identifiants par type de proposition
     */
    private function suites(Collection $ids): Collection
    {
        $crees = $this->propositions($ids)->where('statut', StatutProposition::Acceptee->value)->whereNotNull('resultat_id')->toBase()->get(['type', 'resultat_id'])
            ->groupBy('type')->map(fn (Collection $lignes): Collection => $lignes->pluck('resultat_id'));
        $de = fn (TypeProposition $type): array => $crees->get($type->value, collect())->all();

        return collect([
            TypeProposition::Tache->value => Tache::withTrashed()->whereKey($de(TypeProposition::Tache))->pluck('id'),
            TypeProposition::RendezVous->value => Evenement::query()->whereKey($de(TypeProposition::RendezVous))->pluck('id'),
            TypeProposition::Reponse->value => Envoi::query()->whereKey($de(TypeProposition::Reponse))->whereNotIn('statut', [StatutEnvoi::Envoye->value, StatutEnvoi::EnCours->value])->pluck('id'),
        ]);
    }

    /**
     * @param  Collection<string, Collection<int, int>>  $suites
     */
    private function supprimerSuites(Collection $suites): void
    {
        Tache::withTrashed()->whereKey($suites[TypeProposition::Tache->value]->all())->get()->each(fn (Tache $t) => $t->forceDelete());
        Evenement::query()->whereKey($suites[TypeProposition::RendezVous->value]->all())->get()->each(fn (Evenement $e) => $e->delete());
        Envoi::query()->whereKey($suites[TypeProposition::Reponse->value]->all())->delete();
    }

    /**
     * Alertes de la cloche qui citent ces messages, seules ou groupées.
     *
     * @param  Collection<int, Courriel>  $courriels
     */
    private function effacerAlertes(Collection $courriels): void
    {
        $cles = $courriels->mapWithKeys(fn (Courriel $c): array => [$c->clePoint() => true]);
        $titres = $courriels->map(fn (Courriel $c): string => $c->expediteur().' · '.($c->action ?: $c->sujet ?: 'sans objet'))->unique();

        DB::table('notifications')->select(['id', 'data'])->orderBy('id')->chunkById(500, function (Collection $lignes) use ($cles, $titres): void {
            $aEffacer = $lignes->filter(function (object $ligne) use ($cles, $titres): bool {
                $donnees = (array) json_decode((string) $ligne->data, true);
                $texte = ($donnees['titre'] ?? '')."\n".($donnees['message'] ?? '');

                return $cles->has((string) ($donnees['cle'] ?? '')) || $titres->contains(fn (string $titre): bool => str_contains($texte, $titre));
            });
            DB::table('notifications')->whereIn('id', $aEffacer->pluck('id')->all())->delete();
        });
    }

    /**
     * Alertes « compte coupé » : leur titre porte l'adresse.
     *
     * @param  Collection<int, BoiteMailConfig>  $boites
     */
    private function effacerAlertesDuCompte(string $adresse, Collection $boites): void
    {
        $noms = $boites->pluck('identifiant')->push($adresse)->map(fn (string $a): string => '« '.mb_strtolower($a).' »')->unique();

        DB::table('notifications')->select(['id', 'data'])->orderBy('id')->chunkById(500, function (Collection $lignes) use ($noms): void {
            $aEffacer = $lignes->filter(function (object $ligne) use ($noms): bool {
                $donnees = (array) json_decode((string) $ligne->data, true);

                return $noms->contains(fn (string $nom): bool => str_contains(mb_strtolower(($donnees['titre'] ?? '')."\n".($donnees['message'] ?? '')), $nom));
            });
            DB::table('notifications')->whereIn('id', $aEffacer->pluck('id')->all())->delete();
        });
    }

    /**
     * @param  Collection<int, BoiteMailConfig>  $boites
     */
    private function oublierVisibilite(Collection $boites): void
    {
        $cles = $boites->map(fn (BoiteMailConfig $b): string => $b->dossierCle())->all();
        $etats = (array) Setting::lire('courriels.envoyes_visibles', []);
        $restants = array_diff_key($etats, array_flip($cles));
        if (count($restants) !== count($etats)) {
            Setting::ecrire('courriels.envoyes_visibles', $restants);
        }
    }

    private function estLaBoitePrincipale(string $adresse): bool
    {
        $principale = (string) config('courriels.imap.identifiant');

        return $principale !== '' && Fournisseur::memeAdresse($principale, $adresse);
    }
}
