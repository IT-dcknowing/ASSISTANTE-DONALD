<?php

namespace Modules\Integrations\Services;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Administration\Models\DriveGoogle;
use Modules\Core\Models\AuditLog;
use Modules\Integrations\Contracts\Remplisseur;
use Modules\Integrations\Exceptions\RemplissageImpossible;
use Modules\Integrations\Models\Remplissage;
use Modules\Integrations\Support\ClasseurXlsx;
use RuntimeException;
use Throwable;

/**
 * Remplit un classeur en trois temps : lire et préparer (rien n'est touché),
 * écrire exactement ce qui a été préparé, et revenir en arrière sur demande.
 */
class RemplissageFichiers
{
    private const JOINT_MAX = 15_000_000;

    public function __construct(private Remplisseur $remplisseur, private ControleSaisies $controle, private FichiersGoogle $google) {}

    /**
     * Fichier joint à la discussion : l'original n'est jamais modifié, une copie remplie est remise.
     *
     * @param  array{nom: string, chemin: string, mime: string}  $piece
     */
    public function preparerJoint(User $auteur, array $piece, string $demande, string $donnees, string $corpus): Remplissage
    {
        $contenu = Storage::disk('local')->get($piece['chemin']);
        if ($contenu === null) {
            throw new RemplissageImpossible("« {$piece['nom']} » n’est plus disponible : joignez-le à nouveau.");
        }
        if (strlen($contenu) > self::JOINT_MAX) {
            throw new RemplissageImpossible("« {$piece['nom']} » est trop lourd pour être rempli ici (15 Mo maximum).");
        }

        return $this->preparer(['user_id' => $auteur->id, 'source' => 'joint', 'nom' => $piece['nom'], 'mime' => $piece['mime']], $contenu, $demande, $donnees, $corpus);
    }

    /**
     * Fichier Excel du Drive ou feuille Google.
     */
    public function preparerGoogle(User $auteur, string $id, string $demande, string $donnees, string $corpus): Remplissage
    {
        ['drive' => $drive, 'meta' => $meta] = $this->google->trouver($id);
        $genre = $this->google->genre($meta);
        if ($genre === 'sheet') {
            // Dit tout de suite si l'écriture n'est pas possible, avant de lire et de payer.
            $this->google->onglets($drive, $id);
        }

        return $this->preparer([
            'user_id' => $auteur->id, 'source' => $genre, 'nom' => Str::limit((string) $meta['name'], 250, ''), 'mime' => (string) $meta['mimeType'],
            'lien' => str_starts_with((string) ($meta['webViewLink'] ?? ''), 'https://') ? Str::limit((string) $meta['webViewLink'], 490, '') : null,
            'drive_id' => $drive->id, 'fichier_id' => $id,
        ], $this->google->telecharger($drive, $id, $genre), $demande, $donnees, $corpus);
    }

    /**
     * Écrit ce qui a été préparé, si le fichier n'a pas changé depuis.
     */
    public function appliquer(Remplissage $remplissage, string $acteur = 'donalde'): Remplissage
    {
        if (Remplissage::query()->whereKey($remplissage->id)->where('statut', 'propose')->update(['statut' => 'en_cours']) === 0) {
            throw new RemplissageImpossible('Ce remplissage a déjà été fait ou annulé.');
        }

        try {
            $champs = match ($remplissage->source) {
                'joint' => ['resultat' => $this->ranger($this->remplir($remplissage), $this->extension($remplissage))],
                'drive' => $this->appliquerDrive($remplissage),
                default => $this->appliquerSheet($remplissage),
            };
        } catch (Throwable $exception) {
            $remplissage->update(['statut' => 'propose']);
            throw $exception instanceof RemplissageImpossible || ! $exception instanceof RuntimeException ? $exception : new RemplissageImpossible($exception->getMessage());
        }

        $remplissage->update($champs + ['statut' => 'fait', 'fait_le' => now()]);
        AuditLog::noter('fichier.rempli', $remplissage, ['nom' => $remplissage->nom, 'source' => $remplissage->source, 'cases' => count($remplissage->modifs)], $acteur);

        return $remplissage;
    }

