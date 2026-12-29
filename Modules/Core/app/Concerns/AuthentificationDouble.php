<?php

namespace Modules\Core\Concerns;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\Core\Services\CodeParMail;
use Modules\Core\Support\Totp;

/**
 * Double authentification du modèle utilisateur : application (TOTP), code
 * envoyé par mail, ou les deux. Les codes de secours valent pour les deux.
 *
 * Le secret est chiffré en base (APP_KEY) ; les codes de secours ne sont
 * conservés que sous forme d'empreintes et ne s'affichent qu'une fois.
 *
 * @property ?string $two_factor_secret
 * @property ?array<int, string> $two_factor_recovery_codes
 * @property ?Carbon $two_factor_confirmed_at
 * @property ?int $two_factor_dernier_pas
 * @property ?string $code_mail_adresse
 * @property ?Carbon $code_mail_actif_le
 */
trait AuthentificationDouble
{
    public function doubleAuthActive(): bool
    {
        return $this->applicationActive() || $this->codeMailActif();
    }

    public function codeMailActif(): bool
    {
        return $this->code_mail_actif_le !== null && filled($this->code_mail_adresse);
    }

    /**
     * @param  string  $adresse  adresse qui vient de recevoir un code d'essai, et dont le code a été recopié
     * @return list<string>|null codes de secours à noter, s'il n'en restait pas
     */
    public function activerCodeMail(string $adresse): ?array
    {
        $this->forceFill(['code_mail_adresse' => $adresse, 'code_mail_actif_le' => now()])->save();

        return $this->codesSecoursRestants() === 0 ? $this->regenererCodesSecours() : null;
    }

    public function desactiverCodeMail(): void
    {
        $this->forceFill([
            'code_mail_actif_le' => null, 'code_mail_adresse' => null,
            ...($this->applicationActive() ? [] : ['two_factor_recovery_codes' => null]),
        ])->save();
        app(CodeParMail::class)->oublier($this);
    }

    public function applicationActive(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    public function doubleAuthEnAttente(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at === null;
    }

    public function preparerDoubleAuth(): string
    {
        $secret = Totp::genererSecret();
        $this->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => null,
            'two_factor_dernier_pas' => null,
            ...($this->codeMailActif() ? [] : ['two_factor_recovery_codes' => null]),
        ])->save();

        return $secret;
    }

    /**
     * Confirme l'activation et renvoie les codes de secours en clair (affichés une seule fois).
     *
     * @return list<string>|null
     */
    public function confirmerDoubleAuth(string $code): ?array
    {
        if (! $this->doubleAuthEnAttente() || ! $this->verifierCodeTotp($code)) {
            return null;
        }

        $this->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $this->regenererCodesSecours();
    }

    /**
     * Retire l'application seulement ; le code par mail, s'il est actif, continue avec ses codes de secours.
     */
    public function desactiverApplication(): void
    {
        $this->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_dernier_pas' => null,
            ...($this->codeMailActif() ? [] : ['two_factor_recovery_codes' => null]),
        ])->save();
    }

    /**
     * Retire tout : application, code par mail et codes de secours.
     */
    public function desactiverDoubleAuth(): void
    {
        $this->desactiverCodeMail();
        $this->desactiverApplication();
    }

    /**
     * Vérifie le code de l'application, celui reçu par mail ou, à défaut, consomme un code de secours.
     */
    public function verifierDoubleAuth(string $code): bool
    {
        return ($this->applicationActive() && $this->verifierCodeTotp($code))
            || ($this->codeMailActif() && app(CodeParMail::class)->verifier($this, $code) !== null)
            || $this->consommerCodeSecours($code);
    }

    /**
     * @return list<string>
     */
    public function regenererCodesSecours(): array
    {
        $codes = [];
        for ($i = 0; $i < 8; $i++) {
            $codes[] = Str::upper(Str::random(5).'-'.Str::random(5));
        }

        $this->forceFill(['two_factor_recovery_codes' => array_map(fn (string $c): string => Hash::make($c), $codes)])->save();

        return $codes;
    }

    public function codesSecoursRestants(): int
    {
        return count($this->two_factor_recovery_codes ?? []);
    }

    private function verifierCodeTotp(string $code): bool
    {
        if ($this->two_factor_secret === null) {
            return false;
        }

        $pas = Totp::verifier($this->two_factor_secret, $code, $this->two_factor_dernier_pas);
        if ($pas === null) {
            return false;
        }

        $this->forceFill(['two_factor_dernier_pas' => $pas])->save();

        return true;
    }

    private function consommerCodeSecours(string $code): bool
    {
        $code = Str::upper(trim($code));
        $empreintes = $this->two_factor_recovery_codes ?? [];

        foreach ($empreintes as $index => $empreinte) {
            if (Hash::check($code, $empreinte)) {
                unset($empreintes[$index]);
                $this->forceFill(['two_factor_recovery_codes' => array_values($empreintes)])->save();

                return true;
            }
        }

        return false;
    }
}
