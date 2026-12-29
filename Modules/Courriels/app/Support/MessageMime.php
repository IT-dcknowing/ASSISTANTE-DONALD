<?php

namespace Modules\Courriels\Support;

use Illuminate\Support\Carbon;
use Throwable;
use ValueError;

/**
 * Lecture d'un message RFC 822 / MIME : en-têtes décodés (RFC 2047), corps
 * texte en UTF-8 (text/plain de préférence, sinon HTML converti en texte).
 * Les pièces jointes en sont extraites à part (piecesJointes).
 */
class MessageMime
{
    /** Longueur maximale du corps conservé (caractères). */
    private const CORPS_MAX = 20000;

    /**
     * @return array{message_id: ?string, expediteur_nom: ?string, expediteur_email: string, repondre_a: ?string, destinataires: ?string, sujet: ?string, recu_le: ?Carbon, corps: string, automatique: bool}
     */
    public static function analyser(string $brut): array
    {
        [$entetes, $corps] = self::separer($brut);
        [$nom, $email] = self::adresse(self::decoder($entetes['from'] ?? ''));
        [, $repondreA] = self::adresse(self::decoder($entetes['reply-to'] ?? ''));

        return [
            'message_id' => isset($entetes['message-id']) ? mb_substr(self::versUtf8(trim($entetes['message-id']), null), 0, 255) : null,
            'expediteur_nom' => $nom !== null ? mb_substr($nom, 0, 255) : null,
            'expediteur_email' => mb_substr($email, 0, 255),
            'repondre_a' => $repondreA !== 'inconnu' && $repondreA !== $email ? mb_substr($repondreA, 0, 255) : null,
            'destinataires' => isset($entetes['to']) ? mb_substr(self::decoder($entetes['to']), 0, 2000) : null,
            'sujet' => isset($entetes['subject']) ? mb_substr(self::decoder($entetes['subject']), 0, 500) : null,
            'recu_le' => self::date($entetes['date'] ?? null),
            'corps' => mb_substr(self::nettoyer(self::texte($entetes, $corps)), 0, self::CORPS_MAX),
            'automatique' => self::estAutomatique($entetes),
        ];
    }

    /**
     * En-têtes d'un message envoyé (son texte n'est pas lu).
     *
     * @return array{en_reponse_a: ?string, destinataires: ?string, sujet: ?string, envoye_le: ?Carbon}
     */
    public static function analyserEnvoye(string $brut): array
    {
        [$entetes] = self::separer($brut);
        $references = trim(($entetes['in-reply-to'] ?? '').' '.($entetes['references'] ?? ''));
        $destinataires = trim(self::decoder($entetes['to'] ?? '').', '.self::decoder($entetes['cc'] ?? ''), ', ');

        return [
            'en_reponse_a' => $references !== '' ? mb_substr(self::versUtf8($references, null), 0, 10000) : null,
            'destinataires' => $destinataires !== '' ? mb_substr($destinataires, 0, 2000) : null,
            'sujet' => isset($entetes['subject']) ? mb_substr(self::decoder($entetes['subject']), 0, 500) : null,
            'envoye_le' => self::date($entetes['date'] ?? null),
        ];
    }

    /**
     * Envoi en nombre ou automatique (infolettre, liste, logiciel), d'après les en-têtes.
     *
     * @param  array<string, string>  $entetes
     */
    private static function estAutomatique(array $entetes): bool
    {
        return isset($entetes['list-unsubscribe'])
            || isset($entetes['list-id'])
            || in_array(strtolower($entetes['precedence'] ?? ''), ['bulk', 'list', 'junk'], true)
            || ! in_array(strtolower($entetes['auto-submitted'] ?? 'no'), ['', 'no'], true);
    }

    /**
     * Extrait les pièces jointes d'un message MIME (nom, type, taille, contenu binaire).
     *
     * @return list<array{nom: string, type: string, taille: int, contenu: string}>
     */
    public static function piecesJointes(string $brut): array
    {
        [$entetes, $corps] = self::separer($brut);

        return self::collecterPieces($entetes, $corps);
    }