    /**
     * Remet dans Google ce que le fichier contenait avant.
     *
     * @return array{remises: int, gardees: list<string>} Cases remises, et celles que quelqu'un a changées depuis
     */
    public function annuler(Remplissage $remplissage, string $acteur = 'donalde'): array
    {
        if (! $remplissage->chezGoogle()) {
            throw new RemplissageImpossible('Votre fichier d’origine n’a pas été modifié : seule une copie remplie vous a été remise.');
        }
        if ($remplissage->statut !== 'fait') {
            throw new RemplissageImpossible($remplissage->statut === 'annule' ? 'Ce fichier a déjà été remis comme avant.' : 'Ce fichier n’a pas été rempli.');
        }

        $drive = $this->drive($remplissage);
        $gardees = [];
        $modifs = $remplissage->modifs;
        if ($remplissage->source === 'drive') {
            if ($this->google->empreinte($drive, $remplissage->fichier_id) !== $remplissage->empreinte_apres) {
                throw new RemplissageImpossible('Le fichier a été modifié depuis : le remettre comme avant effacerait ces changements. La copie d’avant se télécharge depuis le compte rendu.');
            }
            $this->google->deposer($drive, $remplissage->fichier_id, (string) Storage::disk('local')->get($remplissage->copie), (string) $remplissage->mime);
        } else {
            $actuel = $this->ouvrir($this->google->telecharger($drive, $remplissage->fichier_id, 'sheet'));
            $intacte = fn (array $m): bool => $actuel->feuille($m['feuille']) !== null && $actuel->lire($m['feuille'], $m['cellule'])['formule'] === null
                && self::memeValeur($actuel->lire($m['feuille'], $m['cellule']), $m);
            $gardees = collect($modifs)->reject($intacte)->pluck('cellule')->values()->all();
            $modifs = array_values(array_filter($modifs, $intacte));
            if ($modifs === []) {
                throw new RemplissageImpossible('Toutes ces cases ont été changées depuis : rien n’a été remis.');
            }
            $this->google->ecrire($drive, $remplissage->fichier_id, $modifs, avant: true);
        }

        $remplissage->update(['statut' => 'annule', 'annule_le' => now()]);
        AuditLog::noter('fichier.remis', $remplissage, ['nom' => $remplissage->nom, 'cases' => count($modifs)], $acteur);

        return ['remises' => count($modifs), 'gardees' => $gardees];
    }

    /**
     * @param  array<string, mixed>  $champs
     */
    private function preparer(array $champs, string $contenu, string $demande, string $donnees, string $corpus): Remplissage
    {
        if (! $this->remplisseur->estDisponible()) {
            throw new RemplissageImpossible('La lecture des fichiers n’est pas disponible : la clé Claude n’est pas renseignée dans la console.');
        }

        try {
            $classeur = $this->ouvrir($contenu);
            $texte = $classeur->enTexte();
        } catch (RuntimeException $exception) {
            throw new RemplissageImpossible($exception->getMessage());
        }
        $proposition = $this->remplisseur->proposer($texte, $demande, $donnees);
        if ($proposition === null) {
            throw new RemplissageImpossible('Je n’ai pas réussi à lire ce fichier pour le remplir. Rien n’a été écrit ; redemandez-le-moi dans un instant.');
        }

        $remplissage = new Remplissage($champs + $this->controle->controler($classeur, $proposition, $corpus));
        $remplissage->copie = $this->ranger($contenu, $this->extension($remplissage));
        $remplissage->save();

        return $remplissage;
    }

