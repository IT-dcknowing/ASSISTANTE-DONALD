<?php

namespace Modules\Core\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use LogicException;

/**
 * Journal d'audit infalsifiable : chaque entrée porte l'empreinte SHA-256 de la
 * précédente (chaînage). Toute modification ou suppression a posteriori casse la
 * chaîne et est détectée par `php artisan donalde:audit:verifier`.
 */
class AuditLog extends Model
{
    protected $table = 'journal_audit';

    /** Remise à neuf de l'application : ce qui précède vient d'essais effacés. */
    public const REMISE_A_NEUF = 'administration.application_videe';

    protected $fillable = ['user_id', 'acteur', 'action', 'cible_type', 'cible_id', 'details', 'ip', 'agent', 'empreinte_precedente', 'empreinte', 'created_at', 'updated_at'];

    /**
     * Libellés lisibles des actions journalisées (repli : « objet · verbe »).
     *
     * @var array<string, string>
     */
    public const LIBELLES = [
        'securite.connexion' => 'Connexion',
        'securite.deconnexion' => 'Déconnexion',
        'securite.connexion_echouee' => 'Connexion refusée',
        'securite.connexion_bloquee' => 'Connexion bloquée (trop d’essais)',
        'securite.confirmation' => 'Identité confirmée',
        'securite.confirmation_echouee' => 'Confirmation refusée',
        'securite.double_auth_activee' => 'Double authentification activée',
        'securite.double_auth_desactivee' => 'Double authentification désactivée',
        'securite.double_auth_echouee' => 'Code de double authentification erroné',
        'securite.codes_secours_regeneres' => 'Codes de secours régénérés',
        'securite.mot_de_passe_modifie' => 'Mot de passe modifié',
        'securite.mot_de_passe_reinitialise' => 'Mot de passe réinitialisé',
        'securite.autres_appareils_deconnectes' => 'Autres appareils déconnectés',
        'securite.appareil_revoque' => 'Appareil mobile déconnecté',
        'securite.ip_bloquee' => 'Adresse IP bloquée (robot)',
        'administration.connexion_modifiee' => 'Clé de connexion modifiée',
        'administration.coffre_cle_ajoutee' => 'Clé ajoutée au coffre',
        'administration.coffre_cle_remplacee' => 'Clé du coffre remplacée',
        'administration.coffre_cle_supprimee' => 'Clé du coffre supprimée',
        'administration.utilisateur_cree' => 'Utilisateur créé',
        'administration.utilisateur_modifie' => 'Utilisateur modifié',
        'securite.code_mail_active' => 'Code de connexion par mail activé',
        'securite.code_mail_desactive' => 'Code de connexion par mail désactivé',
        'securite.code_mail_non_parti' => 'Code de connexion non parti par mail',
        'administration.double_auth_reinitialisee' => 'Double authentification réinitialisée',
        self::REMISE_A_NEUF => 'Application remise à neuf',
        'administration.journal_verifie' => 'Journal vérifié',
        'mobile.version_publiee' => 'Version de l’application publiée',
        'mobile.version_retiree' => 'Version de l’application retirée',
        'mobile.version_supprimee' => 'Version de l’application supprimée',
        'tache.creee' => 'Tâche créée',
        'tache.modifiee' => 'Tâche modifiée',
        'tache.basculee' => 'Tâche cochée / décochée',
        'tache.reportee' => 'Tâche reportée',
        'tache.supprimee' => 'Tâche supprimée',
        'tache.restauree' => 'Tâche récupérée',
        'tache.planifiee' => 'Tâche placée dans l’agenda',
        'evenement.cree' => 'Rendez-vous ajouté',
        'evenement.modifie' => 'Rendez-vous modifié',
        'evenement.supprime' => 'Rendez-vous supprimé',
        'mouvement.cree' => 'Mouvement saisi',
        'mouvement.propose' => 'Mouvement proposé par Donalde',
        'mouvement.valide' => 'Mouvement validé',
        'mouvement.modifie' => 'Mouvement corrigé',
        'mouvement.supprime' => 'Mouvement supprimé',
        'transfert.interne' => 'Transfert entre comptes',
        'transfert.propose' => 'Transfert proposé par Donalde',
        'paiement.cree' => 'Paiement récurrent ajouté',
        'paiement.modifie' => 'Paiement récurrent modifié',
        'paiement.supprime' => 'Paiement récurrent supprimé',
        'paiement.paye' => 'Paiement réglé',
        'budget.ligne' => 'Prévision budgétaire',
        'budget.ligne_supprimee' => 'Prévision budgétaire supprimée',
        'finances.coordonnees_consultees' => 'Coordonnées bancaires consultées',
        'finances.coordonnees_modifiees' => 'Coordonnées bancaires modifiées',
        'tiers.cree' => 'Fiche tiers créée',
        'tiers.modifie' => 'Fiche tiers modifiée',
        'tiers.supprime' => 'Fiche tiers supprimée',
        'tiers.coordonnees_consultees' => 'Coordonnées bancaires d’un tiers consultées',
        'tiers.coordonnees_modifiees' => 'Coordonnées bancaires d’un tiers modifiées',
        'tiers.echange_note' => 'Échange noté',
        'tiers.echange_supprime' => 'Échange supprimé',
        'mission.creee' => 'Mission ajoutée',
        'mission.modifiee' => 'Mission modifiée',
        'mission.supprimee' => 'Mission supprimée',
        'mission.echeance_traitee' => 'Échéance de mission traitée',
        'memoire.enregistree' => 'Information retenue en mémoire',
        'memoire.supprimee' => 'Entrée de mémoire effacée',
        'reunion.modifiee' => 'Réunion modifiée',
        'reunion.compte_rendu_relance' => 'Compte rendu relancé',
        'contact.cree' => 'Contact ajouté',
        'message.prepare' => 'Message préparé',
        'flow.action' => 'Action dans une application Flow',
        'flow.relie' => 'Application Flow reliée',
        'flow.supprime' => 'Suppression dans une application Flow',
        'whatsapp.tiers_envoye' => 'WhatsApp envoyé à un correspondant',
        'envoi.prepare' => 'Message préparé par Donalde',
        'envoi.modifie' => 'Message modifié avant envoi',
        'envoi.valide' => 'Message validé',
        'envoi.envoye' => 'Message envoyé',
        'envoi.echec' => 'Échec d’envoi d’un message',
        'envoi.refuse' => 'Message refusé',
        'courriels.boite_connectee' => 'Boîte mail connectée',
        'courriels.boite_ajoutee' => 'Boîte mail préparée',
        'courriels.boite_supprimee' => 'Boîte mail effacée avec ses messages',
        'courriels.boite_google_oauth' => 'Compte Google autorisé',
        'connexion.deliee' => 'Compte déconnecté',
        'courriel.traite' => 'Courriel marqué traité',
        'courriel.rouvert' => 'Courriel remis à traiter',
        'courriel.reclasse' => 'Courriel reclassé',
        'courriel.proposition_acceptee' => 'Proposition de Donalde acceptée',
        'courriel.proposition_ecartee' => 'Proposition de Donalde écartée',
        'alertes.appareil_ajoute' => 'Alertes activées sur un appareil',
        'alertes.appareil_retire' => 'Alertes retirées d’un appareil',
        'suivi.action' => 'Point à suivre réglé',
        'suivi.reporte' => 'Rappel reporté',
        'suivi.ecarte' => 'Point à suivre mis de côté',
        'whatsapp.rituel_envoye' => 'Rituel envoyé sur WhatsApp',
        'reglages.modifies' => 'Réglages modifiés',
        'routine.creee' => 'Routine créée',
        'routine.pointee' => 'Routine pointée',
        'projet.cree' => 'Projet créé',
        'projet.modifie' => 'Projet modifié',
        'objectif.cree' => 'Objectif créé',
    ];

