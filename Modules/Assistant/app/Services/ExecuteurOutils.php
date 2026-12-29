<?php

namespace Modules\Assistant\Services;

use Illuminate\Support\Facades\Log;
use Modules\Core\Support\Outils;
use Throwable;

/**
 * Exécute un outil demandé par le moteur, en capturant toute erreur pour la
 * renvoyer au modèle (qui pourra corriger ou prévenir l'utilisateur).
 */
class ExecuteurOutils
{
    public function __construct(private Outils $outils) {}

    /**
     * Définitions transmises à l'API (clés camelCase du SDK PHP).
     *
     * @return list<array{name: string, description: string, inputSchema: array<string, mixed>}>
     */
    public function definitions(): array
    {
        $definitions = [];
        foreach ($this->outils->tous() as $outil) {
            $definitions[] = ['name' => $outil->nom(), 'description' => $outil->description(), 'inputSchema' => $outil->schema()];
        }
        usort($definitions, fn (array $a, array $b): int => strcmp($a['name'], $b['name']));

        return $definitions;
    }

    /**
     * @param  array<string, mixed>  $parametres
     * @return array{resultat: array<string, mixed>, erreur: bool}
     */
    public function executer(string $nom, array $parametres): array
    {
        if (! $this->outils->existe($nom)) {
            return ['resultat' => ['erreur' => "Outil inconnu : {$nom}"], 'erreur' => true];
        }

        try {
            return ['resultat' => $this->outils->get($nom)->executer($parametres), 'erreur' => false];
        } catch (Throwable $exception) {
            Log::warning('Donalde : échec de l\'outil', ['outil' => $nom, 'parametres' => $parametres, 'exception' => $exception->getMessage()]);

            return ['resultat' => ['erreur' => $exception->getMessage()], 'erreur' => true];
        }
    }

    /**
     * Trace affichée sous la réponse (résumé, lien, boutons d'envoi).
     *
     * @param  array{resultat: array<string, mixed>, erreur: bool}  $execution
     * @return array{outil: string, resume: ?string, ok: bool, boutons: list<array{libelle: string, url: string}>, lien: ?string, a_valider: bool, reference: ?int}
     */
    public static function trace(string $nom, array $execution): array
    {
        $resultat = $execution['resultat'];

        return [
            'outil' => $nom,
            'resume' => $resultat['resume'] ?? ($resultat['erreur'] ?? null),
            'ok' => ! $execution['erreur'] && ($resultat['ok'] ?? true) !== false,
            'boutons' => array_values($resultat['boutons'] ?? []),
            'lien' => $resultat['lien'] ?? null,
            'a_valider' => (bool) ($resultat['a_valider'] ?? false),
            'reference' => $resultat['envoi_id'] ?? null,
        ];
    }
}
