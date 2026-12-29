<?php

namespace Modules\Courriels\Enums;

/**
 * Classement des courriels dans Donalde (la boîte réelle n'est jamais modifiée).
 */
enum CategorieCourriel: string
{
    case Client = 'client';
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
            self::Client => 'client du cabinet ou de Constant',
            self::Administration => 'DGI, CNPS, FDFP, CNAM, inspection du travail, tribunal, douane, ministère, mairie',
            self::Finances => 'banque, Mobile Money, facture ou relance d’un fournisseur, abonnement, paiement',
            self::Equipe => 'collaborateur ou candidat du cabinet DC-KNOWING',
            self::Partenaire => 'partenaire, prospect, confrère, école ou organisme professionnel',
            self::Personnel => 'famille, Église, études, amis, santé',
            self::Automatique => 'notification d’un logiciel ou d’un site, confirmation, alerte technique, code',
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
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $c): array => [$c->value => $c->libelle()])->all();
    }
}
