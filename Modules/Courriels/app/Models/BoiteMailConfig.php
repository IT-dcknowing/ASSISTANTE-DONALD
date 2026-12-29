<?php

namespace Modules\Courriels\Models;

use Closure;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Courriels\Enums\EtatBoite;
use Modules\Courriels\Services\AccesOAuth;
use Modules\Courriels\Support\Fournisseur;

/**
 * Boîte mail lue en IMAP : compte Google ou Microsoft relié en un clic, ou
 * boîte classique ouverte avec son mot de passe. Une boîte préparée d'avance
 * n'a ni mot de passe ni autorisation : elle attend le propriétaire.
 *
 * @property int $id
 * @property string $fournisseur
 * @property string $libelle
 * @property string $serveur
 * @property int $port
 * @property string $identifiant
 * @property ?string $mot_de_passe
 * @property ?string $oauth_refresh_token
 * @property string $dossier
 * @property bool $actif
 * @property ?Carbon $derniere_releve_at
 * @property ?int $dernier_uid
 * @property ?Carbon $connectee_le
 * @property bool $acces_refuse
 * @property ?string $erreur
 * @property ?Carbon $erreur_le
 */
#[Hidden(['mot_de_passe', 'oauth_refresh_token'])]
class BoiteMailConfig extends Model
{
    public const LIMITE = 50;

    /** Au-delà, une boîte active qui n'a pas été lue est signalée. */
    public const HEURES_SILENCE = 6;

    protected $table = 'boites_mail';

    protected $fillable = [
        'fournisseur',
        'libelle',
        'serveur',
        'port',
        'identifiant',
        'mot_de_passe',
        'oauth_refresh_token',
        'dossier',
        'actif',
        'derniere_releve_at',
        'dernier_uid',
        'connectee_le',
        'acces_refuse',
        'erreur',
        'erreur_le',
    ];

    protected $attributes = ['acces_refuse' => false];

    protected function casts(): array
    {
        return [
            'mot_de_passe' => 'encrypted',
            'oauth_refresh_token' => 'encrypted',
            'actif' => 'boolean',
            'port' => 'integer',
            'derniere_releve_at' => 'datetime',
            'dernier_uid' => 'integer',
            'connectee_le' => 'datetime',
            'acces_refuse' => 'boolean',
            'erreur_le' => 'datetime',
        ];
    }

    public function dossierCle(): string
    {
        return 'b'.$this->id.':'.($this->dossier ?: 'INBOX');
    }

    public function aUnAcces(): bool
    {
        return filled($this->mot_de_passe) || filled($this->oauth_refresh_token);
    }

    public function etat(): EtatBoite
    {
        return match (true) {
            ! $this->aUnAcces() => EtatBoite::AConnecter,
            $this->acces_refuse => EtatBoite::AReconnecter,
            ! $this->actif => EtatBoite::EnPause,
            $this->erreur !== null, $this->estMuette() => EtatBoite::AVerifier,
            default => EtatBoite::Connectee,
        };
    }

    /**
     * Ni lue ni reconnectée depuis plusieurs heures, alors qu'elle est censée l'être.
     */
    public function estMuette(): bool
    {
        $vue = max($this->derniere_releve_at?->timestamp ?? 0, $this->connectee_le?->timestamp ?? 0);

        return $vue < now()->subHours(self::HEURES_SILENCE)->timestamp;
    }

    public function etatEnClair(): string
    {
        $lecture = $this->derniere_releve_at?->translatedFormat('j F à H\hi');

        return match ($this->etat()) {
            EtatBoite::AConnecter => $lecture === null ? ($this->fournisseur === Fournisseur::MOT_DE_PASSE ? 'Prête : il ne manque que votre mot de passe.' : 'Prête : il ne manque que votre accord.') : "Déconnectée. Dernière lecture le {$lecture}.",
            EtatBoite::EnPause => 'Mise en pause : je ne la lis pas.',
            EtatBoite::Connectee => $lecture === null ? 'Connectée, première lecture en cours.' : "Dernière lecture le {$lecture}.",
            EtatBoite::AReconnecter => ($this->erreur ?: 'L’accès a été refusé.').($lecture === null ? '' : " Dernière lecture le {$lecture}."),
            EtatBoite::AVerifier => trim(($this->erreur ?? '').' '.($lecture === null ? 'Elle n’a encore jamais été lue.' : "Dernière lecture le {$lecture}.")),
        };
    }

    public function noterReussite(): void
    {
        $this->forceFill(['acces_refuse' => false, 'erreur' => null, 'erreur_le' => null])->saveQuietly();
    }

    public function noterEchec(string $erreur, bool $accesRefuse): void
    {
        $this->forceFill(['acces_refuse' => $accesRefuse, 'erreur' => mb_substr($erreur, 0, 500), 'erreur_le' => now()])->saveQuietly();
    }

    /**
     * Oublie le mot de passe ou l'autorisation ; l'adresse et les messages déjà lus restent.
     */
    public function deconnecter(): void
    {
        $this->forceFill([
            'mot_de_passe' => null, 'oauth_refresh_token' => null, 'actif' => false,
            'acces_refuse' => false, 'erreur' => null, 'erreur_le' => null, 'connectee_le' => null,
        ])->save();
    }

    /**
     * @return array{serveur: string, port: int, identifiant: string, mot_de_passe: ?string, jeton: (Closure(): string)|null, dossier: string, delai: int}
     */
    public function versConfigImap(): array
    {
        return [
            'serveur' => $this->serveur ?: Fournisseur::serveur($this->fournisseur, $this->identifiant),
            'port' => $this->port ?: 993,
            'identifiant' => $this->identifiant,
            'mot_de_passe' => $this->mot_de_passe,
            'jeton' => filled($this->oauth_refresh_token) ? fn (): string => app(AccesOAuth::class)->jeton($this) : null,
            'dossier' => $this->dossier ?: 'INBOX',
            'delai' => 15,
        ];
    }
}
