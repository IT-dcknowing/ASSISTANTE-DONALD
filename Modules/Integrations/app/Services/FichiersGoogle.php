<?php

namespace Modules\Integrations\Services;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Modules\Administration\Models\DriveGoogle;
use Modules\Core\Support\Configuration;
use Modules\Integrations\Exceptions\RemplissageImpossible;
use Modules\Integrations\Models\Remplissage;
use Modules\Integrations\Support\ClasseurXlsx;
use RuntimeException;

/**
 * Classeurs rangés dans Google Drive : les trouver, les lire et y écrire, avec
 * l'autorisation déjà donnée au Drive (aucune permission de plus).
 *
 * @phpstan-import-type Modif from Remplissage
 */
class FichiersGoogle
{
    public const FEUILLE = 'application/vnd.google-apps.spreadsheet';

    public const EXCEL = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private const MACROS = 'application/vnd.ms-excel.sheet.macroenabled.12';

    /** Limite de Google pour un envoi simple, en une requête. */
    private const OCTETS_MAX = 5_000_000;

    private const DRIVE = 'https://www.googleapis.com/drive/v3/files/';

    private const SHEETS = 'https://sheets.googleapis.com/v4/spreadsheets/';

    private const CHAMPS = 'id,name,mimeType,webViewLink,size,md5Checksum,headRevisionId,trashed,capabilities(canEdit)';

    public function __construct(private ClientGoogleDrive $client) {}

    /**
     * Identifiant du fichier dans une adresse Google Drive ou Google Sheets.
     */
    public static function identifiant(string $adresse): ?string
    {
        return preg_match('~^(?:https?://)?(?:docs|drive)\.google\.com/(?:a/[^/\s]+/)?(?:[a-z]+/(?:u/\d+/)?d/|open\?(?:[^\s#]*&)?id=|uc\?(?:[^\s#]*&)?id=)([\w-]{10,})~i', trim($adresse), $m) === 1 ? $m[1] : null;
    }

    /**
     * Le fichier et le compte qui peut l'ouvrir : chaque compte relié est essayé.
     *
     * @return array{drive: DriveGoogle, meta: array<string, mixed>}
     */
    public function trouver(string $id): array
    {
        $drives = DriveGoogle::query()->where('actif', true)->orderBy('id')->get();
        if ($drives->isEmpty()) {
            throw new RemplissageImpossible('Google Drive : '.mb_strtolower(Configuration::PAS_TERMINEE).', aucun compte n’est relié.');
        }

        $lecture = null;
        $raisons = [];
        foreach ($drives as $drive) {
            try {
                $reponse = $this->requete($drive)->get(self::DRIVE.$id, ['fields' => self::CHAMPS, 'supportsAllDrives' => 'true']);
            } catch (RuntimeException|ConnectionException $exception) {
                $raisons[] = $exception instanceof ConnectionException ? 'Google ne répond pas pour le moment.' : $exception->getMessage();

                continue;
            }
            if ($reponse->failed() || $reponse->json('trashed') === true) {
                continue;
            }
            $trouve = ['drive' => $drive, 'meta' => (array) $reponse->json()];
            if ($reponse->json('capabilities.canEdit') === true) {
                return $trouve;
            }
            $lecture ??= $trouve;
        }

        if ($lecture !== null) {
            throw new RemplissageImpossible("« {$lecture['meta']['name']} » est ouvert en lecture seule pour ".($lecture['drive']->email ?: $lecture['drive']->libelle).'. Demandez au propriétaire du fichier de donner le droit de modification à ce compte.');
        }
        throw new RemplissageImpossible($raisons !== [] ? $raisons[0] : 'Aucun compte Google relié ne peut ouvrir ce fichier ('.$drives->map(fn (DriveGoogle $d): string => $d->email ?: $d->libelle)->join(', ').'). Partagez-le avec l’un d’eux, avec le droit de modification.');
    }

    /**
     * Classeurs dont le nom contient ces mots, dans tous les comptes reliés.
     *
     * @return list<array{id: string, nom: string, lien: ?string, compte: string}>
     */
    public function chercher(string $nom): array
    {
        $terme = str_replace(['\\', "'"], ['\\\\', "\\'"], trim($nom));
        $types = implode(' or ', array_map(fn (string $t): string => "mimeType = '{$t}'", [self::FEUILLE, self::EXCEL, self::MACROS]));
        $trouves = [];
        foreach (DriveGoogle::query()->where('actif', true)->orderBy('id')->get() as $drive) {
            try {
                $reponse = $this->requete($drive)->get(rtrim(self::DRIVE, '/'), [
                    'q' => "trashed = false and name contains '{$terme}' and ({$types})", 'pageSize' => 10, 'orderBy' => 'modifiedTime desc',
                    'fields' => 'files(id,name,webViewLink)', 'supportsAllDrives' => 'true', 'includeItemsFromAllDrives' => 'true',
                ]);
            } catch (RuntimeException|ConnectionException) {
                continue;
            }
            foreach ($reponse->ok() ? (array) $reponse->json('files', []) : [] as $f) {
                $trouves[$f['id']] ??= ['id' => (string) $f['id'], 'nom' => (string) $f['name'], 'lien' => $f['webViewLink'] ?? null, 'compte' => $drive->email ?: $drive->libelle];
            }
        }

        return array_values($trouves);
    }

