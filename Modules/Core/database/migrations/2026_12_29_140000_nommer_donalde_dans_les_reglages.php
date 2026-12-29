<?php

use Illuminate\Database\Migrations\Migration;
use Modules\Core\Models\Setting;

/**
 * Le nom affiché passe de « Donalde » à « Donalde » dans le profil déjà enregistré.
 * Les clés de réglage ne changent pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (Setting::query()->whereIn('cle', ['donald.nom', 'donald.fonction', 'donald.bio'])->get() as $reglage) {
            $nouveau = preg_replace('/\bDonald\b/u', 'Donalde', (string) $reglage->valeur);

            if ($nouveau !== null && $nouveau !== (string) $reglage->valeur) {
                Setting::ecrire($reglage->cle, $nouveau);
            }
        }
    }

    public function down(): void
    {
        // Texte affiché seulement : rien à défaire.
    }
};
