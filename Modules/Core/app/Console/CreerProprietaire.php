<?php

namespace Modules\Core\Console;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Modules\Core\Enums\Role;

/**
 * Crée (ou met à jour) le compte unique du propriétaire de Donalde.
 */
class CreerProprietaire extends Command
{
    protected $signature = 'donalde:proprietaire
        {email : Adresse e-mail de connexion}
        {--nom=KEYMAN Constant : Nom affiché}
        {--telephone= : Numéro WhatsApp au format international (ex. 2250700000000)}
        {--mot-de-passe= : Mot de passe (demandé si absent)}
        {--super-admin : Donne le rôle de super administrateur (gestion de la plateforme)}';

    protected $description = 'Crée le compte du propriétaire de Donalde';

    public function handle(): int
    {
        $motDePasse = $this->option('mot-de-passe') ?: $this->secret('Mot de passe');

        if (! is_string($motDePasse) || strlen($motDePasse) < 10) {
            $this->error('Le mot de passe doit contenir au moins 10 caractères.');

            return self::FAILURE;
        }

        $utilisateur = User::query()->updateOrCreate(
            ['email' => $this->argument('email')],
            [
                'name' => $this->option('nom'),
                'telephone' => $this->option('telephone'),
                'password' => Hash::make($motDePasse),
            ],
        );
        $utilisateur->forceFill([
            'role' => $this->option('super-admin') ? Role::SuperAdmin : ($utilisateur->role ?? Role::Proprietaire),
            'actif' => true,
        ])->save();

        $this->info("Compte prêt : {$utilisateur->email} ({$utilisateur->libelleRole()})");

        return self::SUCCESS;
    }
}
