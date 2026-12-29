<?php

namespace Modules\Core\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Modules\Core\Enums\Role;
use Modules\Core\Models\AuditLog;

/**
 * Crée les accès initiaux (super administrateur et administrateur) à partir
 * d'un fichier hors dépôt (scripts/acces.env) ou, à défaut, des variables
 * SUPERADMIN_* et ADMIN_* du .env. Lancée automatiquement après chaque
 * « php artisan migrate » (option --auto). Un compte existant garde son
 * mot de passe, sauf avec --reinitialiser.
 */
class CreerAcces extends Command
{
    protected $signature = 'donalde:acces
        {fichier=scripts/acces.env : Fichier des accès (format CLE=valeur)}
        {--reinitialiser : Remplace aussi le mot de passe des comptes existants}
        {--auto : Lancement après migration : ne fait rien si aucun accès n\'est renseigné}';

    protected $description = 'Crée les accès super administrateur et administrateur de Donalde';

    public function handle(): int
    {
        $chemin = base_path((string) $this->argument('fichier'));
        $valeurs = is_file($chemin) ? $this->lire($chemin) : array_filter((array) config('core.acces'), 'filled');

        if (blank($valeurs['SUPERADMIN_EMAIL'] ?? null) && blank($valeurs['ADMIN_EMAIL'] ?? null)) {
            if ($this->option('auto')) {
                return self::SUCCESS;
            }

            $this->error("Aucun accès trouvé : remplissez {$this->argument('fichier')} (modèle : scripts/acces.env.example) ou les variables SUPERADMIN_* et ADMIN_* du .env.");

            return self::FAILURE;
        }

        $comptes = [
            ['SUPERADMIN', Role::SuperAdmin, 'Super administrateur'],
            ['ADMIN', Role::Proprietaire, 'KEYMAN Constant'],
        ];

        $traites = 0;

        foreach ($comptes as [$prefixe, $role, $nomParDefaut]) {
            $email = $valeurs["{$prefixe}_EMAIL"] ?? '';
            $motDePasse = $valeurs["{$prefixe}_MOT_DE_PASSE"] ?? '';

            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($motDePasse) < 10) {
                $this->error("{$prefixe} : adresse invalide ou mot de passe de moins de 10 caractères.");

                return self::FAILURE;
            }

            $utilisateur = User::query()->firstOrNew(['email' => $email]);
            $nouveau = ! $utilisateur->exists;

            if ($this->option('auto') && ! $nouveau) {
                continue;
            }

            $traites++;
            $utilisateur->name = $valeurs["{$prefixe}_NOM"] ?? $utilisateur->name ?? $nomParDefaut;

            if ($nouveau || $this->option('reinitialiser')) {
                $utilisateur->password = $motDePasse;
            }

            $utilisateur->forceFill(['role' => $role, 'actif' => true, 'email_verified_at' => $utilisateur->email_verified_at ?? now()])->save();
            AuditLog::noter($nouveau ? 'acces.cree' : 'acces.mis_a_jour', $utilisateur, ['role' => $role->value], 'systeme');

            $this->info(sprintf('%s %s : %s', $nouveau ? 'Créé' : 'Mis à jour', $role->libelle(), $email));
        }

        if ($traites === 0) {
            return self::SUCCESS;
        }

        $this->warn('Accès prêts. Supprimez ensuite scripts/acces.env (ou les mots de passe du .env), puis activez la double authentification (menu Sécurité).');

        return self::SUCCESS;
    }

    /**
     * @return array<string, string>
     */
    private function lire(string $chemin): array
    {
        $valeurs = [];
        foreach (file($chemin, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $ligne) {
            if (str_starts_with(trim($ligne), '#') || ! str_contains($ligne, '=')) {
                continue;
            }
            [$cle, $valeur] = explode('=', $ligne, 2);
            $cle = trim(str_replace("\u{FEFF}", '', $cle));
            $valeurs[$cle] = trim(trim($valeur), "\"'");
        }

        return $valeurs;
    }
}
