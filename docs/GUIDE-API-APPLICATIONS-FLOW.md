# Guide d’intégration — API Standard Universelle (Suite Flow ↔ Donalde)

Ce document est à remettre aux développeurs de **TASKFLOW**, **SELFLOW**, **COMPTAFLOW**, **LEGALFLOW**, **RH-FLOW** et **GP-FLOW**.

> **Principe :** Au lieu d’inventer des routes différentes par application, les 6 applications utilisent **exactement le même contrat API standard** sous `/api/donald/...`, protégé par **Laravel Sanctum** (compte **Administrateur cabinet**, jamais Super Admin).  
> Aucun code de **Donalde** n’est à modifier.

---

## 1. Ce que chaque développeur doit vous renvoyer

1. **L’URL HTTPS** de l’application (ex. `https://taskflow.dc-knowing.com`).
2. **Un jeton Sanctum** généré sur un compte **Administrateur** (hors Super Admin) :
   ```bash
   php artisan tinker --execute="echo App\Models\User::where('email', 'EMAIL_ADMIN')->firstOrFail()->createToken('donald-api')->plainTextToken . PHP_EOL;"
   ```

---

## 2. Le contrat API Standard (identique dans les 6 applications)

Toutes les routes ci-dessous sont dans **`routes/api.php`** sous `middleware(['auth:sanctum'])` :

| Méthode | Endpoint standard | Rôle |
| --- | --- | --- |
| `GET` | `/api/donald/capabilities` | Renvoie **toutes les ressources/pages** de l’application (nom, description, champs autorisés, actions possibles) |
| `GET` | `/api/donald/{ressource}` | Lister / rechercher / paginer (`?q=...&page=1&per_page=25`) |
| `GET` | `/api/donald/{ressource}/{id}` | Lire une fiche complète avec ses relations |
| `POST` | `/api/donald/{ressource}` | Créer un enregistrement |
| `PUT` | `/api/donald/{ressource}/{id}` | Modifier un enregistrement |
| `DELETE` | `/api/donald/{ressource}/{id}` | Supprimer un enregistrement |
| `POST` | `/api/donald/actions/{action}` | Exécuter une action métier (ex. `valider_facture`, `cloturer_dossier`, `generer_paie`) |

*(Note : pour **TASKFLOW**, conserver aussi `GET/POST/PUT/DELETE /api/tasks` si déjà présent, ou le mapper sur la ressource `tasks`.)*

---

## 3. Où placer le code dans chaque projet Laravel

Créer un seul contrôleur : **`app/Http/Controllers/Api/DonaldStandardController.php`**.  
Chaque développeur y déclare simplement la carte `$ressources` avec **tous les modèles métier de son application** (tâches, clients, dossiers, factures, devis, écritures, employés, congés, paies, etc. — **en excluant** les tables super admin / tokens / mots de passe).

```php
<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class DonaldStandardController extends Controller
{
    /**
     * Déclarer ici TOUTES les ressources métier de l'application (hors Super Admin).
     * Exemple : 'tasks' => \App\Models\Task::class
     */
    private const RESSOURCES = [
        // 'tasks'    => \App\Models\Task::class,
        // 'clients'  => \App\Models\Client::class,
        // 'projects' => \App\Models\Project::class,
        // 'invoices' => \App\Models\Invoice::class,
    ];

    public function capabilities(): JsonResponse
    {
        $catalogue = [];
        foreach (self::RESSOURCES as $cle => $classe) {
            $modele = new $classe;
            $catalogue[$cle] = [
                'table' => $modele->getTable(),
                'colonnes' => Schema::getColumnListing($modele->getTable()),
                'methodes' => ['GET', 'POST', 'PUT', 'DELETE'],
            ];
        }

        return response()->json([
            'application' => config('app.name'),
            'ressources' => $catalogue,
        ]);
    }

    public function index(Request $request, string $ressource): JsonResponse
    {
        $classe = $this->resoudre($ressource);
        $q = trim((string) $request->query('q', ''));
        $requete = $classe::query()->latest('id');

        if ($q !== '') {
            $colonnes = Schema::getColumnListing((new $classe)->getTable());
            $requete->where(function ($sub) use ($colonnes, $q): void {
                foreach ($colonnes as $col) {
                    $sub->orWhere($col, 'like', "%{$q}%");
                }
            });
        }

        return response()->json($requete->paginate((int) $request->query('per_page', 25)));
    }

    public function show(string $ressource, int|string $id): JsonResponse
    {
        $classe = $this->resoudre($ressource);

        return response()->json(['data' => $classe::query()->findOrFail($id)]);
    }

    public function store(Request $request, string $ressource): JsonResponse
    {
        $classe = $this->resoudre($ressource);
        $donnees = $request->except(['id', 'created_at', 'updated_at']);
        $element = $classe::query()->create($donnees);

        return response()->json(['data' => $element], 201);
    }

    public function update(Request $request, string $ressource, int|string $id): JsonResponse
    {
        $classe = $this->resoudre($ressource);
        $element = $classe::query()->findOrFail($id);
        $element->update($request->except(['id', 'created_at', 'updated_at']));

        return response()->json(['data' => $element->fresh()]);
    }

    public function destroy(string $ressource, int|string $id): JsonResponse
    {
        $classe = $this->resoudre($ressource);
        $classe::query()->findOrFail($id)->delete();

        return response()->json(['ok' => true]);
    }

    private function resoudre(string $ressource): string
    {
        abort_unless(isset(self::RESSOURCES[$ressource]), 404, 'Ressource inconnue.');

        return self::RESSOURCES[$ressource];
    }
}
```

### Déclaration dans `routes/api.php` :
```php
use App\Http\Controllers\Api\DonaldStandardController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum'])->prefix('donald')->group(function () {
    Route::get('/capabilities', [DonaldStandardController::class, 'capabilities']);
    Route::get('/{ressource}', [DonaldStandardController::class, 'index']);
    Route::get('/{ressource}/{id}', [DonaldStandardController::class, 'show']);
    Route::post('/{ressource}', [DonaldStandardController::class, 'store']);
    Route::put('/{ressource}/{id}', [DonaldStandardController::class, 'update']);
    Route::delete('/{ressource}/{id}', [DonaldStandardController::class, 'destroy']);
});
```

---

## 4. Où vous saisissez ensuite les connexions dans Donalde
Dans **`https://donald.dc-knowing.com/console-dck/connexions`**, renseignez pour chaque application (**TASKFLOW**, **SELFLOW**, **COMPTAFLOW**, **LEGALFLOW**, **RH-FLOW**, **GP-FLOW**) son **URL HTTPS** et son **Jeton Sanctum**.
Donalde interroge automatiquement `/api/donald/capabilities` puis agit sur toutes les ressources déclarées.
