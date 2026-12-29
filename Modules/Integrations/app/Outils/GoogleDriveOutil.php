<?php

namespace Modules\Integrations\Outils;

use Modules\Administration\Models\DriveGoogle;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Integrations\Services\ClientGoogleDrive;
use Throwable;

/**
 * Permet à Donalde de consulter et classer des documents dans les Google Drives connectés.
 */
class GoogleDriveOutil implements OutilDonalde
{
    public function __construct(private ClientGoogleDrive $client) {}

    public function nom(): string
    {
        return 'google_drive';
    }

    public function description(): string
    {
        return 'Accède aux comptes Google Drive configurés (cabinet, personnel, etc.) : lister les Drives, rechercher/lister des fichiers, lire le texte d’un document ou enregistrer une note/compte-rendu texte. Pour citer un fichier, fais un lien Markdown avec son nom et son adresse « ouvrir ».';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'action' => [
                    'type' => 'string',
                    'enum' => ['lister_drives', 'lister_fichiers', 'lire_fichier', 'creer_fichier'],
                    'description' => 'Action à effectuer sur Google Drive.',
                ],
                'drive' => ['type' => 'string', 'description' => 'Libellé, type (cabinet/personnel) ou ID du Drive ciblé (facultatif pour lister_fichiers).'],
                'recherche' => ['type' => 'string', 'description' => 'Mot-clé dans le nom du fichier (pour lister_fichiers).'],
                'fichier_id' => ['type' => 'string', 'description' => 'ID du fichier Google Drive (pour lire_fichier).'],
                'nom' => ['type' => 'string', 'description' => 'Nom du fichier à créer (pour creer_fichier).'],
                'contenu' => ['type' => 'string', 'description' => 'Contenu texte à enregistrer (pour creer_fichier).'],
                'limite' => ['type' => 'integer', 'description' => 'Nombre maximal de fichiers par Drive (défaut 15, max 30).'],
            ],
            'required' => ['action'],
        ];
    }

    public function executer(array $parametres): array
    {
        $drives = DriveGoogle::where('actif', true)->orderBy('id')->get();
        if ($drives->isEmpty()) {
            return ['ok' => false, 'erreur' => 'Aucun Google Drive actif configuré dans Console Super Admin › Google Drive.'];
        }

        $action = (string) ($parametres['action'] ?? 'lister_drives');
        if ($action === 'lister_drives') {
            return [
                'ok' => true,
                'drives' => $drives->map(fn (DriveGoogle $d): array => [
                    'id' => $d->id,
                    'type' => $d->type,
                    'libelle' => $d->libelle,
                    'email' => $d->email,
                ])->all(),
            ];
        }

        $cible = $this->trouverDrive($drives, $parametres['drive'] ?? null);

        try {
            if ($action === 'lister_fichiers') {
                $selection = $cible ? collect([$cible]) : $drives;
                $fichiers = $selection->flatMap(fn (DriveGoogle $d): array => $this->client->listerFichiers(
                    $d,
                    $parametres['recherche'] ?? null,
                    (int) ($parametres['limite'] ?? 15),
                ))->values()->all();

                // « ouvrir » montre le document dans l'application, à droite ; « lien » mène à Google.
                $fichiers = array_map(fn (array $f): array => $f + ['ouvrir' => route('memoire.documents.drive.fichier', [$f['drive_id'], $f['id']])], $fichiers);

                return ['ok' => true, 'contenu_externe' => true, 'fichiers' => $fichiers];
            }

            $drive = $cible ?? $drives->first();
            if ($action === 'lire_fichier') {
                $id = trim((string) ($parametres['fichier_id'] ?? ''));
                if ($id === '') {
                    return ['ok' => false, 'erreur' => 'Précisez fichier_id pour lire un document.'];
                }

                return ['ok' => true, 'contenu_externe' => true, 'fichier' => $this->client->lireFichier($drive, $id)];
            }

            if ($action === 'creer_fichier') {
                $nom = trim((string) ($parametres['nom'] ?? ''));
                $contenu = (string) ($parametres['contenu'] ?? '');
                if ($nom === '' || $contenu === '') {
                    return ['ok' => false, 'erreur' => 'Précisez nom et contenu pour créer un fichier sur Google Drive.'];
                }

                return ['ok' => true, 'fichier' => $this->client->creerFichierTexte($drive, $nom, $contenu)];
            }
        } catch (Throwable $e) {
            return ['ok' => false, 'erreur' => $e->getMessage()];
        }

        return ['ok' => false, 'erreur' => 'Action Google Drive inconnue.'];
    }

    private function trouverDrive($drives, ?string $critere): ?DriveGoogle
    {
        $critere = trim((string) $critere);
        if ($critere === '') {
            return null;
        }

        return $drives->first(fn (DriveGoogle $d): bool => (string) $d->id === $critere
            || strcasecmp($d->libelle, $critere) === 0
            || strcasecmp($d->type, $critere) === 0
            || str_contains(mb_strtolower($d->libelle), mb_strtolower($critere)));
    }
}
