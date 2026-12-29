<?php

namespace Modules\Core\Outils;

use Illuminate\Support\Facades\Validator;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Http\Controllers\ReglagesController;
use Modules\Core\Models\AuditLog;
use Modules\Core\Models\Setting;
use Modules\Core\Support\ContexteOutils;

/**
 * Réglages de l'écran « Réglages » (horaires, seuils). Les clés, comptes, mots
 * de passe et rôles n'y figurent pas : ils restent hors de portée de l'IA.
 */
class GererReglages implements OutilDonalde
{
    public function __construct(private ContexteOutils $contexte) {}

    public function nom(): string
    {
        return 'gerer_reglages';
    }

    public function description(): string
    {
        return 'Horaires et seuils de l’application (« avance le briefing à 6 h 30 », « relance-moi toutes les 3 heures », « alerte-moi sous 200 000 FCFA »). Sans paramètre, liste les réglages, leur clé et leur valeur ; avec cle et valeur, change ce réglage.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'cle' => ['type' => 'string', 'enum' => array_keys(ReglagesController::definitions())],
                'valeur' => ['type' => 'string', 'description' => 'Heure HH:MM ou nombre entier, selon le réglage'],
            ],
        ];
    }

    public function executer(array $parametres): array
    {
        $definitions = ReglagesController::definitions();
        if (! isset($parametres['cle'])) {
            return [
                'ok' => true,
                'resume' => count($definitions).' réglages.',
                'reglages' => collect($definitions)->map(fn (array $d, string $cle): array => ['cle' => $cle, 'libelle' => $d['libelle'], 'valeur' => Setting::lire($cle, $d['defaut'])])->values()->all(),
            ];
        }

        $ordre = $this->contexte->ordreDeLAuteur();
        if ($ordre === null) {
            return ['ok' => false, 'erreur' => 'Un réglage ne se change que sur demande, dans la discussion.'];
        }
        if (str_contains((string) $parametres['cle'], '.plafond_') && ! $ordre->parleDe('plafond', 'budget', 'limite', 'depens', 'dollar', 'tirage')) {
            return ['ok' => false, 'erreur' => 'Un plafond de dépense ne se change que si la personne le demande elle-même. Dis-lui sa valeur et demande.'];
        }

        $definition = $definitions[$parametres['cle']] ?? null;
        $valeur = trim((string) ($parametres['valeur'] ?? ''));
        if ($definition === null) {
            return ['ok' => false, 'erreur' => 'Réglage inconnu.'];
        }
        $regle = $definition['type'] === 'time' ? 'required|date_format:H:i' : 'required|integer|min:0';
        if (Validator::make(['valeur' => $valeur], ['valeur' => $regle])->fails()) {
            return ['ok' => false, 'erreur' => $definition['type'] === 'time' ? 'Il faut une heure au format HH:MM.' : 'Il faut un nombre entier positif.'];
        }

        $avant = Setting::lire($parametres['cle'], $definition['defaut']);
        Setting::ecrire($parametres['cle'], $valeur);
        AuditLog::noter('reglages.modifies', null, [$parametres['cle'] => $valeur, 'avant' => $avant], 'donalde');

        return ['ok' => true, 'resume' => "{$definition['libelle']} : {$valeur} (avant : {$avant}).", 'lien' => route('core.reglages')];
    }
}
