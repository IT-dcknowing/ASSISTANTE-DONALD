<?php

namespace Modules\Messages\Outils;

use Illuminate\Support\Facades\Gate;
use Modules\Contacts\Models\Contact;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Models\AuditLog;
use Modules\Core\Support\ContexteOutils;
use Modules\Messages\Enums\StatutEnvoi;
use Modules\Messages\Models\Envoi;
use Modules\Tiers\Models\Tiers;

/**
 * Prépare un e-mail pour un correspondant (client, contact) : cherche son
 * adresse dans les Tiers et les Contacts, puis l'enregistre « à valider ».
 * N'envoie rien : l'envoi n'a lieu qu'après validation explicite de l'utilisateur.
 */
class PreparerEnvoi implements OutilDonalde
{
    public function __construct(private ContexteOutils $contexte) {}

    public function nom(): string
    {
        return 'preparer_envoi';
    }

    public function description(): string
    {
        return "Prépare un e-mail à envoyer par Donalde à un correspondant (client, fournisseur, contact). Cherche l'adresse du destinataire dans les fiches Tiers puis dans les Contacts ; si elle est introuvable, demande-la à l'utilisateur et rappelle l'outil avec 'adresse'. Rédige toi-même l'objet et le texte complet. L'e-mail est enregistré « à valider » sur la page Envois : il ne part PAS. Montre ensuite à l'utilisateur le destinataire, l'objet et le texte intégral, puis demande « Je l'envoie ? ».";
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'destinataire' => ['type' => 'string', 'description' => 'Nom du client, de la société ou du contact (même partiel)'],
                'adresse' => ['type' => 'string', 'description' => 'Adresse e-mail, seulement si l’utilisateur l’a donnée'],
                'objet' => ['type' => 'string', 'description' => 'Objet de l’e-mail'],
                'corps' => ['type' => 'string', 'description' => 'Texte complet de l’e-mail, formule de politesse et signature comprises'],
            ],
            'required' => ['destinataire', 'objet', 'corps'],
        ];
    }

    public function executer(array $parametres): array
    {
        if (auth()->check() && Gate::denies('gerer-envois')) {
            return ['ok' => false, 'message' => 'Les envois sont réservés au propriétaire.'];
        }

        $nom = trim((string) ($parametres['destinataire'] ?? ''));
        $objet = trim((string) ($parametres['objet'] ?? ''));
        $corps = trim((string) ($parametres['corps'] ?? ''));
        $adresse = trim((string) ($parametres['adresse'] ?? ''));

        if ($nom === '' || $objet === '' || $corps === '') {
            return ['ok' => false, 'message' => 'Destinataire, objet et texte sont obligatoires.'];
        }
        if ($adresse !== '' && filter_var($adresse, FILTER_VALIDATE_EMAIL) === false) {
            return ['ok' => false, 'message' => "L'adresse « {$adresse} » n'est pas une adresse e-mail valide."];
        }

        $correspondants = $this->rechercher($nom, $adresse);

        if ($correspondants === [] && $adresse === '') {
            return [
                'ok' => false,
                'adresse_introuvable' => true,
                'consigne' => "Aucune adresse e-mail trouvée pour « {$nom} » dans les Tiers ni dans les Contacts. Demande l'adresse à l'utilisateur, puis rappelle l'outil avec 'adresse'.",
            ];
        }

        $avecAdresse = array_values(array_filter($correspondants, fn (array $c): bool => $adresse === '' || strcasecmp($c['adresse'], $adresse) === 0));
        if ($adresse === '' && count($correspondants) > 1) {
            return [
                'ok' => false,
                'plusieurs_correspondants' => array_map(fn (array $c): array => ['nom' => $c['nom'], 'adresse' => $c['adresse'], 'fiche' => $c['fiche']], $correspondants),
                'consigne' => 'Plusieurs correspondants possibles : demande à l’utilisateur lequel, puis rappelle l’outil avec son adresse.',
            ];
        }

        $correspondant = $avecAdresse[0] ?? ['nom' => $nom, 'adresse' => $adresse, 'tiers_id' => null, 'contact_id' => null, 'fiche' => null];

        $envoi = Envoi::query()->create([
            'canal' => 'mail',
            'destinataire_nom' => $correspondant['nom'],
            'destinataire_adresse' => $correspondant['adresse'],
            'tiers_id' => $correspondant['tiers_id'],
            'contact_id' => $correspondant['contact_id'],
            'objet' => mb_substr($objet, 0, 255),
            'corps' => $corps,
            'statut' => StatutEnvoi::AValider,
            'prepare_par' => 'donalde',
            'conversation_id' => $this->contexte->conversationId(),
            'message_proposition_id' => $this->contexte->messageUtilisateurId(),
        ]);

        AuditLog::noter('envoi.prepare', $envoi, ['destinataire' => $envoi->destinataire_adresse], 'donalde');

        return [
            'ok' => true,
            'envoi_id' => $envoi->id,
            'resume' => "E-mail à valider pour {$envoi->destinataire()} : {$envoi->objet}",
            'statut' => $envoi->statut->libelle(),
            'destinataire' => $envoi->destinataire(),
            'objet' => $envoi->objet,
            'corps' => $envoi->corps,
            'lien' => route('messages.index'),
            'consigne' => "Message enregistré mais PAS envoyé. Montre à l'utilisateur le destinataire, l'objet et le texte intégral, puis demande « Je l'envoie ? ». N'appelle envoyer_apres_validation qu'après son accord explicite dans un nouveau message.",
        ];
    }

    /**
     * Correspondants ayant une adresse e-mail : fiches Tiers d'abord, puis Contacts.
     *
     * @return list<array{nom: string, adresse: string, tiers_id: ?int, contact_id: ?int, fiche: string}>
     */
    private function rechercher(string $nom, string $adresse): array
    {
        $tiers = Tiers::query()
            ->whereNotNull('email')->where('email', '!=', '')
            ->when($adresse !== '', fn ($q) => $q->where('email', $adresse), fn ($q) => $q->recherche($nom))
            ->limit(5)
            ->get()
            ->map(fn (Tiers $t): array => [
                'nom' => $t->contact_nom ? "{$t->contact_nom} ({$t->raison_sociale})" : $t->nomAffiche(),
                'adresse' => (string) $t->email,
                'tiers_id' => $t->id,
                'contact_id' => null,
                'fiche' => 'Tiers',
            ]);

        $motif = '%'.str_replace(['%', '_'], ['\%', '\_'], $nom).'%';
        $contacts = Contact::query()
            ->whereNotNull('email')->where('email', '!=', '')
            ->when($adresse !== '', fn ($q) => $q->where('email', $adresse), fn ($q) => $q->where('nom', 'like', $motif))
            ->limit(5)
            ->get()
            ->map(fn (Contact $c): array => [
                'nom' => $c->nom,
                'adresse' => (string) $c->email,
                'tiers_id' => null,
                'contact_id' => $c->id,
                'fiche' => 'Contact',
            ]);

        return $tiers->concat($contacts)->unique(fn (array $c): string => mb_strtolower($c['adresse']))->values()->all();
    }
}
