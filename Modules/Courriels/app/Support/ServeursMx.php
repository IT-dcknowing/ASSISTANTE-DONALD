<?php

namespace Modules\Courriels\Support;

/**
 * Serveurs qui reçoivent le courrier d'un domaine, lus dans le DNS.
 */
class ServeursMx
{
    /**
     * @return list<string>|null null si le DNS n'a pas pu être interrogé ici
     */
    public function lire(string $domaine): ?array
    {
        if ($domaine === '' || ! function_exists('dns_get_record')) {
            return null;
        }

        $reponses = @dns_get_record($domaine, DNS_MX);
        if ($reponses === false) {
            return null;
        }
        usort($reponses, fn (array $a, array $b): int => ($a['pri'] ?? 0) <=> ($b['pri'] ?? 0));

        return array_values(array_map(fn (array $r): string => mb_strtolower((string) ($r['target'] ?? '')), $reponses));
    }
}
