<?php

namespace Modules\Documents\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Assistant\Models\Message;
use Modules\Assistant\Support\TypeFichier;
use Modules\Core\Models\AuditLog;
use Modules\Courriels\Models\Courriel;
use Modules\Documents\Enums\Espace;
use Modules\Documents\Models\Document;
use Modules\Documents\Models\DossierDocuments;
use Modules\Documents\Support\Texte;
use Modules\Integrations\Models\Remplissage;
use Modules\Travaux\Models\FichierTravail;

/**
 * Tient à jour la fiche de chaque document et sa place. Relançable sans risque :
 * un document déplacé à la main ne bouge plus, et aucun fichier n'est recopié.
 */
class Rangement
{
    /** Signatures électroniques et invitations : jamais des documents à ranger. */
    private const IGNORES = ['p7s', 'p7m', 'asc', 'ics', 'vcf'];

    private const DOSSIER_GARDES = 'documents';

    public function __construct(private Classeur $classeur) {}

    public function courriel(Courriel $courriel): void
    {
        foreach ($courriel->pieces_jointes ?? [] as $indice => $piece) {
            $nom = (string) ($piece['nom'] ?? 'document');
            $chemin = (string) ($piece['chemin'] ?? '');
            if (in_array(TypeFichier::extension($nom), self::IGNORES, true) || $this->estDecoratif($chemin)) {
                continue;
            }

            $this->ficher(Document::COURRIEL, $courriel->id, (int) $indice, [
                'origine' => 'recu',
                'nom' => $nom,
                'mime' => $piece['type'] ?? null,
                'taille' => (int) ($piece['taille'] ?? 0),
                'chemin' => $chemin,
                'auteur' => $courriel->expediteur_nom,
                'auteur_email' => mb_strtolower($courriel->expediteur_email),
                'objet' => $courriel->sujet,
                'suspect' => $courriel->suspect,
                'arrive_le' => $courriel->recu_le ?? $courriel->created_at,
            ], fn (): array => $this->classeur->pourCourriel($courriel, $nom));
        }
    }

    public function message(Message $message): void
    {
        if (empty($message->pieces)) {
            return;
        }

        $cree = $message->role === 'assistant';
        $titre = (string) $message->conversation?->titre;
        // Un fichier créé répond à la demande qui le précède.
        $demande = $cree ? (string) Message::query()->where('conversation_id', $message->conversation_id)->where('role', 'user')->where('id', '<', $message->id)->latest('id')->value('contenu') : $message->contenu;

        foreach ($message->pieces as $indice => $piece) {
            $this->ficher(Document::DISCUSSION, $message->id, (int) $indice, [
                'origine' => $cree ? 'cree' : 'donne',
                'nom' => $piece['nom'],
                'mime' => $piece['mime'] ?? null,
                'taille' => (int) ($piece['taille'] ?? 0),
                'chemin' => $piece['chemin'],
                'objet' => $titre,
                'arrive_le' => $message->created_at,
            ], fn (): array => $this->classeur->pourTextes([$piece['nom'], $demande, $titre]));
        }
    }

    public function fichierDeTravail(FichierTravail $fichier): void
    {
        $travail = $fichier->travail;
        $this->ficher(Document::TRAVAIL, $fichier->id, 0, [
            'origine' => $fichier->sens === FichierTravail::SORTIE ? 'cree' : 'donne',
            'nom' => $fichier->nom,
            'mime' => $fichier->mime,
            'taille' => $fichier->taille,
            'chemin' => $fichier->chemin,
            'objet' => $travail?->titre,
            'arrive_le' => $fichier->created_at,
        ], fn (): array => $this->classeur->pourTextes([$fichier->nom, (string) $travail?->titre, (string) $travail?->consigne]));
    }

    /**
     * Seul un fichier joint, puis rempli, est un nouveau document ; un fichier du Drive y reste.
     */
    public function remplissage(Remplissage $remplissage): void
    {
        if ($remplissage->chezGoogle() || $remplissage->resultat === null) {
            return;
        }
        $nom = pathinfo($remplissage->nom, PATHINFO_FILENAME).' (rempli).'.pathinfo($remplissage->resultat, PATHINFO_EXTENSION);
        $this->ficher(Document::REMPLI, $remplissage->id, 0, [
            'origine' => 'cree',
            'nom' => $nom,
            'mime' => $remplissage->mime,
            'taille' => Storage::disk('local')->exists($remplissage->resultat) ? Storage::disk('local')->size($remplissage->resultat) : 0,
            'chemin' => $remplissage->resultat,
            'objet' => 'Rempli sur votre demande',
            'arrive_le' => $remplissage->fait_le ?? $remplissage->created_at,
        ], fn (): array => $this->classeur->pourTextes([$nom]));
    }