    /**
     * @param  array<string, string>  $entetes
     * @return list<array{nom: string, type: string, taille: int, contenu: string}>
     */
    private static function collecterPieces(array $entetes, string $corps, int $profondeur = 0): array
    {
        [$type, $parametres] = self::typeContenu($entetes['content-type'] ?? 'text/plain');

        if (str_starts_with($type, 'multipart/') && isset($parametres['boundary']) && $profondeur < 10) {
            $pieces = [];
            foreach (self::decouper($corps, $parametres['boundary']) as $partie) {
                [$sousEntetes, $sousCorps] = self::separer($partie);
                $pieces = array_merge($pieces, self::collecterPieces($sousEntetes, $sousCorps, $profondeur + 1));
            }

            return $pieces;
        }

        [, $dispParams] = self::typeContenu($entetes['content-disposition'] ?? '');
        $estAttachement = str_starts_with(strtolower($entetes['content-disposition'] ?? ''), 'attachment');
        $nomBrut = $dispParams['filename'] ?? $parametres['name'] ?? null;

        if (! $estAttachement && ($nomBrut === null || in_array($type, ['text/plain', 'text/html'], true))) {
            return [];
        }

        $contenu = match (strtolower(trim($entetes['content-transfer-encoding'] ?? ''))) {
            'base64' => (string) base64_decode((string) preg_replace('/\s+/', '', $corps)),
            'quoted-printable' => quoted_printable_decode($corps),
            default => $corps,
        };

        if ($contenu === '' || strlen($contenu) > 15_000_000) {
            return [];
        }

        $nom = self::decoder((string) ($nomBrut ?: 'piece-jointe.bin'));

        return [[
            'nom' => mb_substr($nom, 0, 180),
            'type' => $type,
            'taille' => strlen($contenu),
            'contenu' => $contenu,
        ]];
    }

    /**
     * Sépare les en-têtes (dépliés, noms en minuscules) du corps.
     *
     * @return array{0: array<string, string>, 1: string}
     */
    public static function separer(string $brut): array
    {
        $brut = str_replace("\r\n", "\n", $brut);
        $position = strpos($brut, "\n\n");
        $bloc = $position === false ? $brut : substr($brut, 0, $position);
        $corps = $position === false ? '' : substr($brut, $position + 2);

        $entetes = [];
        foreach (explode("\n", (string) preg_replace("/\n[ \t]+/", ' ', $bloc)) as $ligne) {
            if (preg_match('/^([A-Za-z0-9-]+):\s*(.*)$/', $ligne, $m)) {
                $entetes[strtolower($m[1])] ??= trim($m[2]);
            }
        }

        return [$entetes, $corps];
    }

