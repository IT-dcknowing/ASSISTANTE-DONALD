<?php

namespace Modules\Messages\Services;

use Illuminate\Support\Collection;
use Modules\Contacts\Models\Contact;
use Modules\Core\Models\AuditLog;
use Modules\Core\Support\ContexteOutils;
use Modules\Core\Support\OrdreProprietaire;
use Modules\Messages\Enums\StatutEnvoi;
use Modules\Messages\Models\Envoi;
use Modules\Tiers\Models\Tiers;

/**
 * SMS et WhatsApp demandés dans la discussion. Le message part sans autre geste
 * dès que le propriétaire l'a ordonné, et seulement s'il l'a :
 * - soit dicté mot pour mot, avec le canal et le destinataire ;
 * - soit confirmé (« oui ») juste après que Donalde le lui a montré.
 *
 * L'ordre est relu ici, dans le texte écrit par le propriétaire : ce que le
 * modèle affirme ne suffit jamais (un courriel ou un fichier peut le tromper).
 */
class EnvoiDirect
{
    /** Correspondants du carnet : [nom, numéro]. */
    private ?Collection $carnet = null;

    public function __construct(private ContexteOutils $contexte, private Expedition $expedition) {}

    /**
     * @param  'sms'|'whatsapp'  $canal
     * @return array<string, mixed>
     */
    public function traiter(string $canal, string $destinataire, string $texte, ?int $envoiId = null): array
    {
        $ordre = $this->contexte->ordreDuProprietaire();
        if ($ordre === null) {
            return ['ok' => false, 'resume' => 'Envoi refusé : seul un ordre du propriétaire, donné dans la discussion, permet d’envoyer un message.'];
        }
        $numero = self::numero($destinataire);
        $texte = trim($texte);

        if ($ordre->confirmeEnvoi()) {
            $propose = $this->propose($canal, $numero, $texte, $envoiId);
            if ($propose !== null) {
                return $this->expedier($propose);
            }
        }

        if (strlen($numero) < 8 || strlen($numero) > 15 || $texte === '') {
            return ['ok' => false, 'resume' => 'Il faut un numéro valide (format international, ex. 2250700000000) et un texte.'];
        }

        if ($this->dejaParti($canal, $numero, $texte)) {
            return ['ok' => false, 'resume' => 'Ce message vient déjà d’être envoyé pour cette demande : ne le renvoie pas.'];
        }

        $envoi = $this->enregistrer($canal, $numero, $texte);

        // Canal pas encore relié : le message attend, tel quel, d'être relu quand il le sera.
        if (! $this->expedition->estConfiguree($canal)) {
            return [
                'ok' => false,
                'garde' => true,
                'envoi_id' => $envoi->id,
                'resume' => Expedition::pasPret($canal)." Pour {$envoi->destinataire()} : « {$texte} »",
                'lien' => route('messages.index'),
                'consigne' => 'PAS envoyé. Dis que la configuration n’est pas terminée et que le message est gardé, prêt à relire ; ne demande pas « Je l’envoie ? » et n’annonce aucune date.',
            ];
        }

        if ($ordre->dicteEnvoi($canal, $texte, fn (string $consigne): bool => $this->designe($consigne, $numero))) {
            return $this->expedier($envoi);
        }

        return [
            'ok' => false,
            'a_valider' => true,
            'envoi_id' => $envoi->id,
            'resume' => 'À confirmer — '.Expedition::LIBELLES[$canal]." à {$envoi->destinataire()} : « {$texte} »",
            'consigne' => 'PAS encore envoyé. Montre le destinataire et le texte exact, demande « Je l’envoie ? », puis, dès que l’utilisateur répond oui, rappelle cet outil avec envoi_id : le message partira aussitôt.',
        ];
    }

    /**
     * Numéro international sans « + » ; un numéro ivoirien local (10 chiffres, 0 initial) reçoit l'indicatif 225.
     */
    public static function numero(string $saisie): string
    {
        $chiffres = (string) preg_replace('/\D/', '', $saisie);
        if (str_starts_with($chiffres, '00')) {
            return substr($chiffres, 2);
        }

        return strlen($chiffres) === 10 && $chiffres[0] === '0' ? '225'.$chiffres : $chiffres;
    }