    /**
     * Tout ce qui est déjà là, et ce qui a changé depuis (client ajouté, courriel reclassé).
     *
     * @return array{documents: int, a_classer: int}
     */
    public function toutRanger(): array
    {
        $this->nettoyer();
        Courriel::query()->whereNotNull('pieces_jointes')->lazyById(100)->each($this->courriel(...));
        Message::query()->whereNotNull('pieces')->with('conversation:id,titre')->lazyById(100)->each($this->message(...));
        FichierTravail::query()->with('travail:id,titre,consigne')->lazyById(100)->each($this->fichierDeTravail(...));
        Remplissage::query()->where('source', 'joint')->whereNotNull('resultat')->lazyById(100)->each($this->remplissage(...));
        $this->effacerDossiersVides();

        return ['documents' => Document::query()->count(), 'a_classer' => Document::query()->where('espace', Espace::AClasser)->count()];
    }

    /**
     * Après l'ajout ou la correction d'une fiche client : relit les documents récents qui pourraient lui revenir.
     */
    public function relire(int $maximum = 300): void
    {
        $sources = Document::query()->where('range_a_la_main', false)->whereIn('espace', [Espace::AClasser, Espace::Clients])
            ->latest('arrive_le')->limit($maximum)->get(['source', 'source_id'])->groupBy('source')->map->pluck('source_id');
        Courriel::query()->whereKey($sources[Document::COURRIEL] ?? [])->get()->each($this->courriel(...));
        Message::query()->whereKey($sources[Document::DISCUSSION] ?? [])->with('conversation:id,titre')->get()->each($this->message(...));
        FichierTravail::query()->whereKey($sources[Document::TRAVAIL] ?? [])->with('travail:id,titre,consigne')->get()->each($this->fichierDeTravail(...));
        Remplissage::query()->whereKey($sources[Document::REMPLI] ?? [])->get()->each($this->remplissage(...));
    }

    /**
     * Range à la main, ou sur ordre donné à Donalde. Le document n'en bougera plus tout seul.
     *
     * @param  Collection<int, Document>  $documents
     */
    public function deplacer(Collection $documents, Espace $espace, ?DossierDocuments $dossier, string $acteur = 'utilisateur'): void
    {
        DB::transaction(function () use ($documents, $espace, $dossier, $acteur): void {
            foreach ($documents as $document) {
                $avant = $document->emplacement();
                $document->update(['espace' => $espace, 'dossier_id' => $dossier?->id, 'range_a_la_main' => true]);
                $document->setRelation('dossier', $dossier);
                AuditLog::noter('document.range', $document, ['nom' => $document->nom, 'avant' => $avant, 'apres' => $document->emplacement()], $acteur);
            }
        });
        $this->suivreLExemple($documents);
        $this->effacerDossiersVides();
    }

    /**
     * Les documents du même expéditeur restés « À classer » suivent celui qui vient d'être rangé.
     *
     * @param  Collection<int, Document>  $documents
     */
    private function suivreLExemple(Collection $documents): void
    {
        $expediteurs = $documents->pluck('auteur_email')->filter()->unique();
        $courriels = $expediteurs->isEmpty() ? [] : Document::query()->where('source', Document::COURRIEL)->whereIn('auteur_email', $expediteurs)
            ->where('espace', Espace::AClasser)->where('range_a_la_main', false)->distinct()->limit(200)->pluck('source_id');
        Courriel::query()->whereKey($courriels)->get()->each($this->courriel(...));
    }

    /**
     * Dossier choisi par son nom ; aucun nom : le document va directement dans l'espace.
     */
    public function dossier(Espace $espace, ?string $nom): ?DossierDocuments
    {
        return blank($nom) || $espace === Espace::AClasser ? null : $this->classeur->dossier($espace, (string) $nom);
    }

