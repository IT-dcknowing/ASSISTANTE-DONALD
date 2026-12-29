<?php

namespace Modules\Core\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Core\Models\AuditLog;
use Modules\Core\Models\Setting;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Page Profil regroupant le profil du propriétaire/utilisateur et celui de Donalde
 * (nom, fonction, présentation et photos de profil).
 */
class ProfilController extends Controller
{
    public function index(Request $request): View
    {
        $utilisateur = $request->user();
        $donald = [
            'nom' => (string) Setting::lire('donald.nom', 'Donalde'),
            'fonction' => (string) Setting::lire('donald.fonction', 'Assistante générale'),
            'bio' => (string) Setting::lire('donald.bio', 'Assistante générale IA du cabinet DC-KNOWING.'),
            'avatar' => Setting::lire('donald.avatar_chemin'),
        ];

        return view('core::pages.profil', compact('utilisateur', 'donald'));
    }

    public function updateUtilisateur(Request $request): RedirectResponse
    {
        $utilisateur = $request->user();
        $donnees = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($utilisateur->id)],
            'photo' => ['nullable', 'image', 'max:2048'],
            'retirer_photo' => ['nullable', 'boolean'],
        ]);

        $chemin = $utilisateur->avatar_chemin;
        if ((bool) ($donnees['retirer_photo'] ?? false) && $chemin) {
            Storage::disk('public')->delete($chemin);
            $chemin = null;
        }
        if ($request->hasFile('photo')) {
            if ($chemin) {
                Storage::disk('public')->delete($chemin);
            }
            $chemin = $request->file('photo')->store('avatars/utilisateurs', 'public');
        }

        $utilisateur->forceFill([
            'name' => trim($donnees['name']),
            'email' => trim($donnees['email']),
            'avatar_chemin' => $chemin,
        ])->save();

        AuditLog::noter('profil.utilisateur_modifie', $utilisateur);

        return back()->with('succes', 'Votre profil a été mis à jour.');
    }

    public function updateDonald(Request $request): RedirectResponse
    {
        $donnees = $request->validate([
            'nom' => ['required', 'string', 'max:60'],
            'fonction' => ['required', 'string', 'max:120'],
            'bio' => ['nullable', 'string', 'max:500'],
            'photo' => ['nullable', 'image', 'max:2048'],
            'retirer_photo' => ['nullable', 'boolean'],
        ]);

        $chemin = Setting::lire('donald.avatar_chemin');
        if ((bool) ($donnees['retirer_photo'] ?? false) && $chemin) {
            Storage::disk('public')->delete((string) $chemin);
            $chemin = null;
        }
        if ($request->hasFile('photo')) {
            if ($chemin) {
                Storage::disk('public')->delete((string) $chemin);
            }
            $chemin = $request->file('photo')->store('avatars/donald', 'public');
        }

        Setting::ecrire('donald.nom', trim($donnees['nom']));
        Setting::ecrire('donald.fonction', trim($donnees['fonction']));
        Setting::ecrire('donald.bio', trim((string) ($donnees['bio'] ?? '')));
        Setting::ecrire('donald.avatar_chemin', $chemin);

        AuditLog::noter('profil.donald_modifie', acteur: 'utilisateur');

        return back()->with('succes', 'Le profil de Donalde a été mis à jour.');
    }

    public function photo(Request $request, string $qui): BinaryFileResponse
    {
        $chemin = match ($qui) {
            'donald' => Setting::lire('donald.avatar_chemin'),
            'utilisateur' => $request->user()->avatar_chemin,
            default => abort(404),
        };

        if (! $chemin || ! Storage::disk('public')->exists((string) $chemin)) {
            abort(404);
        }

        return response()->file(Storage::disk('public')->path((string) $chemin));
    }
}
