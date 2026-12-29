<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Crée (ou remet à niveau) les deux accès de Donalde : super administrateur
 * et administrateur. Seules les empreintes bcrypt des mots de passe sont
 * stockées ici, jamais les mots de passe en clair.
 */
return new class extends Migration
{
    /**
     * @var list<array{name: string, email: string, password: string, role: string}>
     */
    private array $acces = [
        [
            'name' => 'Super administrateur DC-KNOWING',
            'email' => 'it.dcknowing@gmail.com',
            'password' => '$2y$12$nOzwBqQb0m86iqViso2eSupdQiDOks.JguN4La93n8rzfcg8pI102',
            'role' => 'super_admin',
        ],
        [
            'name' => 'KEYMAN Constant',
            'email' => 'constant.keyman@dcknowing.com',
            'password' => '$2y$12$jqcyuhkVIfS3AuABINl1b.cuIT45i5SUXIoX7EujzdRDSwfqmuyCS',
            'role' => 'proprietaire',
        ],
    ];

    public function up(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        foreach ($this->acces as $compte) {
            $existe = DB::table('users')->where('email', $compte['email'])->exists();

            DB::table('users')->updateOrInsert(
                ['email' => $compte['email']],
                [
                    'name' => $compte['name'],
                    'password' => $compte['password'],
                    'role' => $compte['role'],
                    'actif' => true,
                    'email_verified_at' => now(),
                    'updated_at' => now(),
                ] + ($existe ? [] : ['created_at' => now()]),
            );
        }
    }

    public function down(): void
    {
        // Les comptes sont conservés : supprimer un accès se fait depuis la console d'administration.
    }
};