    /**
     * Décode un en-tête encodé (=?UTF-8?B?…?=, =?ISO-8859-1?Q?…?=).
     */
    public static function decoder(string $valeur): string
    {
        if (! str_contains($valeur, '=?')) {
            return self::versUtf8($valeur, null);
        }

        $decode = @iconv_mime_decode($valeur, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');

        return self::versUtf8($decode !== false ? $decode : mb_decode_mimeheader($valeur), null);
    }

    /**
     * @return array{0: ?string, 1: string}
     */
    private static function adresse(string $valeur): array
    {
        if (preg_match('/^(.*?)<([^>]+)>/', $valeur, $m)) {
            $nom = trim(trim($m[1]), "\"' ");

            return [$nom !== '' ? $nom : null, strtolower(trim($m[2]))];
        }

        if (preg_match('/[^\s<>"]+@[^\s<>"]+/', $valeur, $m)) {
            return [null, strtolower($m[0])];
        }

        return [null, 'inconnu'];
    }

    private static function date(?string $valeur): ?Carbon
    {
        if (blank($valeur)) {
            return null;
        }

        try {
            $date = Carbon::parse((string) preg_replace('/\s*\([^)]*\)\s*$/', '', $valeur))->setTimezone(config('app.timezone'));

            // Une date fantaisiste (1970, 2099) sort des limites de la base et fausserait le classement.
            return $date->year >= 1990 && $date->lte(now()->addDays(2)) ? $date : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Texte lisible d'une partie (récursif pour multipart/*).
     *
     * @param  array<string, string>  $entetes
     */
    private static function texte(array $entetes, string $corps): string
    {
        $parties = self::feuilles($entetes, $corps);

        foreach (['text/plain', 'text/html'] as $type) {
            foreach ($parties as $partie) {
                if ($partie['type'] === $type && trim($partie['texte']) !== '') {
                    return $type === 'text/html' ? self::htmlVersTexte($partie['texte']) : $partie['texte'];
                }
            }
        }

        return '';
    }

    /**
     * Parties finales texte (hors pièces jointes), décodées en UTF-8.
     *
     * @param  array<string, string>  $entetes
     * @return list<array{type: string, texte: string}>
     */
    private static function feuilles(array $entetes, string $corps, int $profondeur = 0): array
    {
        [$type, $parametres] = self::typeContenu($entetes['content-type'] ?? 'text/plain');

        if (str_starts_with($type, 'multipart/') && isset($parametres['boundary']) && $profondeur < 10) {
            $feuilles = [];
            foreach (self::decouper($corps, $parametres['boundary']) as $partie) {
                [$sousEntetes, $sousCorps] = self::separer($partie);
                $feuilles = array_merge($feuilles, self::feuilles($sousEntetes, $sousCorps, $profondeur + 1));
            }

            return $feuilles;
        }

        $pieceJointe = str_starts_with(strtolower($entetes['content-disposition'] ?? ''), 'attachment');
        if ($pieceJointe || ! in_array($type, ['text/plain', 'text/html'], true)) {
            return [];
        }

        $contenu = match (strtolower(trim($entetes['content-transfer-encoding'] ?? ''))) {
            'base64' => (string) base64_decode((string) preg_replace('/\s+/', '', $corps)),
            'quoted-printable' => quoted_printable_decode($corps),
            default => $corps,
        };

        return [['type' => $type, 'texte' => self::versUtf8($contenu, $parametres['charset'] ?? null)]];
    }

    /**
     * @return array{0: string, 1: array<string, string>}
     */
    private static function typeContenu(string $valeur): array
    {
        $morceaux = explode(';', $valeur, 2);
        $parametres = [];

        preg_match_all('/([a-zA-Z0-9*-]+)\s*=\s*(?:"((?:[^"\\\\]|\\\\.)*)"|([^;\s]+))/', $morceaux[1] ?? '', $trouves, PREG_SET_ORDER);
        foreach ($trouves as $p) {
            $parametres[strtolower($p[1])] = ($p[2] ?? '') !== '' ? stripslashes($p[2]) : ($p[3] ?? '');
        }

        return [strtolower(trim($morceaux[0])), $parametres];
    }

    /**
     * @return list<string>
     */
    private static function decouper(string $corps, string $frontiere): array
    {
        // Par positions plutôt que ligne à ligne : un message de 15 Mo tient en mémoire.
        $corps = str_replace("\r\n", "\n", $corps);
        preg_match_all('/^--'.preg_quote($frontiere, '/').'(--)?[ \t]*$/m', $corps, $marques, PREG_OFFSET_CAPTURE);

        $parties = [];
        foreach ($marques[0] as $rang => [$ligne, $position]) {
            if (($marques[1][$rang][0] ?? '') === '--') {
                break;
            }
            $debut = $position + strlen($ligne) + 1;
            $fin = $marques[0][$rang + 1][1] ?? strlen($corps);
            $parties[] = $debut < $fin ? substr($corps, $debut, $fin - $debut) : '';
        }

        return $parties;
    }

    private static function versUtf8(string $texte, ?string $jeu): string
    {
        $jeu = strtoupper(trim((string) $jeu, "\"' "));

        if ($jeu !== '' && ! in_array($jeu, ['UTF-8', 'UTF8', 'US-ASCII'], true)) {
            try {
                return mb_scrub(mb_convert_encoding($texte, 'UTF-8', $jeu === 'ISO-8859-1' ? 'Windows-1252' : $jeu), 'UTF-8');
            } catch (ValueError) {
                // Jeu inconnu : on tente ci-dessous.
            }
        }

        return mb_check_encoding($texte, 'UTF-8') ? $texte : mb_convert_encoding($texte, 'UTF-8', 'Windows-1252');
    }

    public static function htmlVersTexte(string $html): string
    {
        $html = (string) preg_replace('#<(style|script|head)\b[^>]*>.*?</\1>#is', '', $html);
        $html = (string) preg_replace('#<br\s*/?>|</(p|div|tr|li|h[1-6])>#i', "\n", $html);

        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private static function nettoyer(string $texte): string
    {
        $texte = str_replace(["\r\n", "\r", "\u{00A0}"], ["\n", "\n", ' '], $texte);
        $texte = (string) preg_replace('/[ \t]+/', ' ', $texte);
        $texte = (string) preg_replace("/ *\n */", "\n", $texte);

        return trim((string) preg_replace("/\n{3,}/", "\n\n", $texte));
    }
}
