<?php

namespace Modules\Courriels\Enums;

/**
 * Classement des courriels dans Donalde (la boîte réelle n'est jamais modifiée).
 */
enum CategorieCourriel: string
{
    case Client = 'client';
    /** Se présente comme un client, mais aucune fiche ne le confirme : au propriétaire de le dire. */
    case AConfirmer = 'a_confirmer';
    case Administration = 'administration';
    case Finances = 'finances';
    case Equipe = 'equipe';
    case Partenaire = 'partenaire';
    case Personnel = 'personnel';
    case Automatique = 'automatique';
    case Infolettre = 'infolettre';
    case Indesirable = 'indesirable';

    public function libelle(): string
    {
        return match ($this) {
            self::Client => 'Clients',
            self::AConfirmer => 'Clients à confirmer',
            self::Administration => 'Administrations',
            self::Finances => 'Banque et factures',
            self::Equipe => 'Équipe du cabinet',
            self::Partenaire => 'Partenaires et prospects',
            self::Personnel => 'Personnel',
            self::Automatique => 'Messages automatiques',
            self::Infolettre => 'Infolettres et publicités',
            self::Indesirable => 'Indésirables',
        };
    }

    /**
     * Précision donnée à Claude pour classer.
     */
    public function definition(): string
    {
        return match ($this) {
            self::Client => 'personne ou entreprise que le cabinet suit et à qui il rend un service payant. Jamais un logiciel, un site, une banque ou un fournisseur dont Constant est lui-même l’utilisateur : « votre compte » ou « cher client » ne fait pas de l’expéditeur un client',
            self::AConfirmer => 'client probable, sans fiche ni confirmation',
            self::Administration => 'DGI, CNPS, FDFP, CNAM, inspection du travail, tribunal, douane, ministère, mairie',
            self::Finances => 'banque, Mobile Money, facture ou relance d’un fournisseur, abonnement, paiement',
            self::Equipe => 'collaborateur ou candidat du cabinet DC-KNOWING',
            self::Partenaire => 'partenaire, prospect, confrère, école ou organisme professionnel',
            self::Personnel => 'famille, Église, études, amis, santé',
            self::Automatique => 'message envoyé par un logiciel ou un site sans que personne l’écrive : avis de connexion, de sécurité ou d’usage d’un service en ligne, confirmation, alerte technique, code',
            self::Infolettre => 'infolettre, publicité, annonce envoyée en nombre',
            self::Indesirable => 'pourriel ou tentative d’escroquerie manifeste',
        };
    }

    /**
     * Catégories qui n'attendent jamais rien : ni suivi, ni rappel.
     */
    public function estSansSuite(): bool
    {
        return in_array($this, [self::Infolettre, self::Indesirable], true);
    }

    /**
     * Catégories « de fond », résumées en une ligne dans le briefing.
     *
     * @return list<string>
     */
    public static function secondaires(): array
    {
        return [self::Automatique->value, self::Infolettre->value, self::Indesirable->value];
    }

    /**
     * Ce que la lecture ou le propriétaire peuvent choisir : « à confirmer » se déduit, il ne se choisit pas.
     *
     * @return list<self>
     */
    public static function auChoix(): array
    {
        return array_values(array_filter(self::cases(), fn (self $c): bool => $c !== self::AConfirmer));
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::auChoix())->mapWithKeys(fn (self $c): array => [$c->value => $c->libelle()])->all();
    }
}
