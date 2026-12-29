<?php

namespace Modules\Administration\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Administration\Models\MemoireCategorie;
use Modules\Administration\Models\MemoireEntree;

/**
 * Gestion des mémoires cloisonnées de Donalde : création d'identifiants uniques,
 * export en fichiers texte (.txt) et recherche multi-sources pour l'IA.
 */
class DepotMemoire
{
    public function genererSlugUnique(string $nom): string
    {
        $base = Str::slug($nom) ?: 'memoire';
        $slug = $base;
        $i = 2;

        while (MemoireCategorie::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }

    public function genererIdentifiant(MemoireCategorie $categorie): string
    {
        $prefixe = Str::upper(Str::substr(preg_replace('/[^a-z0-9]/i', '', $categorie->slug) ?: 'MEM', 0, 8));
        $numero = ((int) MemoireEntree::query()->where('categorie_id', $categorie->id)->max('id')) + 1;

        do {
            $identifiant = sprintf('MEM-%s-%04d', $prefixe, $numero);
            $numero++;
        } while (MemoireEntree::query()->where('identifiant', $identifiant)->exists());

        return $identifiant;
    }

    public function synchroniserFichierTxt(MemoireEntree $entree): string
    {
        $entree->loadMissing('categorie');
        $dossier = 'memoire/'.$entree->categorie->slug;
        $chemin = "{$dossier}/{$entree->identifiant}.txt";

        $lignes = [
            "IDENTIFIANT : {$entree->identifiant}",
            "CATÉGORIE   : {$entree->categorie->nom}",
            'SOURCE      : '.($entree->source ?: 'Générale'),
            "TITRE       : {$entree->titre}",
            'MIS À JOUR  : '.now()->format('Y-m-d H:i:s'),
            str_repeat('-', 60),
            $entree->contenu,
        ];

        Storage::disk('local')->put($chemin, implode("\n", $lignes)."\n");

        if ($entree->fichier_txt !== $chemin) {
            $entree->forceFill(['fichier_txt' => $chemin])->saveQuietly();
        }

        return $chemin;
    }

    public function supprimerFichierTxt(MemoireEntree $entree): void
    {
        if ($entree->fichier_txt && Storage::disk('local')->exists($entree->fichier_txt)) {
            Storage::disk('local')->delete($entree->fichier_txt);
        }
    }

    public function supprimerDossierCategorie(MemoireCategorie $categorie): void
    {
        $dossier = 'memoire/'.$categorie->slug;
        if (Storage::disk('local')->exists($dossier)) {
            Storage::disk('local')->deleteDirectory($dossier);
        }
    }

    /**
     * Recherche dans les entrées actives sans mélanger les sources.
     *
     * @return Collection<int, MemoireEntree>
     */
    public function rechercher(?string $requete = null, ?string $categorie = null, ?string $source = null, int $limite = 10): Collection
    {
        $q = MemoireEntree::query()
            ->with('categorie:id,nom,slug')
            ->where('actif', true);

        if ($categorie) {
            $q->whereHas('categorie', function ($sub) use ($categorie): void {
                $sub->where('slug', $categorie)
                    ->orWhere('nom', 'like', "%{$categorie}%");
            });
        }

        if ($source) {
            $q->where('source', 'like', "%{$source}%");
        }

        if ($requete) {
            $q->where(function ($sub) use ($requete): void {
                $sub->where('identifiant', 'like', "%{$requete}%")
                    ->orWhere('source', 'like', "%{$requete}%")
                    ->orWhere('titre', 'like', "%{$requete}%")
                    ->orWhere('contenu', 'like', "%{$requete}%");
            });
        }

        return $q->latest('updated_at')->limit(max(1, min($limite, 25)))->get();
    }
}