    /**
     * Refuse ce qui n'est pas un classeur, avant toute dépense.
     *
     * @param  array<string, mixed>  $meta
     * @return 'drive'|'sheet'
     */
    public function genre(array $meta): string
    {
        $mime = strtolower((string) $meta['mimeType']);
        if ($mime === self::FEUILLE) {
            return 'sheet';
        }
        if (! in_array($mime, [self::EXCEL, self::MACROS], true)) {
            throw new RemplissageImpossible("« {$meta['name']} » n’est ni un fichier Excel (.xlsx) ni une feuille Google : je ne sais pas encore le remplir sur place. Joignez-le ici, je peux en préparer une version remplie.");
        }
        if ((int) ($meta['size'] ?? 0) > self::OCTETS_MAX) {
            throw new RemplissageImpossible("« {$meta['name']} » dépasse 5 Mo : il est trop lourd pour être remplacé dans le Drive. Joignez-le ici.");
        }

        return 'drive';
    }

    /**
     * Contenu Excel du fichier ; une feuille Google est exportée telle quelle.
     */
    public function telecharger(DriveGoogle $drive, string $id, string $genre): string
    {
        return $this->appeler($genre === 'sheet'
            ? fn (): Response => $this->requete($drive, 60)->get(self::DRIVE.$id.'/export', ['mimeType' => self::EXCEL])
            : fn (): Response => $this->requete($drive, 60)->get(self::DRIVE.$id, ['alt' => 'media', 'supportsAllDrives' => 'true']))->body();
    }

    /**
     * Remplace le contenu du fichier : même adresse, mêmes partages, et Google garde
     * la version d'avant dans l'historique.
     *
     * @return ?string Empreinte de la nouvelle version
     */
    public function deposer(DriveGoogle $drive, string $id, string $contenu, string $mime, ?string $versionAvant = null): ?string
    {
        if (strlen($contenu) > self::OCTETS_MAX) {
            throw new RemplissageImpossible('Le fichier rempli dépasse 5 Mo : il n’a pas été remplacé dans le Drive.');
        }
        if ($versionAvant !== null) {
            // Sans cela, Google peut effacer l'ancienne version au bout de 30 jours. Une copie est de toute façon gardée ici.
            rescue(fn () => $this->requete($drive)->patch(self::DRIVE.$id."/revisions/{$versionAvant}", ['keepForever' => true]), report: false);
        }

        return $this->appeler(fn (): Response => $this->requete($drive, 90)->withBody($contenu, $mime)
            ->patch("https://www.googleapis.com/upload/drive/v3/files/{$id}?uploadType=media&supportsAllDrives=true&fields=id,md5Checksum"), ecriture: true)->json('md5Checksum');
    }

    public function empreinte(DriveGoogle $drive, string $id): ?string
    {
        return $this->appeler(fn (): Response => $this->requete($drive)->get(self::DRIVE.$id, ['fields' => self::CHAMPS, 'supportsAllDrives' => 'true']))->json('md5Checksum');
    }

    /**
     * Numéros des onglets d'une feuille Google, par nom.
     *
     * @return array<string, int>
     */
    public function onglets(DriveGoogle $drive, string $id): array
    {
        $reponse = $this->appeler(fn (): Response => $this->requete($drive)->get(self::SHEETS.$id, ['fields' => 'sheets.properties(sheetId,title)']));

        return collect((array) $reponse->json('sheets'))->mapWithKeys(fn (array $s): array => [(string) $s['properties']['title'] => (int) ($s['properties']['sheetId'] ?? 0)])->all();
    }

    /**
     * Écrit les cases d'une feuille Google en une seule fois : toutes, ou aucune.
     *
     * @param  list<Modif>  $modifs
     * @param  bool  $avant  Remettre ce que les cases contenaient
     */
    public function ecrire(DriveGoogle $drive, string $id, array $modifs, bool $avant = false): void
    {
        $onglets = $this->onglets($drive, $id);
        $demandes = [];
        foreach ($modifs as $modif) {
            $onglet = $onglets[$modif['feuille']] ?? throw new RemplissageImpossible("L’onglet « {$modif['feuille']} » n’existe plus dans cette feuille.");
            [$colonne, $ligne] = ClasseurXlsx::position($modif['cellule']);
            $case = $avant ? self::caseDAvant($modif) : self::caseEcrite($modif);
            $demandes[] = ['updateCells' => [
                'range' => ['sheetId' => $onglet, 'startRowIndex' => $ligne - 1, 'endRowIndex' => $ligne, 'startColumnIndex' => $colonne - 1, 'endColumnIndex' => $colonne],
                'rows' => [['values' => [$case === [] ? (object) [] : $case]]],
                // Seul le contenu change ; le format de nombre, uniquement quand la case n'en avait pas.
                'fields' => 'userEnteredValue'.(self::formatPose($modif) !== null ? ',userEnteredFormat.numberFormat' : ''),
            ]];
        }

        $this->appeler(fn (): Response => $this->requete($drive, 60)->post(self::SHEETS.$id.':batchUpdate', ['requests' => $demandes]), ecriture: true);
    }

