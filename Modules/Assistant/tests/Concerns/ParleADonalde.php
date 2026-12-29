<?php

namespace Modules\Assistant\Tests\Concerns;

use App\Models\User;
use Modules\Core\Enums\Role;
use Modules\Core\Support\ContexteOutils;
use Modules\Core\Support\Outils;

/**
 * Simule ce que la personne écrit, puis ce que le modèle appelle.
 */
trait ParleADonalde
{
    private int $message = 0;

    private ?User $personne = null;

    private function dit(string $texte, Role $role = Role::Proprietaire): void
    {
        $this->personne ??= User::factory()->create(['role' => $role, 'actif' => true]);
        $precedent = $this->message ?: null;
        app(ContexteOutils::class)->definir(1, ++$this->message, $this->personne, $texte, $precedent);
    }

    /**
     * @param  array<string, mixed>  $parametres
     * @return array<string, mixed>
     */
    private function outil(string $nom, array $parametres = []): array
    {
        return app(Outils::class)->get($nom)->executer($parametres);
    }
}
