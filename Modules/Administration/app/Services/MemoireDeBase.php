<?php

namespace Modules\Administration\Services;

use Illuminate\Support\Facades\DB;
use Modules\Administration\Models\MemoireCategorie;
use Modules\Administration\Models\MemoireEntree;
use Modules\Administration\Outils\ConsulterMemoire;
use Modules\Administration\Support\LectureCahier;
use Modules\Core\Models\Setting;
use RuntimeException;

/**
 * Charge en mémoire ce que le cahier des charges dit du propriétaire et de ses
 * règles de travail. Relançable sans risque : pas de doublon, une entrée
 * corrigée ou supprimée par le propriétaire reste comme il l'a laissée.
 *
 * @phpstan-type Passage array{cle: string, titre: string, contenu: string, source: string, categorie: string}
 */
class MemoireDeBase
{
    /** Clés déjà chargées une fois : une entrée absente mais connue a été supprimée par le propriétaire. */
    private const CONNUES = 'memoire.base.connues';

    /** Sous la limite lue par consulter_memoire, avec une marge. */
    private const TAILLE = ConsulterMemoire::EXTRAIT - 200;

    public function __construct(private DepotMemoire $depot) {}

    /**
     * @return array{creees: int, mises_a_jour: int, inchangees: int, retirees: int, corrigees: list<string>, supprimees: list<string>, introuvables: list<string>}
     */
    public function charger(): array
    {
        ['passages' => $passages, 'introuvables' => $introuvables] = $this->passages();
        $bilan = ['creees' => 0, 'mises_a_jour' => 0, 'inchangees' => 0, 'retirees' => 0, 'corrigees' => [], 'supprimees' => [], 'introuvables' => $introuvables];

        $aEcrire = DB::transaction(function () use ($passages, $introuvables, &$bilan): array {
            $entrees = MemoireEntree::query()->whereNotNull('cle_base')->get()->keyBy('cle_base');
            $connues = array_flip((array) Setting::query()->whereKey(self::CONNUES)->value('valeur'));
            $aEcrire = [];

            foreach ($passages as $passage) {
                $entree = $entrees->pull($passage['cle']);
                $empreinte = MemoireEntree::empreinteDe($passage['titre'], $passage['contenu'], $passage['source']);
                $valeurs = ['titre' => $passage['titre'], 'contenu' => $passage['contenu'], 'source' => $passage['source'], 'empreinte_base' => $empreinte];

                if ($entree === null && isset($connues[$passage['cle']])) {
                    $bilan['supprimees'][] = $passage['titre'];
                } elseif ($entree === null) {
                    $categorie = $this->categorie($passage['categorie']);
                    $aEcrire[] = $categorie->entrees()->create($valeurs + [
                        'identifiant' => $this->depot->genererIdentifiant($categorie), 'cle_base' => $passage['cle'], 'actif' => true,
                    ]);
                    $bilan['creees']++;
                } elseif ($entree->estCorrigee()) {
                    $bilan['corrigees'][] = $entree->titre;
                } elseif ($entree->empreinte_base !== $empreinte) {
                    $entree->update($valeurs);
                    $aEcrire[] = $entree;
                    $bilan['mises_a_jour']++;
                } else {
                    $bilan['inchangees']++;
                }
            }

            // Un passage retiré du document part de la mémoire ; un passage introuvable (titre changé) y reste.
            if ($introuvables === []) {
                foreach ($entrees->reject(fn (MemoireEntree $e): bool => $e->estCorrigee()) as $perimee) {
                    unset($connues[$perimee->cle_base]);
                    $this->depot->supprimerFichierTxt($perimee);
                    $perimee->delete();
                    $bilan['retirees']++;
                }
            }

            $toutes = array_values(array_unique([...array_keys($connues), ...array_column($passages, 'cle')]));
            Setting::ecrire(self::CONNUES, $toutes);

            return $aEcrire;
        });

        foreach ($aEcrire as $entree) {
            $this->depot->synchroniserFichierTxt($entree);
        }

        return $bilan;
    }

