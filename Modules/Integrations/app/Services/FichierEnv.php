<?php

namespace Modules\Integrations\Services;

use InvalidArgumentException;

/**
 * Pose des lignes dans le .env de Donalde : les autres lignes ne bougent pas, et le
 * fichier est remplacé d'un coup, jamais laissé à moitié écrit.
 */
class FichierEnv
{
    /**
     * @param  array<string, string|int>  $lignes
     */
    public function poser(array $lignes, ?string $titre = null, ?string $chemin = null): void
    {
        $chemin = realpath($chemin ?? app()->environmentFilePath()) ?: throw new LiaisonFlowImpossible('le fichier .env de Donalde est introuvable');
        if (! is_writable($chemin) || ! is_writable(dirname($chemin))) {
            throw new LiaisonFlowImpossible('Donalde n’a pas le droit d’écrire dans son fichier .env');
        }
        // Un autre utilisateur, root compris, en deviendrait propriétaire et le site ne le lirait plus.
        if (function_exists('posix_geteuid') && posix_geteuid() !== fileowner($chemin)) {
            throw new LiaisonFlowImpossible('lancez cette commande avec l’utilisateur du site, pas avec root');
        }

        $contenu = (string) file_get_contents($chemin);
        $fin = str_contains($contenu, "\r\n") ? "\r\n" : "\n";
        $texte = explode($fin, rtrim($contenu));

        $nouvelles = [];
        foreach ($lignes as $cle => $valeur) {
            $ligne = $cle.'='.$this->valeur((string) $valeur);
            $places = array_keys(array_filter($texte, fn (string $l): bool => preg_match('/^\s*(?:export\s+)?'.preg_quote($cle, '/').'\s*=/', $l) === 1));
            if ($places === []) {
                $nouvelles[] = $ligne;

                continue;
            }
            $texte[array_shift($places)] = $ligne;
            foreach ($places as $double) {
                unset($texte[$double]);
            }
        }
        if ($nouvelles !== []) {
            array_push($texte, '', ...($titre === null ? [] : ["# {$titre}"]), ...$nouvelles);
        }

        $attente = $chemin.'.'.bin2hex(random_bytes(6));
        try {
            touch($attente);
            chmod($attente, fileperms($chemin) & 0777);
            $complet = implode($fin, $texte).$fin;
            if (file_put_contents($attente, $complet) !== strlen($complet) || ! rename($attente, $chemin)) {
                throw new LiaisonFlowImpossible('le fichier .env de Donalde n’a pas pu être écrit, il n’a pas changé');
            }
        } finally {
            if (is_file($attente)) {
                unlink($attente);
            }
        }
    }

    private function valeur(string $valeur): string
    {
        if (preg_match('/[\x00-\x1F\x7F]/', $valeur) === 1) {
            throw new InvalidArgumentException('Valeur refusée pour le fichier .env.');
        }

        return preg_match('#^[A-Za-z0-9_./:,@-]*$#', $valeur) === 1 ? $valeur : '"'.addcslashes($valeur, '"\\$').'"';
    }
}
