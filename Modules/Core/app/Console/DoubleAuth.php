<?php

namespace Modules\Core\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Modules\Core\Models\AuditLog;
use Modules\Core\Services\CodeParMail;

/**
 * Issue de secours sur le serveur : personne ne reste enfermé dehors si la
 * boîte d'envoi tombe et que les codes de secours sont perdus.
 */
class DoubleAuth extends Command
{
    protected $signature = 'donalde:double-auth
        {email? : Compte concerné ; sans adresse, montre tous les comptes}
        {--desactiver : Retire l’application, le code par mail et les codes de secours de ce compte}';

    protected $description = 'Montre la double authentification des comptes, ou la retire d’un compte enfermé dehors';

    public function handle(CodeParMail $codes): int
    {
        $email = mb_strtolower(trim((string) $this->argument('email')));
        $comptes = User::query()->when($email !== '', fn ($q) => $q->where('email', $email))->orderBy('id')->get();
        if ($comptes->isEmpty()) {
            $this->error('Aucun compte avec cette adresse.');

            return self::FAILURE;
        }

        if ($this->option('desactiver')) {
            if ($email === '') {
                $this->error('Donnez l’adresse du compte.');

                return self::FAILURE;
            }
            $compte = $comptes->first();
            $compte->desactiverDoubleAuth();
            AuditLog::noter('administration.double_auth_reinitialisee', $compte, acteur: 'systeme');
            $this->info("{$compte->email} : le mot de passe suffit de nouveau. Réactivez une protection depuis la page Sécurité.");

            return self::SUCCESS;
        }

        $this->line('Boîte d’envoi des codes : '.($codes->estPret() ? 'réglée ('.$codes->expediteur().').' : 'configuration pas terminée.'));
        $this->table(['Compte', 'Application', 'Code par mail', 'Codes de secours'], $comptes->map(fn (User $u): array => [
            $u->email, $u->applicationActive() ? 'active' : 'non', $u->codeMailActif() ? (string) $u->code_mail_adresse : 'non', $u->codesSecoursRestants(),
        ])->all());

        return self::SUCCESS;
    }
}
