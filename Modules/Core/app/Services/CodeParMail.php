<?php

namespace Modules\Core\Services;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Core\Mail\CodeConnexionMail;
use Modules\Core\Models\AuditLog;
use Throwable;

/**
 * Code de connexion envoyé par mail : six chiffres, une seule fois, dix
 * minutes, cinq essais. Seule son empreinte est gardée. Un envoi raté ne
 * bloque personne : les codes de secours restent acceptés.
 */
class CodeParMail
{
    /** Code qui ouvre la session ou confirme une action. */
    public const ACCES = 'acces';

    /** Code qui prouve que l'adresse reçoit bien, avant d'activer. */
    public const ESSAI = 'essai';

    public const MINUTES = 10;

    private const ESSAIS_MAX = 5;

    private const ENVOIS_PAR_HEURE = 6;

    /** Un second clic dans ce délai ne renvoie pas un autre code, qui annulerait le premier. */
    private const SECONDES_ENTRE_ENVOIS = 60;

    private const EXPEDITEUR_TECHNIQUE = 'code_connexion';

    /**
     * Une boîte d'envoi réelle est-elle réglée (celle du code, sinon celle de Donalde) ?
     */
    public function estPret(): bool
    {
        return $this->transport() !== null && $this->expediteur() !== '';
    }

    public function expediteur(): string
    {
        return (string) (config('core.code_mail.expediteur') ?: (filled(config('core.code_mail.serveur')) ? config('core.code_mail.utilisateur') : null) ?: config('mail.from.address'));
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function envoyer(User $utilisateur, string $adresse, string $usage = self::ACCES): array
    {
        $transport = $this->transport();
        if ($transport === null || $this->expediteur() === '') {
            return ['ok' => false, 'message' => 'La boîte qui envoie les codes n’est pas réglée. Utilisez un code de secours.'];
        }

        $masquee = self::masquer($adresse);
        $enCours = $this->lire($utilisateur, $usage);
        if ($enCours !== null && $enCours['adresse'] === $adresse && $enCours['envoye'] > now()->timestamp - self::SECONDES_ENTRE_ENVOIS) {
            return ['ok' => true, 'message' => "Un code vient de partir vers {$masquee}. S’il n’arrive pas, attendez une minute puis demandez-en un autre."];
        }

        $limite = "code-mail|{$usage}|{$utilisateur->id}";
        if (RateLimiter::tooManyAttempts($limite, self::ENVOIS_PAR_HEURE)) {
            return ['ok' => false, 'message' => 'Trop de codes demandés. Réessayez dans '.(int) ceil(RateLimiter::availableIn($limite) / 60).' minutes, ou utilisez un code de secours.'];
        }
        RateLimiter::hit($limite, 3600);

        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        config(['mail.mailers.'.self::EXPEDITEUR_TECHNIQUE => $transport]);
        try {
            Mail::forgetMailers();
            Mail::mailer(self::EXPEDITEUR_TECHNIQUE)->to($adresse)->send(new CodeConnexionMail($code, self::MINUTES, $this->expediteur(), $usage === self::ESSAI));
        } catch (Throwable $exception) {
            report($exception);
            AuditLog::noter('securite.code_mail_non_parti', $utilisateur, acteur: 'systeme');

            return ['ok' => false, 'message' => 'Le mail n’est pas parti : la boîte d’envoi ne répond pas. '.($usage === self::ESSAI ? 'Rien n’a été activé.' : 'Utilisez un code de secours.')];
        }

        Cache::put($this->cle($utilisateur, $usage), [
            'empreinte' => $this->empreinte($utilisateur, $usage, $code), 'adresse' => $adresse, 'essais' => 0,
            'envoye' => now()->timestamp, 'expire' => now()->timestamp + self::MINUTES * 60,
        ], self::MINUTES * 60);

        return ['ok' => true, 'message' => "Code envoyé à {$masquee}. Il sert une fois, pendant ".self::MINUTES.' minutes.'];
    }

    /**
     * @return ?string l'adresse qui a reçu le code, ou null s'il est faux, périmé ou déjà servi
     */
    public function verifier(User $utilisateur, string $code, string $usage = self::ACCES): ?string
    {
        $code = (string) preg_replace('/\s+/', '', $code);
        if (preg_match('/^\d{6}$/', $code) !== 1) {
            return null;
        }

        // Un seul essai à la fois : des essais simultanés ne contournent pas la limite.
        return Cache::lock($this->cle($utilisateur, $usage).'.verrou', 10)->block(5, function () use ($utilisateur, $code, $usage): ?string {
            $garde = $this->lire($utilisateur, $usage);
            if ($garde === null) {
                return null;
            }
            if (hash_equals($garde['empreinte'], $this->empreinte($utilisateur, $usage, $code))) {
                $this->oublier($utilisateur, $usage);

                return $garde['adresse'];
            }

            $garde['essais']++;
            $garde['essais'] >= self::ESSAIS_MAX
                ? $this->oublier($utilisateur, $usage)
                : Cache::put($this->cle($utilisateur, $usage), $garde, max(1, $garde['expire'] - now()->timestamp));

            return null;
        });
    }

    public function oublier(User $utilisateur, string $usage = self::ACCES): void
    {
        Cache::forget($this->cle($utilisateur, $usage));
    }

    /**
     * « c•••@exemple.com » : assez pour savoir où regarder, pas assez pour l'apprendre à un inconnu.
     */
    public static function masquer(string $adresse): string
    {
        return mb_substr($adresse, 0, 1).'•••'.strstr($adresse, '@');
    }

    /**
     * @return array{empreinte: string, adresse: string, essais: int, envoye: int, expire: int}|null
     */
    private function lire(User $utilisateur, string $usage): ?array
    {
        $garde = Cache::get($this->cle($utilisateur, $usage));

        return is_array($garde) && $garde['expire'] > now()->timestamp ? $garde : null;
    }

    private function cle(User $utilisateur, string $usage): string
    {
        return "code-mail.{$usage}.{$utilisateur->id}";
    }

    private function empreinte(User $utilisateur, string $usage, string $code): string
    {
        return hash_hmac('sha256', "{$usage}|{$utilisateur->id}|{$code}", (string) config('app.key'));
    }

    /**
     * Boîte réglée pour le code, sinon celle qui envoie déjà les e-mails de Donalde.
     *
     * @return array<string, mixed>|null
     */
    private function transport(): ?array
    {
        // La personne attend devant l'écran : une boîte muette ne la retient pas une minute.
        $delai = ['timeout' => 15];
        if (filled(config('core.code_mail.serveur'))) {
            $port = (int) (config('core.code_mail.port') ?: 465);

            return [
                'transport' => 'smtp', 'scheme' => $port === 465 ? 'smtps' : 'smtp', 'host' => config('core.code_mail.serveur'), 'port' => $port,
                'username' => config('core.code_mail.utilisateur'), 'password' => config('core.code_mail.mot_de_passe'), 'require_tls' => true,
            ] + $delai;
        }

        $nom = (string) config('mail.default');
        if (in_array($nom, ['log', 'array', ''], true)) {
            $nom = filled(config('mail.mailers.smtp.host')) && filled(config('mail.mailers.smtp.username')) ? 'smtp' : '';
        }

        return $nom === '' ? null : [...(array) config("mail.mailers.{$nom}"), ...$delai];
    }
}
