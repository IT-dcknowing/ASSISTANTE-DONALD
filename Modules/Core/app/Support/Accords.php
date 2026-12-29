<?php

namespace Modules\Core\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Ce que Donalde a montré à la personne et qui attend son « oui » au message
 * suivant. L'accord vaut pour ce qui a été montré, tel qu'il a été montré, et
 * ne sert qu'une fois.
 *
 * @phpstan-type Montre array{outil: string, action: string, nombre: int, verbe: bool}
 */
class Accords
{
    private const MINUTES = 30;

    public function __construct(private ContexteOutils $contexte) {}

    /**
     * @param  string  $contenu  Texte exact de ce qui est montré : s'il change, l'accord ne vaut plus
     * @param  'supprimer'|'valider'  $action
     * @param  bool  $demande  Vrai quand la suite logique de la demande est ce « oui »
     * @return bool Vrai si un simple « oui » suffira ; sinon la réponse devra reprendre le verbe
     */
    public function montrer(string $outil, string $contenu, string $action, int $nombre = 1, bool $demande = false): bool
    {
        if ($this->contexte->messageUtilisateurId() === null) {
            return false;
        }

        $cle = $this->cle($this->contexte->messageUtilisateurId());
        /** @var array<string, Montre> $montres */
        $montres = Cache::get($cle, []);
        $cible = $this->cible($outil, $contenu);
        if (! isset($montres[$cible])) {
            // Rien demandé de tel : un « ok merci » ne doit pas passer pour un accord.
            $attendu = $demande || ($this->contexte->ordreDeLAuteur()?->evoque($action) ?? false)
                || in_array($outil, array_column($this->precedents(), 'outil'), true);
            $montres[$cible] = ['outil' => $outil, 'action' => $action, 'nombre' => $nombre, 'verbe' => ! $attendu];
            Cache::put($cle, $montres, now()->addMinutes(self::MINUTES));
        }

        return ! $montres[$cible]['verbe'];
    }

    /**
     * La personne vient-elle d'accepter exactement ce contenu ?
     *
     * @param  list<string>  $noms  Noms courants du type montré
     */
    public function consommer(string $outil, string $contenu, array $noms): bool
    {
        $montres = $this->precedents();
        $montre = $montres[$this->cible($outil, $contenu)] ?? null;
        $ordre = $this->contexte->ordreDeLAuteur();
        if ($montre === null || $ordre === null || ($montre['servi'] ?? false)) {
            return false;
        }

        $nombres = [
            'type' => array_sum(array_column(array_filter($montres, fn (array $m): bool => $m['outil'] === $outil), 'nombre')),
            'total' => array_sum(array_column($montres, 'nombre')),
        ];
        // Une suppression et une validation attendent ensemble : dire laquelle.
        $melange = count(array_unique(array_column($montres, 'action'))) > 1;
        if (! $ordre->confirmeAction($montre['action'], $noms, $nombres, $montre['verbe'] || $melange)) {
            return false;
        }

        $montres[$this->cible($outil, $contenu)]['servi'] = true;
        Cache::put($this->cle($this->contexte->messagePrecedentId()), $montres, now()->addMinutes(self::MINUTES));

        return true;
    }

    /**
     * @return array<string, Montre>
     */
    private function precedents(): array
    {
        return $this->contexte->messagePrecedentId() === null ? [] : Cache::get($this->cle($this->contexte->messagePrecedentId()), []);
    }

    private function cible(string $outil, string $contenu): string
    {
        return $outil.':'.hash('sha256', $contenu);
    }

    private function cle(int $message): string
    {
        return 'donalde.montre.'.$this->contexte->conversationId().'.'.$message;
    }
}
