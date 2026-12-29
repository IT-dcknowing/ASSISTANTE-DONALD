<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Modules\Core\Concerns\AuthentificationDouble;
use Modules\Core\Enums\Role;

#[Fillable(['name', 'email', 'telephone', 'password'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'two_factor_dernier_pas'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use AuthentificationDouble, HasFactory, Notifiable;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => 'proprietaire',
        'actif' => true,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
            'actif' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_dernier_pas' => 'integer',
            'code_mail_actif_le' => 'datetime',
            'derniere_connexion_at' => 'datetime',
        ];
    }

    public function estSuperAdmin(): bool
    {
        return $this->role === Role::SuperAdmin;
    }

    public function libelleRole(): string
    {
        return ($this->role ?? Role::Proprietaire)->libelle();
    }
}
