<?php

namespace Modules\Core\Support;

use Illuminate\Support\Str;

/**
 * Signature posée sur les mails de code que Donalde envoie : si la boîte qui
 * les reçoit est aussi lue par Donalde, ils ne sont ni rangés, ni résumés, ni
 * annoncés. Signée, pour que personne ne puisse cacher un message avec.
 */
final class MarqueInterne
{
    public const ENTETE = 'X-Donalde-Interne';

    public static function creer(): string
    {
        $hasard = Str::lower(Str::random(24));

        return $hasard.'.'.self::signer($hasard);
    }

    /**
     * @param  string  $brut  message complet, en-têtes compris
     */
    public static function reconnaitre(string $brut): bool
    {
        $entetes = (string) preg_split('/\r?\n\r?\n/', $brut, 2)[0];
        if (preg_match('/^'.self::ENTETE.':\s*([a-z0-9]{24})\.([a-f0-9]{64})\s*$/mi', $entetes, $trouve) !== 1) {
            return false;
        }

        return hash_equals(self::signer($trouve[1]), $trouve[2]);
    }

    private static function signer(string $hasard): string
    {
        return hash_hmac('sha256', 'mail-interne|'.$hasard, (string) config('app.key'));
    }
}
