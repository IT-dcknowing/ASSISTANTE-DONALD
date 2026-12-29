<?php

namespace Modules\Courriels\Console;

use Illuminate\Console\Command;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Support\Fournisseur;
use Modules\Courriels\Support\ServeursMx;

/**
 * Inscrit d'avance les adresses du propriétaire, sans mot de passe : elles
 * apparaissent sur sa page Connexions, où il ne lui reste qu'un geste.
 */
class PreparerBoites extends Command
{
    protected $signature = 'donalde:boites:preparer
        {adresses* : Adresses e-mail à préparer, séparées par des espaces}';

    protected $description = 'Prépare des boîtes mail sur la page Connexions, sans mot de passe et sans toucher à celles qui marchent';

    public function handle(ServeursMx $dns): int
    {
        $echec = false;
        foreach (array_unique(array_map(mb_strtolower(...), array_map(trim(...), (array) $this->argument('adresses')))) as $adresse) {
            if (filter_var($adresse, FILTER_VALIDATE_EMAIL) === false) {
                $this->error("{$adresse} : ce n’est pas une adresse e-mail.");
                $echec = true;

                continue;
            }
            $this->preparer($adresse, $dns);
        }

        $this->newLine();
        $this->line('Le propriétaire termine sur la page Connexions : un clic pour Google et Microsoft, son mot de passe pour les autres.');

        return $echec ? self::FAILURE : self::SUCCESS;
    }

    private function preparer(string $adresse, ServeursMx $dns): void
    {
        $domaine = Fournisseur::domaine($adresse);
        $fournisseur = Fournisseur::de($adresse);
        $mx = $fournisseur === Fournisseur::MOT_DE_PASSE ? $dns->lire($domaine) : [];
        $fournisseur = Fournisseur::de($adresse, $mx ?? []);
        $serveur = Fournisseur::serveur($fournisseur, $adresse);

        $boite = BoiteMailConfig::query()->get()->first(fn (BoiteMailConfig $b): bool => Fournisseur::memeAdresse($b->identifiant, $adresse));
        if ($boite?->en_attente) {
            $this->line("{$adresse} : configuration pas terminée (serveur à donner), je n’y touche pas.");

            return;
        }
        if ($boite === null) {
            BoiteMailConfig::query()->create([
                'fournisseur' => $fournisseur, 'libelle' => $adresse, 'serveur' => $serveur, 'port' => 993,
                'identifiant' => $adresse, 'dossier' => 'INBOX', 'actif' => false,
            ]);
            $this->info("{$adresse} : préparée (".Fournisseur::libelle($fournisseur).", serveur {$serveur}).");
        } elseif ($boite->derniere_releve_at !== null || $boite->aUnAcces() && $boite->fournisseur !== Fournisseur::MOT_DE_PASSE) {
            $this->line("{$adresse} : déjà reliée, je n’y touche pas ({$boite->etat()->libelle()}).");

            return;
        } elseif ($boite->serveur !== $serveur && ! $this->dansLeDomaine($boite->serveur, $domaine)) {
            // Jamais lue, et réglée sur le serveur d'un autre domaine : la proposition repart du bon.
            $ancien = $boite->serveur;
            $boite->forceFill(['fournisseur' => $fournisseur, 'serveur' => $serveur, 'port' => 993, 'dernier_uid' => null, 'acces_refuse' => false, 'erreur' => null, 'erreur_le' => null])->save();
            $this->warn("{$adresse} : jamais lue, et réglée sur {$ancien}. Serveur proposé à la place : {$serveur}.");
        } else {
            $this->line("{$adresse} : déjà dans la liste, pas encore lue (serveur {$boite->serveur}).");
        }

        if ($fournisseur === Fournisseur::MOT_DE_PASSE) {
            $this->line('   Ce serveur est une proposition, pas une certitude. '.match (true) {
                $mx === null => 'Je n’ai pas pu lire le DNS d’ici.',
                $mx === [] => "Le DNS ne m’a donné aucun serveur de courrier pour {$domaine}.",
                default => "Le courrier de {$domaine} arrive chez : ".implode(', ', $mx).'.',
            });
        }
    }

    private function dansLeDomaine(string $serveur, string $domaine): bool
    {
        return $serveur === $domaine || str_ends_with($serveur, '.'.$domaine);
    }
}
