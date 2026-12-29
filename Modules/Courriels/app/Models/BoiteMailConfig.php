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
 * @property bool $en_attente
 * @property ?Carbon $oauth_expire_le
 */
#[Hidden(['mot_de_passe', 'oauth_refresh_token'])]
class BoiteMailConfig extends Model
{
    public const LIMITE = 50;

    /** Au-delà, une boîte active qui n'a pas été lue est signalée. */
    public const HEURES_SILENCE = 6;

    /** Une fin d'accès annoncée par Google est signalée à partir de là. */
    public const HEURES_AVANT_FIN = 48;

    /** Un nom d'hôte, ou « google » / « microsoft ». */
    public const NOM_DE_SERVEUR = '/^(?=.{4,150}$)(google|microsoft|[a-z0-9-]+(\.[a-z0-9-]+)+)$/i';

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
        'en_attente',
        'oauth_expire_le',
    ];

    protected $attributes = ['acces_refuse' => false, 'en_attente' => false];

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
            'en_attente' => 'boolean',
            'oauth_expire_le' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        // Un autre serveur numérote ses messages autrement : la relecture en arrière repart du début.
        static::updated(function (self $boite): void {
            if ($boite->wasChanged('serveur')) {
                RepriseCourriels::query()->where('boite_mail_id', $boite->id)->delete();
            }
        });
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
            $this->en_attente => EtatBoite::EnAttente,
            ! $this->aUnAcces() => Fournisseur::estRegle($this->fournisseur) ? EtatBoite::AConnecter : EtatBoite::NonReglee,
            $this->estInachevee() => EtatBoite::AFinir,
            $this->acces_refuse => EtatBoite::AReconnecter,
            ! $this->actif => EtatBoite::EnPause,
            $this->erreur !== null, $this->estMuette() => EtatBoite::AVerifier,
            default => EtatBoite::Connectee,
        };
    }

    /**
     * Un mot de passe a été saisi, mais l'adresse ne s'est encore jamais ouverte :
     * sa configuration n'est pas finie, ce n'est pas une panne à signaler.
     */
    public function estInachevee(): bool
    {
        return filled($this->mot_de_passe) && ($this->acces_refuse || $this->erreur !== null)
            && $this->connectee_le === null && $this->derniere_releve_at === null;
    }

    /**
     * Ni lue ni reconnectée depuis plusieurs heures, alors qu'elle est censée l'être.
     */
    public function estMuette(): bool
    {
        $vue = max($this->derniere_releve_at?->timestamp ?? 0, $this->connectee_le?->timestamp ?? 0);

        return $vue < now()->subHours(self::HEURES_SILENCE)->timestamp;
    }

    /**
     * Google a annoncé la fin de l'autorisation, et elle approche.
     */
    public function finitBientot(): bool
    {
        return filled($this->oauth_refresh_token) && ! $this->acces_refuse
            && $this->oauth_expire_le?->lte(now()->addHours(self::HEURES_AVANT_FIN)) === true;
    }

    /**
     * Ce qui se passe, ce qui manque et qui doit le faire. Lu par le propriétaire et par l'équipe technique.
     */
    public function etatEnClair(): string
    {
        $lecture = $this->derniere_releve_at?->translatedFormat('j F à H\hi');
        $chez = Fournisseur::libelle($this->fournisseur);

        return match ($this->etat()) {
            EtatBoite::EnAttente => 'Il manque le nom du serveur de cette adresse, à donner dans la console. Ensuite, il restera à taper le mot de passe.',
            EtatBoite::NonReglee => "Il manque l’accès {$chez} de Donalde, à créer une seule fois. Ensuite, un clic suffira pour ce compte.",
            EtatBoite::AConnecter => ($lecture === null ? '' : "Déconnectée, dernière lecture le {$lecture}. ").($this->fournisseur === Fournisseur::MOT_DE_PASSE
                ? 'Il reste à taper le mot de passe de cette boîte.'
                : "Il reste à cliquer sur « Connecter avec {$chez} », puis à accepter sur la page de {$chez}."),
            EtatBoite::AFinir => 'Cette adresse ne s’est encore jamais ouverte : son serveur, son adresse ou son mot de passe reste à confirmer.'.(filled($this->erreur) ? " Réponse du serveur : {$this->erreur}" : ''),
            EtatBoite::EnPause => 'Mise en pause : je ne la lis pas.',
            EtatBoite::Connectee => ($lecture === null ? 'Connectée, première lecture en cours.' : "Dernière lecture le {$lecture}.")
                .($this->oauth_expire_le === null ? '' : " {$chez} n’a donné l’accès que jusqu’au {$this->oauth_expire_le->translatedFormat('j F à H\hi')}."),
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
            'acces_refuse' => false, 'erreur' => null, 'erreur_le' => null, 'connectee_le' => null, 'oauth_expire_le' => null,
        ])->save();
    }

    /**
     * Le serveur n'est pas encore connu : ni lecture, ni alerte, ni bouton. Un
     * mot de passe déjà saisi pour un autre serveur est oublié.
     */
    public function mettreEnAttente(): void
    {
        $this->forceFill(['en_attente' => true]);
        $this->deconnecter();
    }

    /**
     * Le serveur est connu : le propriétaire peut connecter l'adresse.
     *
     * @param  string  $serveur  nom du serveur entrant, ou « google » / « microsoft » si l'adresse est chez eux
     */
    public function leverAttente(string $serveur, int $port = 993): void
    {
        $serveur = mb_strtolower(trim($serveur));
        $fournisseur = in_array($serveur, [Fournisseur::GOOGLE, Fournisseur::MICROSOFT], true) ? $serveur : Fournisseur::MOT_DE_PASSE;
        // Un accès gardé d'avant ne part jamais vers un nouveau serveur.
        $this->deconnecter();
        $this->forceFill([
            'en_attente' => false, 'fournisseur' => $fournisseur, 'dernier_uid' => null,
            'serveur' => $fournisseur === Fournisseur::MOT_DE_PASSE ? $serveur : Fournisseur::serveur($fournisseur, $this->identifiant),
            'port' => $fournisseur === Fournisseur::MOT_DE_PASSE ? $port : 993,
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
