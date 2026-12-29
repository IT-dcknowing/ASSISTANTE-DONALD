<?php

namespace Modules\Rituels\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Modules\Core\Enums\Role;
use Modules\Core\Models\AuditLog;
use Modules\Core\Models\Setting;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Messages\Services\Expedition;
use Modules\Rituels\Mail\BilanMail;
use Modules\Rituels\Models\Bilan;
use Throwable;

/**
 * Envoie le bilan au propriétaire, et à lui seul : l'adresse se choisit parmi
 * les siennes, et rien ne part tant qu'il ne l'a pas confirmée dans les réglages.
 */
class EnvoiBilan
{
    public const REGLAGE = 'bilan.adresse_confirmee';

    public function __construct(private Expedition $expedition, private PdfBilan $pdf) {}

    /**
     * Son adresse de compte, puis celles de ses boîtes.
     *
     * @return Collection<int, string>
     */
    public function adresses(): Collection
    {
        return User::query()->where('role', Role::Proprietaire)->where('actif', true)->pluck('email')
            ->merge(BoiteMailConfig::query()->orderBy('identifiant')->pluck('identifiant'))
            ->map(fn (string $a): string => mb_strtolower(trim($a)))->filter(fn (string $a): bool => filter_var($a, FILTER_VALIDATE_EMAIL) !== false)
            ->unique()->values();
    }

    /**
     * Adresse confirmée, ou null : une adresse qui n'est plus à lui ne vaut plus rien.
     */
    public function adresse(): ?string
    {
        $adresse = Setting::lire(self::REGLAGE);

        return is_string($adresse) && $this->adresses()->contains($adresse) ? $adresse : null;
    }

    public function confirmer(?string $adresse): bool
    {
        $adresse = $adresse === null ? null : mb_strtolower(trim($adresse));
        if ($adresse !== null && ! $this->adresses()->contains($adresse)) {
            return false;
        }
        Setting::ecrire(self::REGLAGE, $adresse);
        AuditLog::noter('bilan.adresse', null, ['adresse' => $adresse]);

        return true;
    }

    /**
     * Ce qui manque pour envoyer, dit simplement ; null si tout est prêt.
     */
    public function manque(): ?string
    {
        return match (true) {
            $this->adresse() === null => 'Choisissez et confirmez d’abord votre adresse dans Réglages, « Bilan du mois par mail ». Rien n’est parti.',
            ! $this->expedition->estConfiguree() => 'Configuration pas terminée : l’envoi d’e-mails n’est pas encore réglé dans la console. Le PDF reste ici.',
            default => null,
        };
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function envoyer(Bilan $bilan): array
    {
        if (($manque = $this->manque()) !== null) {
            return ['ok' => false, 'message' => $manque];
        }

        $adresse = (string) $this->adresse();
        try {
            Mail::mailer($this->expedition->mailer())->to($adresse)->send(new BilanMail($bilan, $this->pdf->fabriquer($bilan)));
        } catch (Throwable $exception) {
            report($exception);
            $bilan->update(['erreur_envoi' => 'Le serveur d’envoi n’a pas accepté le message.']);

            return ['ok' => false, 'message' => 'Le bilan n’est pas parti : le serveur d’envoi ne l’a pas accepté. Le PDF reste ici.'];
        }

        $bilan->update(['envoye_a' => $adresse, 'envoye_le' => now(), 'erreur_envoi' => null]);
        AuditLog::noter('bilan.envoye', null, ['mois' => $bilan->mois, 'adresse' => $adresse]);

        return ['ok' => true, 'message' => "Bilan envoyé à {$adresse}."];
    }
}
