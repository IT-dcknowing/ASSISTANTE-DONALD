<?php

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Modules\Administration\Models\ParametreConnexion;

/**
 * Nom d'expéditeur des e-mails saisi dans la console : « Donalde » devient « Donalde ».
 * L'adresse d'expédition et les autres connexions ne changent pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        $parametre = ParametreConnexion::query()->where('cle', 'mail.from.name')->first();
        if ($parametre === null) {
            return;
        }

        try {
            $nom = (string) $parametre->valeur;
        } catch (DecryptException) {
            return;
        }

        $nouveau = preg_replace('/\bDonald\b/u', 'Donalde', $nom);
        if ($nouveau !== null && $nouveau !== $nom) {
            $parametre->update(['valeur' => $nouveau]);
            Cache::forget('donalde.parametres_connexion');
        }
    }

    public function down(): void
    {
        // Texte affiché seulement : rien à défaire.
    }
};