    /**
     * @param  Modif  $modif
     * @return array<string, mixed>
     */
    private static function caseEcrite(array $modif): array
    {
        $valeur = match ($modif['type']) {
            'nombre', 'pourcentage' => ['numberValue' => (float) $modif['valeur']],
            'booleen' => ['boolValue' => (bool) $modif['valeur']],
            'date' => ['numberValue' => self::serie((string) $modif['valeur'])],
            default => ['stringValue' => (string) $modif['valeur']],
        };
        $format = self::formatPose($modif);

        return ['userEnteredValue' => $valeur] + ($format !== null ? ['userEnteredFormat' => ['numberFormat' => $format]] : []);
    }

    /**
     * @param  Modif  $modif
     * @return array<string, mixed>
     */
    private static function caseDAvant(array $modif): array
    {
        $brut = $modif['avant']['brut'];

        return match ($modif['avant']['type']) {
            'vide' => [],
            'nombre' => ['userEnteredValue' => ['numberValue' => (float) $brut]],
            'date' => ['userEnteredValue' => is_numeric($brut) ? ['numberValue' => (float) $brut] : ['stringValue' => $brut]],
            'booleen' => ['userEnteredValue' => ['boolValue' => $brut === '1']],
            default => ['userEnteredValue' => ['stringValue' => $brut]],
        };
    }

    /**
     * @param  Modif  $modif
     * @return ?array{type: string, pattern: string}
     */
    private static function formatPose(array $modif): ?array
    {
        return match (true) {
            $modif['type'] === 'date' && $modif['format'] !== 'date' => ['type' => 'DATE', 'pattern' => 'dd/mm/yyyy'],
            $modif['type'] === 'pourcentage' && $modif['format'] !== 'pourcentage' => ['type' => 'PERCENT', 'pattern' => '0.##%'],
            default => null,
        };
    }

    private static function serie(string $jour): int
    {
        return (int) (new \DateTimeImmutable('1899-12-30'))->diff(new \DateTimeImmutable($jour))->format('%r%a');
    }

    private function requete(DriveGoogle $drive, int $delai = 20): PendingRequest
    {
        return Http::withToken($this->client->obtenirJeton($drive))->timeout($delai);
    }

    /**
     * @param  Closure(): Response  $requete
     */
    private function appeler(Closure $requete, bool $ecriture = false): Response
    {
        try {
            $reponse = $requete();
        } catch (ConnectionException) {
            throw new RemplissageImpossible($ecriture
                ? 'Google n’a pas répondu à temps : l’écriture a pu passer ou non. Ouvrez le fichier pour vérifier avant de me redemander.'
                : 'Google ne répond pas pour le moment. Réessayez dans quelques minutes.');
        }
        if ($reponse->successful()) {
            return $reponse;
        }

        $message = (string) $reponse->json('error.message');
        $details = (string) json_encode($reponse->json('error'));
        throw new RemplissageImpossible(match (true) {
            str_contains($details, 'SERVICE_DISABLED') || str_contains($details, 'accessNotConfigured') => 'Feuilles Google : '.mb_strtolower(Configuration::PAS_TERMINEE).'. Il faut activer « Google Sheets API » dans le projet Google Cloud de Donalde (API et services, Bibliothèque), puis attendre quelques minutes. Rien à reconnecter.',
            str_contains($details, 'SCOPE_INSUFFICIENT') || str_contains($details, 'insufficientPermissions') => 'L’autorisation donnée à ce compte ne permet pas d’écrire. Reconnectez le Drive depuis Connexions, puis redemandez.',
            str_contains(mb_strtolower($message), 'protected') => 'Une de ces cases est protégée dans la feuille Google : rien n’a été écrit.',
            str_contains($details, 'exportSizeLimitExceeded') => 'Cette feuille Google est trop grande pour être lue ici.',
            in_array($reponse->status(), [401, 403, 404], true) => 'Google refuse l’accès à ce fichier (réponse '.$reponse->status().'). Vérifiez qu’il est partagé avec le compte relié, avec le droit de modification.',
            default => 'Google a refusé l’opération (réponse '.$reponse->status().'). Rien n’a été écrit.',
        });
    }
}
