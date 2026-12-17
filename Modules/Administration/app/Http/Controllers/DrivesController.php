<?php

namespace Modules\Administration\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Administration\Models\DriveGoogle;
use Modules\Core\Models\AuditLog;

/**
 * Gestion multi-comptes Google Drive dans la console Super Admin.
 */
class DrivesController extends Controller
{
    public function index(): View
    {
        $drives = DriveGoogle::query()->orderBy('type')->orderBy('id')->get();

        return view('administration::pages.drives', compact('drives'));
    }

    public function store(Request $request): RedirectResponse
    {
        $donnees = $request->validate([
            'type' => ['required', 'in:cabinet,personnel,autre'],
            'libelle' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email', 'max:180'],
            'client_id' => ['required', 'string', 'max:255'],
            'client_secret' => ['required', 'string', 'max:500'],
            'refresh_token' => ['required', 'string', 'max:2000'],
            'dossier_id' => ['nullable', 'string', 'max:120'],
        ]);

        $drive = DriveGoogle::query()->create([
            'type' => $donnees['type'],
            'libelle' => trim($donnees['libelle']),
            'email' => isset($donnees['email']) && trim($donnees['email']) !== '' ? trim($donnees['email']) : null,
            'client_id' => trim($donnees['client_id']),
            'client_secret' => trim($donnees['client_secret']),
            'refresh_token' => trim($donnees['refresh_token']),
            'dossier_id' => isset($donnees['dossier_id']) && trim($donnees['dossier_id']) !== '' ? trim($donnees['dossier_id']) : null,
            'actif' => true,
        ]);

        AuditLog::noter('administration.drive_ajoute', $drive, ['type' => $drive->type, 'libelle' => $drive->libelle]);

        return redirect()->route('admin.drives.index')->with('succes', "Google Drive « {$drive->libelle} » ajouté.");
    }

    public function basculer(DriveGoogle $drive): RedirectResponse
    {
        $drive->update(['actif' => ! $drive->actif]);

        return back()->with('succes', $drive->actif ? "Drive « {$drive->libelle} » activé." : "Drive « {$drive->libelle} » mis en pause.");
    }

    public function destroy(DriveGoogle $drive): RedirectResponse
    {
        $nom = $drive->libelle;
        AuditLog::noter('administration.drive_supprime', $drive, ['libelle' => $nom]);
        $drive->delete();

        return redirect()->route('admin.drives.index')->with('succes', "Google Drive « {$nom} » supprimé.");
    }
}
