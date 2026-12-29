<?php

namespace Modules\Administration\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Modules\Administration\Services\RemiseANeuf;
use Modules\Agenda\Services\PlacesAgenda;
use Modules\Courriels\Support\Fournisseur;
use RuntimeException;

/**
 * Montre ce qu'une remise à neuf effacerait, et n'efface qu'avec --confirmer=VIDER.
 */
class RemettreANeuf extends Command
{
    protected $signature = 'donalde:remise-a-neuf
        {--essai=* : Adresse d’un compte d’essai à retirer (répéter l’option pour chacune)}
        {--nom=* : Autre mot à rechercher à la fin, par exemple un nom de personne}
        {--garder-memoire : Garde toute la Mémoire IA, avec ce qui y a été ajouté}
        {--confirmer= : Écrire VIDER pour effacer ; sans cela, rien n’est touché}';

    protected $description = 'Remet Donalde à neuf après des essais, avec sa mémoire de base (montre d’abord ce qui partira)';

    public function handle(RemiseANeuf $remise, PlacesAgenda $places): int
    {
        $essais = array_values(array_unique(array_map(fn (string $a): string => mb_strtolower(trim($a)), (array) $this->option('essai'))));
        $garderMemoire = (bool) $this->option('garder-memoire');
        $places->identifier();

        $connues = $remise->adresses();
        foreach ($essais as $adresse) {
            if (filter_var($adresse, FILTER_VALIDATE_EMAIL) === false) {
                $this->error("{$adresse} : ce n’est pas une adresse e-mail. Rien n’a été effacé.");

                return self::FAILURE;
            }
            if (! $connues->contains(fn (string $c): bool => Fournisseur::memeAdresse($c, $adresse))) {
                $this->warn("{$adresse} : aucun compte de ce nom n’est relié. Vérifiez l’orthographe.");
            }
        }

        $this->montrer($remise->apercu($garderMemoire), $essais, $connues->reject(fn (string $c): bool => collect($essais)->contains(fn (string $e): bool => Fournisseur::memeAdresse($c, $e)))->all());

        $confirmation = (string) $this->option('confirmer');
        if ($confirmation !== RemiseANeuf::MOT_DE_CONFIRMATION) {
            $this->warn($confirmation === '' ? 'Rien n’a été effacé.' : 'Rien n’a été effacé : le mot attendu est VIDER, en majuscules.');
            $this->line('Avant d’effacer, sauvegardez la base (cPanel, phpMyAdmin, Exporter). Ensuite, ajoutez --confirmer=VIDER à la même commande.');

            return $confirmation === '' ? self::SUCCESS : self::FAILURE;
        }

        try {
            $bilan = $remise->executer($essais, $garderMemoire);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("C’est fait : {$bilan['supprimees']} ligne(s) effacée(s), {$bilan['memoire']['creees']} entrée(s) de mémoire de base rechargée(s).");
        foreach ($bilan['restes'] as $reste) {
            $this->warn($reste);
        }

        $this->controler($remise->chercher([...$essais, ...(array) $this->option('nom')]), $essais !== [] || $this->option('nom') !== []);

        return self::SUCCESS;
    }

    /**
     * @param  array{lignes: array<string, int>, fichiers: array<string, int>, journaux: int, inconnues: list<string>, avertissements: list<string>}  $apercu
     * @param  list<string>  $essais
     * @param  array<int, string>  $gardees
     */
    private function montrer(array $apercu, array $essais, array $gardees): void
    {
        $this->table(['Ce qui part', 'Nombre'], [
            ...collect($apercu['lignes'])->map(fn (int $n, string $libelle): array => [$libelle, $n])->values()->all(),
            ...collect($apercu['fichiers'])->map(fn (int $n, string $libelle): array => [$libelle, "{$n} fichier(s)"])->values()->all(),
            ['Journal technique', $apercu['journaux'].' fichier(s)'],
        ]);
        $this->line('Comptes d’essai retirés, avec leur agenda et leur Drive : '.($essais === [] ? 'aucun (ajoutez --essai=adresse)' : implode(', ', $essais)));
        $this->line('Adresses gardées : '.($gardees === [] ? 'aucune' : implode(', ', $gardees)));
        $this->line('Restent aussi : '.implode(', ', array_map(Str::lcfirst(...), array_diff_key(RemiseANeuf::GARDEES, array_flip(['boites_mail', 'drives_google', 'migrations'])))).'. La mémoire de base est rechargée.');
        foreach ($apercu['avertissements'] as $avertissement) {
            $this->warn($avertissement);
        }
        if ($apercu['inconnues'] !== []) {
            $this->warn('Tables que je ne connais pas, laissées telles quelles : '.implode(', ', $apercu['inconnues']));
        }
    }

    /**
     * @param  array<string, int>  $trouves
     */
    private function controler(array $trouves, bool $demande): void
    {
        if (! $demande) {
            return;
        }
        if ($trouves === []) {
            $this->info('Contrôle : ces adresses et ces noms n’apparaissent plus nulle part.');

            return;
        }

        $this->table(['Où ces adresses ou ces noms apparaissent encore', 'Nombre'], collect($trouves)->map(fn (int $n, string $ou): array => [$ou, $n])->values()->all());
        $this->line('Le journal d’audit est la trace de qui a fait quoi : il n’est jamais modifié, et Donalde n’y lit plus rien d’avant la remise à neuf.');
    }
}
