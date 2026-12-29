<?php

namespace Modules\Documents\Enums;

use Modules\Courriels\Enums\CategorieCourriel;
use Modules\Tiers\Enums\TypeTiers;

/**
 * Premier niveau du rangement ; viennent ensuite le dossier (client, organisme…),
 * puis le mois d'arrivée.
 */
enum Espace: string
{
    case Clients = 'clients';
    case Administrations = 'administrations';
    case Cabinet = 'cabinet';
    case Finances = 'finances';
    case Partenaires = 'partenaires';
    case Personnel = 'personnel';
    case AClasser = 'a-classer';

    public function libelle(): string
    {
        return match ($this) {
            self::Clients => 'Clients',
            self::Administrations => 'Administrations',
            self::Cabinet => 'Cabinet et équipe',
            self::Finances => 'Banque et factures',
            self::Partenaires => 'Partenaires et prospects',
            self::Personnel => 'Personnel',
            self::AClasser => 'À classer',
        };
    }

    public function icone(): string
    {
        return match ($this) {
            self::Clients => 'clients',
            self::Administrations => 'serveur',
            self::Cabinet => 'utilisateurs',
            self::Finances => 'finances',
            self::Partenaires => 'contacts',
            self::Personnel => 'soleil',
            self::AClasser => 'alerte',
        };
    }

    public static function duCourriel(?CategorieCourriel $categorie): self
    {
        return match ($categorie) {
            CategorieCourriel::Client => self::Clients,
            CategorieCourriel::Administration => self::Administrations,
            CategorieCourriel::Finances => self::Finances,
            CategorieCourriel::Equipe => self::Cabinet,
            CategorieCourriel::Partenaire => self::Partenaires,
            CategorieCourriel::Personnel => self::Personnel,
            default => self::AClasser,
        };
    }

    public static function duTiers(TypeTiers $type): self
    {
        return match ($type) {
            TypeTiers::Client => self::Clients,
            TypeTiers::Fournisseur => self::Finances,
            TypeTiers::Prospect, TypeTiers::Partenaire => self::Partenaires,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return array_column(array_map(fn (self $e): array => [$e->value, $e->libelle()], self::cases()), 1, 0);
    }
}
