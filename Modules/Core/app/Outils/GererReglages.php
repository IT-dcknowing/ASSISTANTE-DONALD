<?php

namespace Modules\Core\Outils;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Http\Controllers\ReglagesController;
use Modules\Core\Models\AuditLog;
use Modules\Core\Models\Setting;
use Modules\Core\Support\ContexteOutils;

/**
 * Réglages de l'écran « Réglages » (horaires, seuils), et tous les rendez-vous
 * automatiques : heure, jour, activés ou coupés. Les clés, comptes, mots de
 * passe et rôles n'y figurent pas : ils restent hors de portée de l'IA.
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
        return 'Change directement, dès l’ordre donné, les rendez-vous automatiques de Donalde (briefing du matin, relances, rapport du soir, préparation du lendemain, rappels de ce qui traîne, rapport de l’équipe) et les seuils de l’application : « mets le briefing à 4 h du matin », « coupe les relances », « remets le rapport du soir », « relance-moi toutes les 3 heures », « rapport de l’équipe le lundi à 8 h », « alerte-moi sous 200 000 FCFA ». Les clés en « _actif » activent (oui) ou coupent (non). Sans paramètre, liste les réglages, leur clé et leur valeur ; avec cle et valeur, change ce réglage. Pour plusieurs changements, appelle l’outil une fois par réglage. Rends compte de l’heure du prochain passage et, si une remarque est renvoyée, dis-la.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'cle' => ['type' => 'string', 'enum' => array_keys(ReglagesController::definitions())],
                'valeur' => ['type' => 'string', 'description' => 'Selon le réglage : heure HH:MM (24 h), nombre entier, oui ou non, jour de la semaine'],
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
                'reglages' => collect($definitions)->map(fn (array $d, string $cle): array => ['cle' => $cle, 'libelle' => $d['libelle'], 'valeur' => self::enClair($d['type'], ReglagesController::valeur($cle))])->values()->all(),
            ];
        }

        $ordre = $this->contexte->ordreDeLAuteur();
        if ($ordre === null) {
            return ['ok' => false, 'erreur' => 'Un réglage ne se change que sur demande, dans la discussion.'];
        }
        if (str_contains((string) $parametres['cle'], '.plafond_') && ! $ordre->parleDe('plafond', 'budget', 'limite', 'depens', 'dollar', 'tirage')) {
            return ['ok' => false, 'erreur' => 'Un plafond de dépense ne se change que si la personne le demande elle-même. Dis-lui sa valeur et demande.'];
        }

        $cle = (string) $parametres['cle'];
        $definition = $definitions[$cle] ?? null;
        if ($definition === null) {
            return ['ok' => false, 'erreur' => 'Réglage inconnu.'];
        }
        $type = $definition['type'];
        $valeur = self::lireValeur($type, (string) ($parametres['valeur'] ?? ''));
        if (Validator::make(['valeur' => $valeur], ['valeur' => ReglagesController::regle($type)])->fails()) {
            return ['ok' => false, 'erreur' => match ($type) {
                'time' => 'Il faut une heure au format HH:MM.',
                'bool' => 'Il faut répondre oui (activer) ou non (couper).',
                'jour' => 'Il faut un jour de la semaine.',
                default => 'Il faut un nombre entier positif.',
            }];
        }

        $avant = ReglagesController::valeur($cle);
        Setting::ecrire($cle, $valeur);
        AuditLog::noter('reglages.modifies', null, [$cle => $valeur, 'avant' => $avant], 'donalde');

        $remarques = [];
        $rdv = $definition['rdv'] ?? null;
        // Donner une heure à un rendez-vous coupé, c'est le vouloir.
        $actif = $rdv === null ? null : self::cleActif($rdv);
        if ($rdv !== null && $cle !== $actif && ! Setting::actif($actif)) {
            Setting::ecrire($actif, '1');
            $remarques[] = 'Il était coupé : je l’ai aussi réactivé.';
        }
        if ($type === 'time' && $rdv !== null && $this->sansSon($valeur)) {
            $remarques[] = 'À cette heure, les alertes arrivent sans son ('.ReglagesController::valeur('alertes.silence_debut').' à '.ReglagesController::valeur('alertes.silence_fin').') : propose de changer alertes.silence_fin ou alertes.silence_debut.';
        }

        return array_filter([
            'ok' => true,
            'resume' => $definition['libelle'].' : '.self::enClair($type, $valeur).' (avant : '.self::enClair($type, $avant).').'.($rdv === null ? '' : ' '.$this->prochain($rdv)),
            'remarques' => $remarques,
            'lien' => route('core.reglages').($rdv === null ? '' : '#rdv-'.$rdv),
        ], fn (mixed $v): bool => $v !== []);
    }

    /**
     * « 4h », « 4 h 30 », « 16:5 », « midi » → HH:MM ; « coupe » → 0 ; « vendredi » → 5.
     */
    private static function lireValeur(string $type, string $texte): string
    {
        $texte = trim(Str::lower(Str::ascii($texte)));

        return match ($type) {
            'time' => match (true) {
                $texte === 'midi' => '12:00',
                $texte === 'minuit' => '00:00',
                preg_match('/^(\d{1,2})\s*(?:h|:|heures?)?\s*(\d{1,2})?$/', $texte, $m) === 1 => sprintf('%02d:%02d', $m[1], $m[2] ?? 0),
                default => $texte,
            },
            'bool' => match (true) {
                in_array($texte, ['oui', 'actif', 'active', 'activer', 'activee', 'true', '1', 'on'], true) => '1',
                in_array($texte, ['non', 'inactif', 'coupe', 'couper', 'coupee', 'desactive', 'desactiver', 'false', '0', 'off'], true) => '0',
                default => $texte,
            },
            'jour' => (string) (collect(ReglagesController::JOURS)->search(fn (string $jour): bool => Str::lower($jour) === $texte) ?: $texte),
            default => (string) preg_replace('/(?<=\d)[\s.](?=\d{3}\b)/', '', $texte),
        };
    }

    private static function enClair(string $type, string $valeur): string
    {
        return match ($type) {
            'bool' => filter_var($valeur, FILTER_VALIDATE_BOOL) ? 'oui' : 'non',
            'jour' => Str::lower(ReglagesController::JOURS[$valeur] ?? $valeur),
            default => $valeur,
        };
    }

    private static function cleActif(string $rdv): string
    {
        return (string) collect(ReglagesController::definitions())->search(fn (array $d): bool => ($d['rdv'] ?? null) === $rdv && $d['type'] === 'bool');
    }

    /**
     * Prochain passage, tel que le planificateur le déclenchera.
     */
    private function prochain(string $rdv): string
    {
        if (! Setting::actif(self::cleActif($rdv))) {
            return 'Il ne passera plus tant qu’il est coupé.';
        }
        $heure = fn (string $cle): Carbon => today()->setTimeFromTimeString(ReglagesController::valeur($cle));

        if ($rdv === 'equipe') {
            $quand = $heure('equipe.rapport_heure')->startOfWeek()->addDays((int) ReglagesController::valeur('equipe.rapport_jour') - 1)->setTimeFromTimeString(ReglagesController::valeur('equipe.rapport_heure'));

            return 'Prochain passage : '.($quand->isPast() ? $quand->addWeek() : $quand)->translatedFormat('l j F à H\hi').'.';
        }
        if ($rdv === 'relance') {
            return 'De '.ReglagesController::valeur('rituels.relance_debut').' à '.ReglagesController::valeur('rituels.relance_fin').', toutes les '.max(1, (int) ReglagesController::valeur('rituels.relance_intervalle')).' heure(s).';
        }
        $quand = $heure(str_starts_with($rdv, 'rappel_') ? 'suivi.'.$rdv : 'rituels.'.$rdv);

        return 'Prochain passage : '.($quand->isPast() ? $quand->addDay() : $quand)->translatedFormat('l j F à H\hi').'.';
    }

    private function sansSon(string $heure): bool
    {
        $debut = ReglagesController::valeur('alertes.silence_debut');
        $fin = ReglagesController::valeur('alertes.silence_fin');

        return $debut <= $fin ? $heure >= $debut && $heure < $fin : $heure >= $debut || $heure < $fin;
    }
}
