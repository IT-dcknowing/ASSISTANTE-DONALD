<?php

namespace Modules\Assistant\Support;

use DOMDocument;
use RuntimeException;
use ZipArchive;

/**
 * Lecture prudente d'un fichier Office : une archive de parties XML reliées entre elles.
 */
final class ArchiveXml
{
    /** Taille d'une partie décompressée (octets) : une archive piégée ne sature pas la mémoire. */
    private const PARTIE_MAX = 25_000_000;

    private ZipArchive $zip;

    public function __construct(string $chemin)
    {
        $this->zip = new ZipArchive;
        if ($this->zip->open($chemin, ZipArchive::RDONLY) !== true) {
            throw new RuntimeException('Archive illisible.');
        }
    }

    public function fermer(): void
    {
        $this->zip->close();
    }

    public function partie(string $nom, int $max = self::PARTIE_MAX): ?string
    {
        $infos = $this->zip->statName($nom);

        return $infos === false || $infos['size'] > $max ? null : ($this->zip->getFromName($nom, $max) ?: null);
    }

    public function xml(string $nom): ?DOMDocument
    {
        $contenu = $this->partie($nom);
        // Un document bureautique n'a jamais de DTD : c'est la porte des entités piégées.
        if ($contenu === null || stripos($contenu, '<!DOCTYPE') !== false) {
            return null;
        }
        $document = new DOMDocument;

        return @$document->loadXML($contenu, LIBXML_NONET | LIBXML_COMPACT) ? $document : null;
    }

    /**
     * Parties et adresses reliées à cette partie, par identifiant.
     *
     * @return array<string, array{type: string, cible: string}> type : dernier mot de son adresse (image, slideLayout…)
     */
    public function relations(string $partie): array
    {
        $dossier = str_contains($partie, '/') ? dirname($partie).'/' : '';
        $liens = [];
        foreach ($this->xml($dossier.'_rels/'.basename($partie).'.rels')?->getElementsByTagName('Relationship') ?? [] as $lien) {
            $cible = $lien->getAttribute('Target');
            $liens[$lien->getAttribute('Id')] = [
                'type' => basename($lien->getAttribute('Type')),
                'cible' => match (true) {
                    $lien->getAttribute('TargetMode') === 'External' => $cible,
                    str_starts_with($cible, '/') => ltrim($cible, '/'),
                    default => self::resoudre($dossier.$cible),
                },
            ];
        }

        return $liens;
    }

    private static function resoudre(string $chemin): string
    {
        $parties = [];
        foreach (explode('/', $chemin) as $partie) {
            if ($partie === '..') {
                array_pop($parties);
            } elseif ($partie !== '.' && $partie !== '') {
                $parties[] = $partie;
            }
        }

        return implode('/', $parties);
    }

    /**
     * Noms et tailles des fichiers de l'archive, dossiers exclus.
     *
     * @return list<array{nom: string, taille: int}>
     */
    public function contenu(int $max = 500): array
    {
        $fichiers = [];
        for ($i = 0; $i < $this->zip->numFiles && count($fichiers) < $max; $i++) {
            $infos = $this->zip->statIndex($i);
            if ($infos !== false && ! str_ends_with($infos['name'], '/')) {
                $fichiers[] = ['nom' => mb_scrub($infos['name']), 'taille' => (int) $infos['size']];
            }
        }

        return $fichiers;
    }
}