    /**
     * @return array<string, mixed>
     */
    private function appliquerDrive(Remplissage $remplissage): array
    {
        $drive = $this->drive($remplissage);
        $meta = $this->google->trouver($remplissage->fichier_id)['meta'];
        $original = (string) Storage::disk('local')->get($remplissage->copie);
        if (($meta['md5Checksum'] ?? null) !== md5($original)) {
            throw new RemplissageImpossible('Le fichier vient d’être modifié par quelqu’un d’autre : rien n’a été écrit. Redemandez-moi de le remplir, je repartirai de la nouvelle version.');
        }
        $contenu = $this->remplir($remplissage);

        return [
            'empreinte_apres' => $this->google->deposer($drive, $remplissage->fichier_id, $contenu, (string) $remplissage->mime, $meta['headRevisionId'] ?? null) ?? md5($contenu),
            'resultat' => $this->ranger($contenu, $this->extension($remplissage)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function appliquerSheet(Remplissage $remplissage): array
    {
        $drive = $this->drive($remplissage);
        $actuel = $this->ouvrir($this->google->telecharger($drive, $remplissage->fichier_id, 'sheet'));
        foreach ($remplissage->modifs as $m) {
            $case = $actuel->feuille($m['feuille']) !== null ? $actuel->lire($m['feuille'], $m['cellule']) : null;
            if ($case === null || $case['formule'] !== null || $case['brut'] !== $m['avant']['brut']) {
                throw new RemplissageImpossible("La case {$m['cellule']} vient d’être modifiée par quelqu’un d’autre : rien n’a été écrit. Redemandez-moi de remplir la feuille.");
            }
        }
        $this->google->ecrire($drive, $remplissage->fichier_id, $remplissage->modifs);

        return [];
    }

    private function remplir(Remplissage $remplissage): string
    {
        return $this->avecFichier((string) Storage::disk('local')->get($remplissage->copie), function (string $chemin) use ($remplissage): string {
            $classeur = ClasseurXlsx::ouvrir($chemin);
            foreach ($remplissage->modifs as $modif) {
                $classeur->ecrire($modif['feuille'], $modif['cellule'], $modif['type'], $modif['valeur']);
            }
            $sortie = $chemin.'-rempli';
            try {
                $classeur->enregistrer($sortie);
                // Relu avant d'être remis : un fichier qui ne se rouvre pas ne part pas.
                $relu = ClasseurXlsx::ouvrir($sortie);
                foreach ($remplissage->modifs as $modif) {
                    if (! self::memeValeur($relu->lire($modif['feuille'], $modif['cellule']), $modif)) {
                        throw new RuntimeException("La case {$modif['cellule']} n’a pas été écrite correctement : le fichier n’est pas remis.");
                    }
                }

                return (string) file_get_contents($sortie);
            } finally {
                @unlink($sortie);
            }
        });
    }

    /**
     * La case contient-elle ce qui a été écrit ?
     *
     * @param  array<string, mixed>  $case
     * @param  array<string, mixed>  $modif
     */
    private static function memeValeur(array $case, array $modif): bool
    {
        return match ($modif['type']) {
            'nombre', 'pourcentage' => is_numeric($case['brut']) && abs((float) $case['brut'] - (float) $modif['valeur']) < 1e-9 * max(1, abs((float) $modif['valeur'])),
            'booleen' => $case['brut'] === ($modif['valeur'] ? '1' : '0'),
            'date' => $case['valeur'] === $modif['affiche'],
            default => trim($case['brut']) === trim((string) $modif['valeur']),
        };
    }

    private function ouvrir(string $contenu): ClasseurXlsx
    {
        // Le classeur reste lisible après l'effacement du fichier temporaire : les feuilles sont chargées d'abord.
        return $this->avecFichier($contenu, function (string $chemin): ClasseurXlsx {
            $classeur = ClasseurXlsx::ouvrir($chemin);
            $classeur->toutCharger();

            return $classeur;
        });
    }

    /**
     * @template T
     *
     * @param  Closure(string): T  $action
     * @return T
     */
    private function avecFichier(string $contenu, Closure $action): mixed
    {
        $chemin = (string) tempnam(sys_get_temp_dir(), 'donalde');
        try {
            file_put_contents($chemin, $contenu);

            return $action($chemin);
        } finally {
            @unlink($chemin);
        }
    }

    private function drive(Remplissage $remplissage): DriveGoogle
    {
        return $remplissage->drive?->actif ? $remplissage->drive : throw new RemplissageImpossible('Le compte Google qui ouvrait ce fichier n’est plus relié.');
    }

    private function ranger(string $contenu, string $extension): string
    {
        $chemin = Remplissage::DOSSIER.'/'.Str::random(40).$extension;
        Storage::disk('local')->put($chemin, $contenu);

        return $chemin;
    }

    private function extension(Remplissage $remplissage): string
    {
        return str_contains(strtolower((string) $remplissage->mime), 'macroenabled') || str_ends_with(strtolower($remplissage->nom), '.xlsm') ? '.xlsm' : '.xlsx';
    }
}
