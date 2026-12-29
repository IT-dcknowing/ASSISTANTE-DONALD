<?php

namespace Modules\Messages\Outils;

use Illuminate\Support\Facades\Gate;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Support\Configuration;
use Modules\Messages\Enums\StatutEnvoi;
use Modules\Messages\Models\Envoi;
use Modules\Messages\Services\Expedition;

/**
 * Historique des e-mails préparés et envoyés par Donalde (lecture seule).
 */
class ListerEnvois implements OutilDonalde
{
    public function __construct(private Expedition $expedition) {}

    public function nom(): string
    {
        return 'lister_envois';
    }

    public function description(): string
    {
        return 'Liste les e-mails, SMS et WhatsApp préparés par Donalde : à valider, envoyés, refusés ou en échec. À utiliser pour « qu’as-tu envoyé à … ? », « qu’est-ce qui attend ma validation ? ».';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'statut' => ['type' => 'string', 'enum' => array_column(StatutEnvoi::cases(), 'value'), 'description' => 'Filtre facultatif'],
                'destinataire' => ['type' => 'string', 'description' => 'Nom ou adresse (même partielle)'],
            ],
        ];
    }

    public function executer(array $parametres): array
    {
        if (auth()->check() && Gate::denies('gerer-envois')) {
            return ['ok' => false, 'message' => 'Les envois sont réservés au propriétaire.'];
        }

        $statut = StatutEnvoi::tryFrom((string) ($parametres['statut'] ?? ''));
        $destinataire = trim((string) ($parametres['destinataire'] ?? ''));

        $envois = Envoi::query()
            ->when($statut, fn ($q) => $q->where('statut', $statut->value))
            ->when($destinataire !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('destinataire_nom', 'like', "%{$destinataire}%")
                ->orWhere('destinataire_adresse', 'like', "%{$destinataire}%")))
            ->latest()
            ->limit(20)
            ->get();

        return [
            'ok' => true,
            'resume' => $envois->isEmpty() ? 'Aucun envoi.' : $envois->count().' envoi(s).',
            'lien' => route('messages.index'),
            'envois' => $envois->map(fn (Envoi $e): array => [
                'id' => $e->id,
                'canal' => $e->canal,
                'destinataire' => $e->destinataire(),
                'objet' => $e->objet,
                'statut' => $e->estModifiable() && ! $this->expedition->estConfiguree($e->canal) ? Configuration::PAS_TERMINEE.' : gardé, pas parti' : $e->statut->libelle(),
                'prepare_le' => $e->created_at->format('d/m/Y H:i'),
                'envoye_le' => $e->envoye_le?->format('d/m/Y H:i'),
            ])->all(),
        ];
    }
}
