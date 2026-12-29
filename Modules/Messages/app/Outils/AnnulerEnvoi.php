<?php

namespace Modules\Messages\Outils;

use Illuminate\Support\Facades\Gate;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Models\AuditLog;
use Modules\Core\Support\ContexteOutils;
use Modules\Messages\Enums\StatutEnvoi;
use Modules\Messages\Models\Envoi;

/**
 * Retire un message préparé qui n'est pas parti. Un message envoyé ne se rattrape pas.
 */
class AnnulerEnvoi implements OutilDonalde
{
    public function __construct(private ContexteOutils $contexte) {}

    public function nom(): string
    {
        return 'annuler_envoi';
    }

    public function description(): string
    {
        return 'Annule un e-mail, SMS ou WhatsApp préparé mais pas encore parti (« finalement, n’envoie pas le mail à Koné »), avec l’identifiant renvoyé par lister_envois ou preparer_envoi. Sans effet sur un message déjà envoyé.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['envoi_id' => ['type' => 'integer']],
            'required' => ['envoi_id'],
        ];
    }

    public function executer(array $parametres): array
    {
        $auteur = $this->contexte->auteur();
        if ($auteur === null || Gate::forUser($auteur)->denies('gerer-envois')) {
            return ['ok' => false, 'erreur' => 'Les envois sont réservés au propriétaire, dans la discussion.'];
        }

        $envoi = Envoi::query()->find((int) ($parametres['envoi_id'] ?? 0));
        $annule = $envoi !== null && Envoi::query()
            ->whereKey($envoi->id)
            ->whereIn('statut', [StatutEnvoi::AValider->value, StatutEnvoi::Valide->value, StatutEnvoi::Echec->value])
            ->update(['statut' => StatutEnvoi::Refuse->value, 'updated_at' => now()]) === 1;

        if (! $annule) {
            return ['ok' => false, 'erreur' => $envoi === null ? 'Message introuvable.' : 'Ce message est déjà parti ou déjà annulé.'];
        }
        AuditLog::noter('envoi.refuse', $envoi, acteur: 'donalde');

        return ['ok' => true, 'resume' => "Message à {$envoi->destinataire()} annulé : il ne partira pas."];
    }
}
