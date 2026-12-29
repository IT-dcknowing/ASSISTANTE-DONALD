<?php

namespace Modules\Assistant\Services;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * Avancement d'une réponse préparée après l'envoi du message : la page le
 * relit régulièrement, et le retrouve même après avoir été fermée.
 */
class SuiviReponse
{
    /** Sans nouvelle étape pendant ce délai, la réponse est considérée comme interrompue. */
    private const SILENCE_MAX = 900;

    /** Pendant l'écriture d'une pensée, une note toutes les 0,4 s suffit à la page. */
    private const RYTHME = 0.4;

    private ?int $message = null;

    private int $debut = 0;

    private string $etape = '';

    /** @var list<array{type: string, texte: string}> */
    private array $fil = [];

    private float $noteLe = 0;

    public function demarrer(int $message): void
    {
        $this->message = $message;
        $this->debut = time();
        $this->fil = [];
        $this->etape('Je lis votre message');
    }

    /** Une page attend-elle cette réponse ? */
    public function estSuivie(): bool
    {
        return $this->message !== null;
    }

    public function secondes(): int
    {
        return max(0, time() - $this->debut);
    }

    /**
     * Note l'étape en cours ; sans effet quand personne ne suit la réponse.
     */
    public function etape(string $texte): void
    {
        if ($texte !== $this->etape || $this->noteLe < microtime(true) - 60) {
            $this->etape = $texte;
            $this->noter();
        }
    }

    /**
     * Note le fil de la réflexion.
     *
     * @param  list<array{type: string, texte: string}>  $lignes
     */
    public function fil(array $lignes, bool $aussitot = false): void
    {
        $this->fil = $lignes;
        if ($aussitot || $this->noteLe < microtime(true) - self::RYTHME) {
            $this->noter();
        }
    }

    public function terminer(): void
    {
        if ($this->message !== null) {
            Cache::forget(self::cle($this->message));
            $this->message = null;
        }
        $this->etape = '';
        $this->fil = [];
    }

    /**
     * @return ?array{etape: string, debut: int, fil: list<array{type: string, texte: string}>}
     */
    public function lire(int $message): ?array
    {
        $etat = Cache::get(self::cle($message));
        if ($etat === null) {
            return null;
        }

        try {
            $fil = isset($etat['fil']) ? json_decode(Crypt::decryptString($etat['fil']), true) : [];
        } catch (DecryptException) {
            $fil = [];
        }

        return ['etape' => $etat['etape'], 'debut' => $etat['debut'], 'fil' => $fil ?: []];
    }

    private function noter(): void
    {
        if ($this->message === null) {
            return;
        }
        $this->noteLe = microtime(true);
        Cache::put(self::cle($this->message), [
            'etape' => $this->etape,
            'debut' => $this->debut,
            // La réflexion peut citer des noms, des montants, des rendez-vous : jamais en clair dans le cache.
            'fil' => $this->fil === [] ? null : Crypt::encryptString((string) json_encode($this->fil, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)),
        ], self::SILENCE_MAX);
    }

    private static function cle(int $message): string
    {
        return 'donald.reponse.'.$message;
    }
}
