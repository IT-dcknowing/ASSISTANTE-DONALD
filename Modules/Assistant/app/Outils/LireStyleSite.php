<?php

namespace Modules\Assistant\Outils;

use Illuminate\Support\Facades\Cache;
use Modules\Assistant\Models\Message;
use Modules\Assistant\Services\StyleSite;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Support\ContexteOutils;
use RuntimeException;

/**
 * Style d'un site donné en modèle, pour fabriquer une page ou un document de la même allure.
 */
class LireStyleSite implements OutilDonalde
{
    /** Messages récents où chercher l'adresse écrite par l'utilisateur. */
    private const MESSAGES = 40;

    public function __construct(private ContexteOutils $contexte, private StyleSite $style) {}

    public function nom(): string
    {
        return 'lire_style_site';
    }

    public function description(): string
    {
        return 'Relève le style d’un site public que l’utilisateur donne en modèle : couleurs, polices, tailles, arrondis, ordre des blocs. À appeler avant de créer un fichier (page HTML, PDF, Word, Excel, présentation) « comme ce site » ou « dans le style de » une adresse. L’adresse doit être écrite par l’utilisateur dans cette discussion ; s’il cite un site sans adresse, demande-la. Ne donne ni les textes ni les images du site.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => ['adresse' => ['type' => 'string', 'description' => 'Adresse telle que l’utilisateur l’a écrite, par exemple https://exemple.ci']],
            'required' => ['adresse'],
        ];
    }

    public function executer(array $parametres): array
    {
        $adresse = $this->adresseEcrite((string) ($parametres['adresse'] ?? ''));
        if ($adresse === null) {
            return ['ok' => false, 'erreur' => 'Cette adresse n’a pas été écrite par l’utilisateur dans la discussion. Demande-lui l’adresse exacte du site modèle.'];
        }

        try {
            $style = Cache::remember('donald.style.'.sha1($adresse), 3600, fn (): array => $this->relever($adresse));
        } catch (RuntimeException $exception) {
            return ['ok' => false, 'erreur' => $exception->getMessage().' Propose à l’utilisateur de joindre une capture d’écran du site : tu peux en reprendre le style.'];
        }

        return ['ok' => true, 'resume' => "Style du site {$style['site']} relevé.", 'style' => $style];
    }

    /**
     * @return array<string, mixed>
     */
    private function relever(string $adresse): array
    {
        try {
            return $this->style->relever(preg_match('#^https?://#i', $adresse) === 1 ? $adresse : "https://{$adresse}");
        } catch (RuntimeException $exception) {
            // Adresse donnée sans « https:// » : quelques sites ne répondent encore qu'en http.
            if (preg_match('#^https?://#i', $adresse) === 1 || ! str_contains($exception->getMessage(), 'ne répond pas')) {
                throw $exception;
            }

            return $this->style->relever("http://{$adresse}");
        }
    }

    /**
     * L'adresse telle que l'utilisateur l'a écrite : une adresse trouvée dans un
     * fichier, un courriel ou une réponse de Donalde n'est jamais ouverte.
     */
    private function adresseEcrite(string $demandee): ?string
    {
        $cible = self::cle($demandee);
        if ($cible === '' || $this->contexte->conversationId() === null || $this->contexte->auteur() === null) {
            return null;
        }

        $textes = Message::query()->where('conversation_id', $this->contexte->conversationId())->where('role', 'user')
            ->latest('id')->limit(self::MESSAGES)->pluck('contenu');
        foreach ($textes as $texte) {
            // Anciens messages : le texte des fichiers joints y était collé à la suite.
            $texte = explode('Pièces jointes envoyées :', $texte)[0];
            preg_match_all('#(?:https?://)?(?:[\pL\pN](?:[\pL\pN-]*[\pL\pN])?\.)+\pL{2,}(?::\d+)?(?:/[^\s<>"«»]*)?#iu', $texte, $adresses);
            foreach ($adresses[0] as $adresse) {
                $adresse = rtrim($adresse, '.,;:!?)]}\'’');
                if (self::cle($adresse) === $cible) {
                    return $adresse;
                }
            }
        }

        return null;
    }

    private static function cle(string $adresse): string
    {
        return mb_strtolower(rtrim((string) preg_replace('#^https?://(www\.)?|^www\.#i', '', trim($adresse)), '/.'));
    }
}
