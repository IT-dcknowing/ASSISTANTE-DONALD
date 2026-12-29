<?php

namespace Modules\Integrations\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Modules\Administration\Models\DriveGoogle;
use RuntimeException;

/**
 * Client HTTP Google Drive v3 multi-comptes (Cabinet, Personnel, etc.).
 */
class ClientGoogleDrive
{
    public function obtenirJeton(DriveGoogle $drive): string
    {
        return Cache::remember($this->cle($drive), now()->addMinutes(50), function () use ($drive): string {
            $reponse = Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', [
                'client_id' => $drive->client_id,
                'client_secret' => $drive->client_secret,
                'refresh_token' => $drive->refresh_token,
                'grant_type' => 'refresh_token',
            ]);

            $refuse = $reponse->json('error') === 'invalid_grant';
            if ($drive->acces_refuse !== $refuse) {
                $drive->forceFill(['acces_refuse' => $refuse])->saveQuietly();
            }
            if ($refuse) {
                throw new RuntimeException("Google n’accepte plus l’autorisation du Drive « {$drive->libelle} » : reconnectez ce compte depuis Connexions.");
            }
            if ($reponse->failed() || ! $reponse->json('access_token')) {
                throw new RuntimeException("Google Drive « {$drive->libelle} » ne donne pas d’accès pour le moment (réponse {$reponse->status()}).");
            }

            return (string) $reponse->json('access_token');
        });
    }

    public function oublierJeton(DriveGoogle $drive): void
    {
        Cache::forget($this->cle($drive));
    }

    /**
     * La clé suit l'autorisation : un compte reconnecté n'utilise pas l'accès du précédent.
     */
    private function cle(DriveGoogle $drive): string
    {
        return "google_drive_token_{$drive->id}_".sha1((string) $drive->refresh_token);
    }

    /**
     * @return list<array{id: string, nom: string, type: string, modifie_le: ?string, lien: ?string, drive: string, drive_id: int}>
     */
    public function listerFichiers(DriveGoogle $drive, ?string $recherche = null, int $limite = 15): array
    {
        $jeton = $this->obtenirJeton($drive);
        $filtres = ['trashed = false'];

        if (filled($drive->dossier_id) && blank($recherche)) {
            $dossier = str_replace("'", "\\'", $drive->dossier_id);
            $filtres[] = "'{$dossier}' in parents";
        }

        if (filled($recherche)) {
            $terme = str_replace(['\\', "'"], ['\\\\', "\\'"], trim($recherche));
            $filtres[] = "name contains '{$terme}'";
        }

        $reponse = Http::withToken($jeton)
            ->timeout(20)
            ->get('https://www.googleapis.com/drive/v3/files', [
                'q' => implode(' and ', $filtres),
                'pageSize' => max(1, min($limite, 30)),
                'orderBy' => 'modifiedTime desc',
                'fields' => 'files(id,name,mimeType,modifiedTime,webViewLink)',
            ])
            ->throw();

        return collect($reponse->json('files', []))->map(fn (array $f): array => [
            'id' => (string) ($f['id'] ?? ''),
            'nom' => (string) ($f['name'] ?? ''),
            'type' => (string) ($f['mimeType'] ?? ''),
            'modifie_le' => $f['modifiedTime'] ?? null,
            'lien' => $f['webViewLink'] ?? null,
            'drive' => $drive->libelle,
            'drive_id' => $drive->id,
        ])->values()->all();
    }

    public function lireFichier(DriveGoogle $drive, string $fichierId): array
    {
        $jeton = $this->obtenirJeton($drive);
        $meta = Http::withToken($jeton)
            ->timeout(20)
            ->get("https://www.googleapis.com/drive/v3/files/{$fichierId}", [
                'fields' => 'id,name,mimeType,webViewLink',
            ])
            ->throw()
            ->json();

        $mime = (string) ($meta['mimeType'] ?? '');
        if ($mime === 'application/vnd.google-apps.spreadsheet') {
            $contenu = Http::withToken($jeton)->timeout(30)
                ->get("https://www.googleapis.com/drive/v3/files/{$fichierId}/export", ['mimeType' => 'text/csv'])
                ->throw()->body();
        } elseif (str_starts_with($mime, 'application/vnd.google-apps.')) {
            $contenu = Http::withToken($jeton)->timeout(30)
                ->get("https://www.googleapis.com/drive/v3/files/{$fichierId}/export", ['mimeType' => 'text/plain'])
                ->throw()->body();
        } elseif (str_starts_with($mime, 'text/') || $mime === 'application/json') {
            $contenu = Http::withToken($jeton)->timeout(30)
                ->get("https://www.googleapis.com/drive/v3/files/{$fichierId}", ['alt' => 'media'])
                ->throw()->body();
        } else {
            $contenu = "[Fichier binaire ({$mime}) — consultable via le lien Google Drive.]";
        }

        return [
            'id' => (string) ($meta['id'] ?? $fichierId),
            'nom' => (string) ($meta['name'] ?? ''),
            'type' => $mime,
            'lien' => $meta['webViewLink'] ?? null,
            'contenu' => mb_substr($contenu, 0, 20000),
        ];
    }

    /**
     * Fichier à montrer ou à télécharger. Google Docs et Slides arrivent en PDF, Google Sheets en Excel.
     *
     * @return array{nom: string, mime: string, contenu: string}
     */
    public function telecharger(DriveGoogle $drive, string $fichierId, int $tailleMax): array
    {
        $jeton = $this->obtenirJeton($drive);
        $adresse = 'https://www.googleapis.com/drive/v3/files/'.rawurlencode($fichierId);
        $meta = Http::withToken($jeton)->timeout(20)->get($adresse, ['fields' => 'id,name,mimeType,size', 'supportsAllDrives' => 'true'])->throw()->json();

        $mime = (string) ($meta['mimeType'] ?? '');
        $nom = (string) ($meta['name'] ?? 'document');
        if ((int) ($meta['size'] ?? 0) > $tailleMax) {
            throw new RuntimeException('Ce document est trop lourd pour s’ouvrir ici : ouvrez-le dans Google Drive.');
        }

        [$export, $extension] = match ($mime) {
            'application/vnd.google-apps.document', 'application/vnd.google-apps.presentation', 'application/vnd.google-apps.drawing' => ['application/pdf', '.pdf'],
            'application/vnd.google-apps.spreadsheet' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', '.xlsx'],
            default => [null, ''],
        };
        if ($export === null && str_starts_with($mime, 'application/vnd.google-apps.')) {
            throw new RuntimeException('Ce type de fichier Google ne s’ouvre que dans Google Drive.');
        }

        $reponse = $export === null
            ? Http::withToken($jeton)->timeout(60)->get($adresse, ['alt' => 'media', 'supportsAllDrives' => 'true'])
            : Http::withToken($jeton)->timeout(60)->get($adresse.'/export', ['mimeType' => $export]);

        return ['nom' => $nom.$extension, 'mime' => $export ?? $mime, 'contenu' => $reponse->throw()->body()];
    }

    public function creerFichierTexte(DriveGoogle $drive, string $nom, string $contenu): array
    {
        $jeton = $this->obtenirJeton($drive);
        $meta = ['name' => $nom, 'mimeType' => 'text/plain'];
        if (filled($drive->dossier_id)) {
            $meta['parents'] = [$drive->dossier_id];
        }

        $frontiere = 'donald_'.bin2hex(random_bytes(8));
        $corps = "--{$frontiere}\r\n"
            ."Content-Type: application/json; charset=UTF-8\r\n\r\n"
            .json_encode($meta, JSON_UNESCAPED_UNICODE)."\r\n"
            ."--{$frontiere}\r\n"
            ."Content-Type: text/plain; charset=UTF-8\r\n\r\n"
            .$contenu."\r\n"
            ."--{$frontiere}--";

        $reponse = Http::withToken($jeton)
            ->timeout(30)
            ->withBody($corps, "multipart/related; boundary={$frontiere}")
            ->post('https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&fields=id,name,webViewLink')
            ->throw()
            ->json();

        return [
            'id' => (string) ($reponse['id'] ?? ''),
            'nom' => (string) ($reponse['name'] ?? $nom),
            'lien' => $reponse['webViewLink'] ?? null,
            'drive' => $drive->libelle,
        ];
    }
}
