<?php

namespace Modules\Assistant\Support;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Str;
use Modules\Assistant\Models\Message;
use Modules\Assistant\Services\VueFichier;

/**
 * Message tel que la discussion l'affiche : texte mis en forme et fichiers visibles.
 */
final class Presentation
{
    /** Images qu'un navigateur peut afficher sans risque. */
    public const IMAGES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];

    /**
     * @return array{id: int, role: string, contenu: string, html: ?string, fichiers: list<array<string, mixed>>, actions: array<int, array<string, mixed>>, reflexion: ?array<string, mixed>}
     */
    public static function message(Message $message): array
    {
        [$contenu, $anciens] = $message->role === 'user' ? self::separerAnciennesPieces($message->contenu) : [$message->contenu, []];
        $fichiers = collect($message->pieces ?? [])->values()->map(fn (array $piece, int $i): array => self::fichier($message, $piece, $i));
        $connus = $fichiers->pluck('nom')->all();

        return [
            'id' => $message->id,
            'role' => $message->role,
            'contenu' => $contenu,
            'html' => $message->role === 'assistant' ? self::html($contenu) : null,
            'fichiers' => [...$fichiers->all(), ...array_values(array_filter($anciens, fn (array $f): bool => ! in_array($f['nom'], $connus, true)))],
            'actions' => $message->actions ?? [],
            'reflexion' => self::reflexion($message),
        ];
    }

    /**
     * @return ?array{lignes: list<array{type: string, texte: string}>, secondes: int}
     */
    private static function reflexion(Message $message): ?array
    {
        try {
            return $message->reflexion;
        } catch (DecryptException) {
            // Clé de l'application changée : la discussion reste lisible, sans la réflexion.
            return null;
        }
    }

    /**
     * Markdown rendu côté serveur : tout HTML est neutralisé, aucun lien dangereux.
     */
    public static function html(string $texte): string
    {
        $html = Str::markdown($texte, [
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
            'renderer' => ['soft_break' => "<br>\n"],
        ]);

        return str_replace('<a href="http', '<a target="_blank" rel="noopener noreferrer" href="http', $html);
    }

    /**
     * @param  array{nom: string, chemin: string, mime: string, taille?: int, lecture?: string, probleme?: string}  $piece
     * @return array<string, mixed>
     */
    private static function fichier(Message $message, array $piece, int $indice): array
    {
        $image = in_array($piece['mime'], self::IMAGES, true) || isset($piece['lecture']);
        $vue = isset($piece['lecture']) ? 'image' : VueFichier::de($piece['nom'], $piece['mime'], $piece['taille'] ?? null);

        return [
            'nom' => $piece['nom'],
            'famille' => TypeFichier::famille($piece['nom'], $piece['mime']),
            'extension' => strtoupper(TypeFichier::extension($piece['nom'])) ?: 'FICHIER',
            'taille' => isset($piece['taille']) ? TypeFichier::tailleAffichee($piece['taille']) : null,
            'probleme' => $piece['probleme'] ?? null,
            'url' => route('assistant.fichier', ['message' => $message->id, 'indice' => $indice]),
            'page' => TypeFichier::estPage($piece['nom']) ? route('assistant.fichier', ['message' => $message->id, 'indice' => $indice, 'apercu' => 1]) : null,
            'apercu' => $image ? route('assistant.fichier', ['message' => $message->id, 'indice' => $indice, 'apercu' => 1]) : null,
            // Ouverture dans le volet de droite ; null : téléchargement seulement.
            'vue' => $vue,
            'voir' => in_array($vue, ['image', 'page'], true) ? route('assistant.fichier', ['message' => $message->id, 'indice' => $indice, 'apercu' => 1]) : null,
        ];
    }

    /**
     * Avant cette version, la liste des fichiers et leur texte étaient collés au message : on n'affiche que leurs noms.
     *
     * @return array{0: string, 1: list<array<string, mixed>>}
     */
    private static function separerAnciennesPieces(string $contenu): array
    {
        $morceaux = preg_split('/(?:^|\n\n)Pièces jointes envoyées :\n(?=- )/u', $contenu, 2);
        if ($morceaux === false || count($morceaux) < 2) {
            return [$contenu, []];
        }

        preg_match_all('/^- (.+) \(([\w.+-]+\/[\w.+-]+), (\d+) Ko[^\n]*\)$/mu', $morceaux[1], $lignes, PREG_SET_ORDER);

        return [trim($morceaux[0]), array_map(fn (array $ligne): array => [
            'nom' => $ligne[1],
            'famille' => TypeFichier::famille($ligne[1], $ligne[2]),
            'extension' => strtoupper(TypeFichier::extension($ligne[1])) ?: 'FICHIER',
            'taille' => $ligne[3].' Ko',
            'probleme' => null,
            'url' => null,
            'page' => null,
            'apercu' => null,
            'vue' => null,
            'voir' => null,
        ], $lignes)];
    }
}
