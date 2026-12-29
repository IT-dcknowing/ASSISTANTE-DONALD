# Mettre l'accès de Donalde dans le code de TaskFlow

À faire plus tard, et seulement si vous en avez besoin : tant que Donalde et TaskFlow sont sur le même serveur, la commande `php artisan donalde:taskflow` de Donalde donne déjà le même accès. Le code devient utile si TaskFlow change de serveur.

Deux façons, pour le même résultat :

- **La plus simple :** le script `installer-donalde.php`, qui fait tout seul les étapes 1 à 4.
- **À la main :** les étapes ci-dessous.

## 1. Ajouter 4 fichiers

Ils sont tous nouveaux, rien n'est remplacé. Copiez le contenu du dossier `code-taskflow` dans le dossier de TaskFlow, celui qui contient `artisan`. Chaque fichier va à cette place :

| Fichier | Où le mettre |
| --- | --- |
| `AccesDonalde.php` | `app/Http/Middleware/` |
| `DonaldeController.php` | `app/Http/Controllers/Api/` |
| `donalde.php` (adresses) | `routes/` |
| `donalde.php` (réglages) | `config/` |

Les deux derniers portent le même nom : ne les inversez pas.

## 2. Ajouter une ligne à un fichier existant

Ouvrez `routes/api.php`. Allez tout en bas, après la dernière ligne, qui est `});`. Ajoutez en dessous :

```php
require __DIR__.'/donalde.php';
```

La fin du fichier ressemble alors à ceci :

```php
    Route::delete('/{id}', [AuthController::class, 'deleteNote']);
});

require __DIR__.'/donalde.php';
```

## 3. Fabriquer le jeton

Sur le serveur, dans le terminal :

```
php -r '$t=bin2hex(random_bytes(32)); echo "Jeton pour Donalde : $t\nDONALDE_JETON_SHA256=".hash("sha256",$t)."\n";'
```

Le jeton est un mot de passe : il va seulement dans Donalde, à l'étape 5.

## 4. Ajouter les lignes dans le `.env` de TaskFlow

```
DONALDE_JETON_SHA256=la_valeur_affichee
DONALDE_JETON_EXPIRE_LE=2027-12-31
DONALDE_COMPTE_ID=12
DONALDE_DROITS=lire,ecrire,message,supprimer
```

Remplacez 12 par le numéro de Constant, puis lancez `php artisan optimize:clear` dans le dossier de TaskFlow.

## 5. Coller le jeton dans Donalde

**Console**, puis **Connexions**, **Suite Flow**, **TASKFLOW**, **Réglage avancé** : l'adresse de TaskFlow en https et le jeton.

Dès que les deux sont remplis, Donalde passe par cet accès et n'utilise plus le dossier. Il n'y a jamais de doublon : une demande suit un seul chemin. Pour revenir au `.env`, effacez l'adresse et le jeton dans la console. Pour savoir lequel sert : `php artisan donalde:taskflow`.

## Le contenu des 4 fichiers

{{FICHIERS}}