    protected function casts(): array
    {
        return ['details' => 'array'];
    }

    public function libelle(): string
    {
        if (isset(self::LIBELLES[$this->action])) {
            return self::LIBELLES[$this->action];
        }

        [$objet, $verbe] = array_pad(explode('.', $this->action, 2), 2, '');

        return trim(ucfirst($objet).($verbe !== '' ? ' · '.str_replace('_', ' ', $verbe) : ''));
    }

    public function auteur(): string
    {
        return match ($this->acteur) {
            'donalde' => 'Donalde',
            'systeme' => 'Système',
            default => $this->utilisateur?->name ?? 'Utilisateur',
        };
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Seulement ce qui suit la dernière remise à neuf : partout où le journal
     * nourrit Donalde ou les écrans du propriétaire. Le journal lui-même garde tout.
     *
     * @param  Builder<AuditLog>  $query
     */
    #[Scope]
    protected function depuisRemiseANeuf(Builder $query): void
    {
        $query->where('id', '>', (int) static::query()->where('action', self::REMISE_A_NEUF)->max('id'));
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Le journal d’audit est en écriture seule.'));
        static::deleting(fn () => throw new LogicException('Le journal d’audit est en écriture seule.'));
    }

    /**
     * @param  array<string, mixed>  $details
     */
    public static function noter(string $action, ?Model $cible = null, array $details = [], string $acteur = 'utilisateur'): self
    {
        $requete = app()->runningInConsole() ? null : request();

        return Cache::lock('donalde.journal_audit', 10)->block(5, function () use ($action, $cible, $details, $acteur, $requete): self {
            $entree = [
                'user_id' => auth()->id(),
                'acteur' => $acteur,
                'action' => $action,
                'cible_type' => $cible?->getMorphClass(),
                'cible_id' => $cible?->getKey(),
                'details' => $details,
                'ip' => $requete?->ip(),
                'agent' => $requete ? mb_substr((string) $requete->userAgent(), 0, 255) : null,
                'created_at' => now()->format('Y-m-d H:i:s'),
            ];
            $entree['empreinte_precedente'] = static::query()->latest('id')->value('empreinte');
            $entree['empreinte'] = static::calculerEmpreinte($entree);
            $entree['updated_at'] = $entree['created_at'];

            return static::query()->create($entree);
        });
    }

    /**
     * @param  array<string, mixed>  $entree
     */
    public static function calculerEmpreinte(array $entree): string
    {
        return hash('sha256', json_encode([
            $entree['empreinte_precedente'] ?? null,
            $entree['user_id'] ?? null,
            $entree['acteur'],
            $entree['action'],
            $entree['cible_type'] ?? null,
            $entree['cible_id'] === null ? null : (string) $entree['cible_id'],
            $entree['details'] ?? [],
            $entree['ip'] ?? null,
            (string) $entree['created_at'],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }

    /**
     * Identifiant de la première entrée dont la chaîne est rompue, ou null si intègre.
     */
    public static function premiereRupture(): ?int
    {
        $precedente = null;
        foreach (static::query()->orderBy('id')->lazyById(500) as $entree) {
            if ($entree->empreinte === null) {
                continue;
            }

            $attendue = static::calculerEmpreinte([
                'empreinte_precedente' => $entree->empreinte_precedente,
                'user_id' => $entree->user_id,
                'acteur' => $entree->acteur,
                'action' => $entree->action,
                'cible_type' => $entree->cible_type,
                'cible_id' => $entree->cible_id,
                'details' => $entree->details ?? [],
                'ip' => $entree->ip,
                'created_at' => $entree->getRawOriginal('created_at'),
            ]);

            if ($entree->empreinte_precedente !== $precedente || ! hash_equals($attendue, $entree->empreinte)) {
                return $entree->id;
            }

            $precedente = $entree->empreinte;
        }

        return null;
    }
}
