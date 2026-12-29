<?php

namespace Modules\Assistant\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Avancement d'une réponse préparée après l'envoi du message : la page le
 * relit régulièrement, et le retrouve même après avoir été fermée.
 */
class SuiviReponse
{
    /** Sans nouvelle étape pendant ce délai, la réponse est considérée comme interrompue. */
    private const SILENCE_MAX = 900;

    private ?int $message = null;

    private int $debut = 0;

    public function demarrer(int $message): void
    {
        $this->message = $message;
        $this->debut = time();
        $this->etape('Donalde lit votre message');
    }

    /**
     * Note l'étape en cours ; sans effet quand personne ne suit la réponse.
     */
    public function etape(string $texte): void
    {
        if ($this->message !== null) {
            Cache::put(self::cle($this->message), ['etape' => $texte, 'debut' => $this->debut], self::SILENCE_MAX);
        }
    }

    public function terminer(): void
    {
        if ($this->message !== null) {
            Cache::forget(self::cle($this->message));
            $this->message = null;
        }
    }

    /**
     * @return ?array{etape: string, debut: int}
     */
    public function lire(int $message): ?array
    {
        return Cache::get(self::cle($message));
    }

    private static function cle(int $message): string
    {
        return 'donald.reponse.'.$message;
    }
}