    /**
     * Donner à un dossier le nom d'un autre réunit les deux.
     */
    public function renommer(DossierDocuments $dossier, string $nom): DossierDocuments
    {
        $existant = DossierDocuments::query()->where('espace', $dossier->espace)->where('recherche', Texte::simplifier($nom))->whereKeyNot($dossier->id)->first();
        if ($existant === null) {
            $dossier->update(['nom' => trim($nom)]);

            return $dossier;
        }
        Document::query()->where('dossier_id', $dossier->id)->update(['dossier_id' => $existant->id]);
        // Le repère suit : les prochains documents de cet expéditeur vont dans le dossier réuni.
        [$cle, $tiers] = [$dossier->cle, $dossier->tiers_id];
        $dossier->delete();
        if ($existant->cle === null) {
            $existant->update(['cle' => $cle, 'tiers_id' => $existant->tiers_id ?? $tiers]);
        }

        return $existant;
    }

    /**
     * Avant la suppression d'une discussion ou d'un travail : ce qui est rangé dans
     * un dossier est mis de côté, le reste partira avec sa source.
     *
     * @param  list<int>  $ids
     */
    public function garder(string $source, array $ids): void
    {
        $disque = Storage::disk('local');
        foreach (Document::query()->where('source', $source)->whereIn('source_id', $ids)
            // Supprimé exprès, ce qui n'avait pas de place s'en va ; un fichier rempli arrive seulement au bout de sa durée de garde.
            ->when($source !== Document::REMPLI, fn ($q) => $q->where('espace', '!=', Espace::AClasser))->get() as $document) {
            $nouveau = self::DOSSIER_GARDES.'/'.Str::random(40).TypeFichier::extensionSure($document->nom);
            if ($disque->exists($document->chemin) && $disque->move($document->chemin, $nouveau)) {
                $document->update(['source' => Document::GARDE, 'source_id' => null, 'chemin' => $nouveau]);
            }
        }
    }

    /**
     * Retire les fiches dont le courriel, la discussion ou le travail n'existe plus.
     */
    public function nettoyer(): void
    {
        foreach ([Document::COURRIEL => 'courriels', Document::DISCUSSION => 'messages_donalde', Document::TRAVAIL => 'fichiers_travail', Document::REMPLI => 'remplissages'] as $source => $table) {
            Document::query()->where('source', $source)
                ->whereNotExists(fn ($q) => $q->selectRaw('1')->from($table)->whereColumn("{$table}.id", 'documents.source_id'))->delete();
        }
        $this->effacerDossiersVides();
    }

    /**
     * @param  array<string, mixed>  $valeurs
     * @param  callable(): array{0: Espace, 1: ?DossierDocuments}  $place
     */
    private function ficher(string $source, int $id, int $indice, array $valeurs, callable $place): void
    {
        $document = Document::query()->firstOrNew(['source' => $source, 'source_id' => $id, 'source_indice' => $indice]);
        $document->fill([...$valeurs, 'nom' => mb_substr(mb_scrub($valeurs['nom']), 0, 255), 'objet' => mb_substr((string) $valeurs['objet'], 0, 500) ?: null, 'mime' => mb_substr((string) $valeurs['mime'], 0, 150) ?: null]);
        if (! $document->range_a_la_main) {
            [$espace, $dossier] = $place();
            $document->fill(['espace' => $espace, 'dossier_id' => $dossier?->id]);
        }
        $document->save();
    }

    /**
     * Logo ou image de signature, qui accompagne presque chaque courriel.
     */
    private function estDecoratif(string $chemin): bool
    {
        $disque = Storage::disk('local');
        if (preg_match('/\.(?:png|jpe?g|gif|webp|bmp)$/i', $chemin) !== 1 || ! $disque->exists($chemin)) {
            return false;
        }
        $infos = @getimagesize($disque->path($chemin));

        return $infos !== false && (min($infos[0], $infos[1]) < 150 || $disque->size($chemin) < 8_000);
    }

    private function effacerDossiersVides(): void
    {
        // Un dossier tout neuf attend peut-être son premier document, qu'une autre relève est en train d'y mettre.
        DossierDocuments::query()->whereDoesntHave('documents')->where('updated_at', '<', now()->subMinutes(10))->delete();
    }
}