    /**
     * Message montré au tour précédent : c'est lui, tel qu'il a été vu, qui est confirmé.
     */
    private function propose(string $canal, string $numero, string $texte, ?int $envoiId): ?Envoi
    {
        if ($this->contexte->messagePrecedentId() === null) {
            return null;
        }

        $proposes = Envoi::query()
            ->where('canal', $canal)
            ->where('statut', StatutEnvoi::AValider->value)
            ->where('conversation_id', $this->contexte->conversationId())
            ->where('message_proposition_id', $this->contexte->messagePrecedentId())
            ->where('created_at', '>=', now()->subDay())
            ->when($envoiId !== null, fn ($q) => $q->whereKey($envoiId), fn ($q) => $q->where('destinataire_adresse', $numero))
            ->get();

        return $proposes->count() === 1
            ? $proposes->first()
            : $proposes->first(fn (Envoi $e): bool => $e->corps === $texte);
    }

    private function dejaParti(string $canal, string $numero, string $texte): bool
    {
        return Envoi::query()
            ->where('canal', $canal)
            ->where('destinataire_adresse', $numero)
            ->where('message_validation_id', $this->contexte->messageUtilisateurId())
            ->get()
            ->contains(fn (Envoi $e): bool => $e->corps === $texte);
    }

    private function enregistrer(string $canal, string $numero, string $texte): Envoi
    {
        // Une nouvelle version remplace la précédente, restée sans réponse dans cette discussion.
        Envoi::query()
            ->where('canal', $canal)
            ->where('statut', StatutEnvoi::AValider->value)
            ->where('conversation_id', $this->contexte->conversationId())
            ->where('destinataire_adresse', $numero)
            ->update(['statut' => StatutEnvoi::Refuse->value, 'updated_at' => now()]);

        $envoi = Envoi::query()->create([
            'canal' => $canal,
            'destinataire_nom' => $this->carnet()->firstWhere('numero', $numero)['nom'] ?? null,
            'destinataire_adresse' => $numero,
            'objet' => Expedition::LIBELLES[$canal],
            'corps' => $texte,
            'statut' => StatutEnvoi::AValider,
            'prepare_par' => 'donalde',
            'conversation_id' => $this->contexte->conversationId(),
            'message_proposition_id' => $this->contexte->messageUtilisateurId(),
        ]);

        AuditLog::noter('envoi.prepare', $envoi, ['canal' => $canal, 'destinataire' => $numero], 'donalde');

        return $envoi;
    }

    /**
     * @return array<string, mixed>
     */
    private function expedier(Envoi $envoi): array
    {
        $resultat = $this->expedition->valider($envoi, $this->contexte->auteur(), $this->contexte->messageUtilisateurId());

        return ['ok' => $resultat['envoye'], 'envoi_id' => $envoi->id, 'resume' => $resultat['message']];
    }

    /**
     * Le propriétaire a-t-il lui-même désigné ce numéro : écrit en chiffres, ou
     * par un nom qui ne correspond qu'à ce numéro dans le carnet ?
     */
    private function designe(string $consigne, string $numero): bool
    {
        if (preg_match_all('/\+?\d(?:[\s.\-]?\d){7,}/', $consigne, $ecrits) > 0) {
            return count($ecrits[0]) === 1 && self::numero($ecrits[0][0]) === $numero;
        }

        $mots = array_filter(explode(' ', OrdreProprietaire::normaliser($consigne)), fn (string $mot): bool => strlen($mot) >= 3);
        $numeros = $this->carnet()
            ->filter(fn (array $c): bool => array_intersect($mots, explode(' ', OrdreProprietaire::normaliser($c['nom']))) !== [])
            ->pluck('numero')
            ->unique();

        return $numeros->count() === 1 && $numeros->first() === $numero;
    }

    /**
     * @return Collection<int, array{nom: string, numero: string}>
     */
    private function carnet(): Collection
    {
        if ($this->carnet !== null) {
            return $this->carnet;
        }

        $lignes = collect();
        foreach (Contact::query()->get(['id', 'nom', 'telephone', 'whatsapp']) as $contact) {
            $lignes->push([$contact->nom, $contact->whatsapp], [$contact->nom, $contact->telephone]);
        }
        foreach (Tiers::query()->get(['id', 'raison_sociale', 'sigle', 'contact_nom', 'telephone', 'whatsapp']) as $tiers) {
            $nom = trim("{$tiers->contact_nom} {$tiers->raison_sociale}");
            $lignes->push([$nom, $tiers->whatsapp], [$nom, $tiers->telephone]);
        }

        return $this->carnet = $lignes
            ->map(fn (array $l): array => ['nom' => (string) $l[0], 'numero' => self::numero((string) $l[1])])
            ->filter(fn (array $l): bool => $l['numero'] !== '')
            ->values();
    }
}
