<?php

namespace Modules\Assistant\Support;

use Illuminate\Support\Str;

/**
 * Famille d'un fichier (icône, couleur, façon de le lire) et règles de nommage.
 */
final class TypeFichier
{
    /** @var array<string, list<string>> */
    private const FAMILLES = [
        'pdf' => ['pdf'],
        'image' => ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'tif', 'tiff', 'heic', 'heif', 'svg'],
        'tableur' => ['xlsx', 'xls', 'xlsm', 'xlsb', 'ods', 'csv', 'tsv'],
        'document' => ['docx', 'doc', 'odt', 'rtf'],
        'presentation' => ['pptx', 'ppt', 'odp'],
        'texte' => ['txt', 'md', 'log', 'json', 'xml', 'html', 'htm', 'yml', 'yaml', 'ini', 'sql', 'php', 'js', 'ts', 'css', 'py', 'kt', 'java'],
        'audio' => ['mp3', 'm4a', 'wav', 'ogg', 'oga', 'opus', 'aac', 'flac', 'amr', 'weba'],
        'video' => ['mp4', 'mov', 'webm', 'mkv', 'avi', '3gp', 'm4v'],
        'archive' => ['zip', 'rar', '7z', 'tar', 'gz'],
        'courriel' => ['eml', 'msg'],
    ];

    /** Programmes : jamais acceptés, même s'ils ne seraient pas exécutés. */
    private const REFUSES = ['exe', 'dll', 'msi', 'bat', 'cmd', 'com', 'scr', 'pif', 'cpl', 'ps1', 'vbs', 'vbe', 'wsf', 'hta', 'lnk', 'jar', 'apk', 'ipa', 'dmg', 'pkg', 'deb', 'rpm', 'phar'];

    public static function extension(string $nom): string
    {
        return strtolower(pathinfo($nom, PATHINFO_EXTENSION));
    }

    public static function famille(string $nom, string $mime = ''): string
    {
        $extension = self::extension($nom);
        foreach (self::FAMILLES as $famille => $extensions) {
            if (in_array($extension, $extensions, true)) {
                return $famille;
            }
        }

        return match (true) {
            $mime === 'application/pdf' => 'pdf',
            str_starts_with($mime, 'image/') => 'image',
            str_starts_with($mime, 'audio/') => 'audio',
            str_starts_with($mime, 'video/') => 'video',
            str_starts_with($mime, 'text/') => 'texte',
            default => 'autre',
        };
    }

    /**
     * Dessin de cette famille dans la barre d'icônes de l'application.
     */
    public static function icone(string $famille): string
    {
        return match ($famille) {
            'image' => 'image',
            'audio', 'video' => 'son',
            'tableur' => 'tableau',
            'archive' => 'dossier',
            'courriel' => 'mail',
            default => 'rapports',
        };
    }

    public static function estRefuse(string $nom): bool
    {
        return in_array(self::extension($nom), self::REFUSES, true);
    }

    /**
     * Page web, à ouvrir dans l'aperçu isolé.
     */
    public static function estPage(string $nom): bool
    {
        return in_array(self::extension($nom), ['html', 'htm'], true);
    }

    /**
     * Extension gardée sur le disque privé : seulement si elle est connue.
     */
    public static function extensionSure(string $nom): string
    {
        $extension = self::extension($nom);

        return $extension !== '' && in_array($extension, array_merge(...array_values(self::FAMILLES)), true) && ! in_array($extension, ['php', 'html', 'htm', 'svg'], true)
            ? '.'.$extension
            : '';
    }

    /**
     * Nom sans chemin ni caractère interdit, extension conservée.
     */
    public static function nomSur(string $nom): string
    {
        $nom = trim((string) preg_replace('/[^\pL\pN._()\' -]+/u', '-', basename(str_replace('\\', '/', mb_scrub($nom)))), ' .-');
        if ($nom === '') {
            return 'fichier';
        }

        $extension = pathinfo($nom, PATHINFO_EXTENSION);

        return mb_strlen($nom) <= 120 ? $nom : Str::limit(pathinfo($nom, PATHINFO_FILENAME), 110, '').($extension !== '' ? '.'.Str::limit($extension, 9, '') : '');
    }

    public static function tailleAffichee(int $octets): string
    {
        return match (true) {
            $octets >= 1048576 => number_format($octets / 1048576, 1, ',', ' ').' Mo',
            $octets >= 1024 => number_format($octets / 1024, 0, ',', ' ').' Ko',
            default => $octets.' o',
        };
    }
}