    /**
     * Passages prêts à charger, lus dans le document d'aujourd'hui.
     *
     * @return array{passages: list<Passage>, introuvables: list<string>}
     */
    public function passages(): array
    {
        if (blank(config('administration.memoire_base.fichier')) || blank(config('administration.memoire_base.categories'))) {
            throw new RuntimeException('Le serveur garde en cache les réglages d’une version précédente : la mémoire de base ne peut pas être lue. Lancez « php artisan donalde:mise-a-jour », puis recommencez. Rien n’a été changé.');
        }

        $chemin = base_path((string) config('administration.memoire_base.fichier'));
        $texte = is_file($chemin) ? (string) file_get_contents($chemin) : '';
        if (trim($texte) === '') {
            throw new RuntimeException('Le document de la mémoire de base est absent ou vide : '.config('administration.memoire_base.fichier').'. Récupérez-le avec « git checkout -- docs », puis recommencez. Rien n’a été changé.');
        }

        $cahier = new LectureCahier($texte);
        $passages = [];
        $introuvables = [];

        foreach ((array) config('administration.memoire_base.categories') as $slug => $categorie) {
            foreach ($categorie['entrees'] as $entree) {
                $lignes = [];
                foreach ($entree['parties'] as $partie) {
                    $lues = $cahier->lignes($entree['section'], $partie, $entree['par_colonne'] ?? false);
                    if ($lues === null) {
                        $introuvables[] = "partie {$entree['section']}, « ".($partie ?: 'introduction').' »';
                    }
                    array_push($lignes, ...($lues ?? []));
                }
                foreach ([...$entree['sans'] ?? [], ...$entree['garder'] ?? []] as $repere) {
                    if ($lignes !== [] && ! $this->contient($lignes, $repere)) {
                        $introuvables[] = "partie {$entree['section']}, ligne « {$repere} »";
                    }
                }
                $lignes = array_values(array_filter($lignes, fn (string $l): bool => ! $this->cite($l, $entree['sans'] ?? [])
                    && (! isset($entree['garder']) || $this->cite($l, $entree['garder']))));

                $blocs = $this->decouper($lignes);
                foreach ($blocs as $i => $contenu) {
                    $passages[] = [
                        'cle' => $entree['cle'].($i === 0 ? '' : '#'.($i + 1)),
                        'titre' => $entree['titre'].(count($blocs) > 1 ? ' ('.($i + 1).' sur '.count($blocs).')' : ''),
                        'contenu' => $contenu,
                        'source' => "Cahier des charges, partie {$entree['section']}",
                        'categorie' => $slug,
                    ];
                }
            }
        }

        return ['passages' => $passages, 'introuvables' => $introuvables];
    }

    private function categorie(string $slug): MemoireCategorie
    {
        $definition = config("administration.memoire_base.categories.{$slug}");

        return MemoireCategorie::query()->firstOrCreate(['slug' => $slug], [
            'nom' => $definition['nom'], 'description' => $definition['description'], 'icone' => $definition['icone'],
        ]);
    }

    /**
     * @param  list<string>  $lignes
     * @return list<string> blocs que Donalde lit en entier
     */
    private function decouper(array $lignes): array
    {
        $blocs = [];
        foreach ($lignes as $ligne) {
            $dernier = array_key_last($blocs);
            if ($dernier !== null && mb_strlen($blocs[$dernier]) + mb_strlen($ligne) < self::TAILLE) {
                $blocs[$dernier] .= "\n".$ligne;
            } else {
                $blocs[] = $ligne;
            }
        }

        return $blocs;
    }

    /**
     * @param  list<string>  $lignes
     */
    private function contient(array $lignes, string $repere): bool
    {
        return array_filter($lignes, fn (string $l): bool => str_contains($l, $repere)) !== [];
    }

    /**
     * @param  list<string>  $reperes
     */
    private function cite(string $ligne, array $reperes): bool
    {
        return array_filter($reperes, fn (string $r): bool => str_contains($ligne, $r)) !== [];
    }
}
