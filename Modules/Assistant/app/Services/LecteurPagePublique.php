<?php

namespace Modules\Assistant\Services;

use RuntimeException;

/**
 * Lit une page ou une feuille de style publique sans exposer le serveur : ports
 * web seulement, adresses internes refusées (y compris après une redirection),
 * connexion figée sur l'adresse vérifiée, taille et durée limitées, aucun cookie.
 */
class LecteurPagePublique
{
    private const REDIRECTIONS_MAX = 4;

    private const SECONDES_LECTURE = 8;

    /**
     * @param  list<string>  $types  Types de contenu acceptés
     * @return array{adresse: string, contenu: string, coupe: bool}
     *
     * @throws RuntimeException avec une explication lisible par l'utilisateur
     */
    public function lire(string $adresse, array $types, int $octetsMax): array
    {
        for ($saut = 0; $saut <= self::REDIRECTIONS_MAX; $saut++) {
            [$adresse, $hote, $port, $ip] = $this->verifier($adresse);
            $reponse = $this->telecharger($adresse, $hote, $port, $ip, $octetsMax);

            if ($reponse['statut'] >= 300 && $reponse['statut'] < 400 && $reponse['suite'] !== '') {
                $adresse = self::absolue($adresse, $reponse['suite']) ?? throw new RuntimeException('Ce site renvoie vers une adresse illisible.');

                continue;
            }
            if ($reponse['statut'] < 200 || $reponse['statut'] >= 300) {
                throw new RuntimeException($reponse['statut'] === 0 ? 'Ce site ne répond pas.' : "Ce site refuse la lecture (code {$reponse['statut']}).");
            }
            if (! in_array(strtolower(trim(explode(';', $reponse['type'])[0])), $types, true)) {
                throw new RuntimeException('Cette adresse ne mène pas à une page web.');
            }

            return ['adresse' => $adresse, 'contenu' => $reponse['contenu'], 'coupe' => $reponse['coupe']];
        }

        throw new RuntimeException('Ce site renvoie trop de fois vers une autre adresse.');
    }

    /**
     * Adresse complète d'un lien trouvé dans une page.
     */
    public static function absolue(string $base, string $lien): ?string
    {
        $lien = trim($lien);
        $origine = parse_url($base);
        if ($lien === '' || ! isset($origine['scheme'], $origine['host'])) {
            return null;
        }
        if (preg_match('#^https?://#i', $lien) === 1) {
            return $lien;
        }
        if (str_starts_with($lien, '//')) {
            return $origine['scheme'].':'.$lien;
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $lien) === 1) {
            return null;
        }

        $racine = $origine['scheme'].'://'.$origine['host'].(isset($origine['port']) ? ':'.$origine['port'] : '');
        if (str_starts_with($lien, '/')) {
            return $racine.$lien;
        }

        return $racine.preg_replace('#[^/]*$#', '', $origine['path'] ?? '/').$lien;
    }

    /**
     * Adresses IPv4 du nom, comme le système les résoudra (remplacé dans les tests).
     *
     * @return list<string>
     */
    protected function resoudre(string $hote): array
    {
        return gethostbynamel($hote) ?: [];
    }

    /**
     * @return array{0: string, 1: string, 2: int, 3: string}
     */
    private function verifier(string $adresse): array
    {
        $parties = parse_url($adresse);
        $schema = strtolower($parties['scheme'] ?? '');
        $hote = strtolower(rtrim($parties['host'] ?? '', '.'));
        $port = $parties['port'] ?? ($schema === 'http' ? 80 : 443);

        if ($parties === false || ! in_array($schema, ['http', 'https'], true) || isset($parties['user']) || isset($parties['pass']) || ! in_array($port, [80, 443], true)) {
            throw new RuntimeException('Seules les adresses web publiques (http ou https) peuvent être lues.');
        }

        // Les noms accentués passent sous leur forme technique ; une adresse chiffrée n'est pas un site.
        $hote = preg_match('/[^\x20-\x7e]/', $hote) === 1 && function_exists('idn_to_ascii') ? (string) idn_to_ascii($hote) : $hote;
        if (preg_match('/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]$/', $hote) !== 1) {
            throw new RuntimeException('Cette adresse n’est pas celle d’un site public.');
        }

        $ips = $this->resoudre($hote);
        if ($ips === []) {
            throw new RuntimeException('Ce site est introuvable : vérifiez l’adresse.');
        }
        foreach ($ips as $ip) {
            if (! $this->estPublique($ip)) {
                throw new RuntimeException('Cette adresse n’est pas celle d’un site public.');
            }
        }

        $chemin = str_replace([' ', "\r", "\n", "\t"], ['%20', '', '', ''], $parties['path'] ?? '/');
        $requete = isset($parties['query']) ? '?'.str_replace([' ', "\r", "\n", "\t"], ['%20', '', '', ''], $parties['query']) : '';

        return ["{$schema}://{$hote}".(isset($parties['port']) ? ":{$port}" : '').$chemin.$requete, $hote, $port, $ips[0]];
    }

    protected function estPublique(string $ip): bool
    {
        $nombre = ip2long($ip);

        return $nombre !== false
            && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE) !== false
            // Diffusion de groupe et relais 6to4 : considérés à tort comme publics par PHP.
            && $nombre < ip2long('224.0.0.0')
            && ! str_starts_with($ip, '192.88.99.');
    }

    /**
     * Un seul aller, sans suivre de redirection, vers l'adresse déjà vérifiée :
     * le nom n'est pas résolu une seconde fois (CURLOPT_RESOLVE).
     *
     * @return array{statut: int, type: string, suite: string, contenu: string, coupe: bool}
     */
    protected function telecharger(string $adresse, string $hote, int $port, string $ip, int $octetsMax): array
    {
        $contenu = '';
        $coupe = false;
        $suite = '';
        $requete = curl_init();
        curl_setopt_array($requete, [
            CURLOPT_URL => $adresse,
            CURLOPT_PROTOCOLS_STR => 'http,https',
            CURLOPT_RESOLVE => ["{$hote}:{$port}:{$ip}"],
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_PROXY => '',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => self::SECONDES_LECTURE,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (compatible; LecteurDeStyle/1.0)',
            CURLOPT_HTTPHEADER => ['Accept: text/html,text/css,*/*;q=0.1', 'Accept-Language: fr,en;q=0.5', 'Accept-Encoding: identity'],
            CURLOPT_HEADERFUNCTION => function ($requete, string $ligne) use (&$suite): int {
                if (stripos($ligne, 'location:') === 0) {
                    $suite = trim(substr($ligne, 9));
                }

                return strlen($ligne);
            },
            CURLOPT_WRITEFUNCTION => function ($requete, string $morceau) use (&$contenu, &$coupe, $octetsMax): int {
                $contenu .= $morceau;
                $coupe = strlen($contenu) > $octetsMax;

                return $coupe ? 0 : strlen($morceau);
            },
        ]);
        curl_exec($requete);

        return [
            // Une lecture interrompue par le délai garde ce qui est arrivé.
            'statut' => (int) curl_getinfo($requete, CURLINFO_RESPONSE_CODE),
            'type' => (string) curl_getinfo($requete, CURLINFO_CONTENT_TYPE),
            'suite' => $suite,
            'contenu' => substr($contenu, 0, $octetsMax),
            'coupe' => $coupe || curl_errno($requete) !== 0,
        ];
    }
}
