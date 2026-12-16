<?php

namespace Modules\Administration\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Modules\Core\Models\AuditLog;

/**
 * Maintenance Super Admin : permet de réinitialiser toutes les données
 * métier/de test de l'application tout en conservant les comptes utilisateurs,
 * les clés de connexion et le journal d'audit.
 */
class MaintenanceController extends Controller
{
    /** Tables toujours préservées lors d'une réinitialisation. */
    private const TABLES_PROTEGEES = [
        'users',
        'password_reset_tokens',
        'migrations',
        'parametres_connexion',
        'coffre_cles',
        'journal_audit',
        'sessions',
        'sqlite_sequence',
    ];

    public function index(): View
    {
        $tables = $this->tablesApplicatives(conserverMemoire: false)
            ->map(fn (string $table): array => [
                'nom' => $table,
                'lignes' => DB::table($table)->count(),
            ])
            ->values();

        $totalLignes = $tables->sum('lignes');

        return view('administration::pages.maintenance', compact('tables', 'totalLignes'));
    }

    public function vider(Request $request): RedirectResponse
    {
        $donnees = $request->validate([
            'confirmation' => ['required', 'in:VIDER'],
            'conserver_memoire' => ['nullable', 'boolean'],
        ], [
            'confirmation.in' => 'Saisissez exactement VIDER en majuscules pour confirmer la remise à zéro.',
        ]);

        $conserverMemoire = (bool) ($donnees['conserver_memoire'] ?? false);
        $tables = $this->tablesApplicatives($conserverMemoire);
        $supprimees = 0;

        Schema::disableForeignKeyConstraints();

        try {
            foreach ($tables as $table) {
                $supprimees += DB::table($table)->count();
                DB::table($table)->delete();
            }
        } finally {
            Schema::enableForeignKeyConstraints();
        }

        foreach (['reunions', 'travaux'] as $dossier) {
            if (Storage::disk('local')->exists($dossier)) {
                Storage::disk('local')->deleteDirectory($dossier);
            }
        }
        if (! $conserverMemoire && Storage::disk('local')->exists('memoire')) {
            Storage::disk('local')->deleteDirectory('memoire');
        }

        AuditLog::noter('administration.application_videe', details: [
            'tables' => $tables->count(),
            'lignes_supprimees' => $supprimees,
            'memoire_conservee' => $conserverMemoire,
        ]);

        return redirect()
            ->route('admin.maintenance.index')
            ->with('succes', "Application remise à neuf : {$supprimees} enregistrement(s) supprimé(s). Les utilisateurs et vos clés sont conservés.");
    }

    /**
     * @return Collection<int, string>
     */
    private function tablesApplicatives(bool $conserverMemoire): Collection
    {
        $protegees = self::TABLES_PROTEGEES;
        if ($conserverMemoire) {
            $protegees[] = 'memoire_categories';
            $protegees[] = 'memoire_entrees';
        }

        $baseCourante = DB::getDatabaseName();
        $estSqlite = DB::getDriverName() === 'sqlite';

        return collect(Schema::getTables())
            ->filter(function (array $table) use ($baseCourante, $estSqlite): bool {
                $schema = $table['schema'] ?? null;

                return $estSqlite || $schema === null || $schema === '' || $schema === $baseCourante;
            })
            ->pluck('name')
            ->reject(fn (string $table): bool => in_array($table, $protegees, true) || str_starts_with($table, 'sqlite_'))
            ->filter(fn (string $table): bool => Schema::hasTable($table))
            ->sort()
            ->values();
    }
}
