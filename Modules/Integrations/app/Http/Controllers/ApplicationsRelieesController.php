<?php

namespace Modules\Integrations\Http\Controllers;

use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Modules\Core\Models\AuditLog;
use Modules\Core\Support\Configuration;
use Modules\Integrations\Services\CatalogueSuite;
use Modules\Integrations\Services\ClientFlow;
use Modules\Integrations\Services\LiaisonSuite;
use Modules\Integrations\Services\LiaisonTaskFlow;

/** Super administrateur : ce qui est relié, comment, et avec quelles ressources. */
class ApplicationsRelieesController
{
    public function __construct(private CatalogueSuite $catalogue, private LiaisonSuite $suite, private LiaisonTaskFlow $taskFlow, private ClientFlow $flow) {}

    public function index(): View
    {
        $sections = [];
        foreach ($this->catalogue->fiches() as $cle => $fiche) {
            $sections[$cle] = $fiche + [
                'liaison' => $cle === 'taskflow' ? $this->taskFlow->etat() : $this->suite->etat($cle),
                'dossier' => $this->dossier($cle),
                'parAdresse' => $this->flow->parAdresse($cle),
                'droits' => array_map(trim(...), explode(',', (string) config("integrations.ponts.{$cle}.droits"))),
                'actions' => $this->dernieresActions($cle, $fiche),
            ];
        }

        return view('integrations::pages.applications-reliees', ['sections' => $sections]);
    }

    public function verifier(string $application): RedirectResponse
    {
        $titre = $this->catalogue->fiches()[$application]['titre'];
        $liaison = $application === 'taskflow' ? $this->taskFlow : $this->suite;
        $retour = redirect()->route('admin.applications', ['section' => $application]);

        $etat = $application === 'taskflow' ? $this->taskFlow->etat() : $this->suite->etat($application);
        if ($etat['etat'] === 'a_faire') {
            return $retour->with('alerte', "{$titre} : ".mb_strtolower(Configuration::PAS_TERMINEE).'.');
        }

        $resultat = $application === 'taskflow' ? $liaison->demander() : $this->suite->demander($application);

        return match (true) {
            $resultat === null => $retour->with('succes', 'Vérification lancée. Le résultat s’affiche ici dans une minute : rechargez la page.'),
            $resultat['ok'] => $retour->with('succes', "{$titre} est relié à ".($resultat['nom'] ?? 'un compte sans nom').'.'),
            default => $retour->with('alerte', "{$titre} : ".mb_strtolower(Configuration::PAS_TERMINEE).'. '.ucfirst((string) $resultat['message']).'.'),
        };
    }

    /** Sans le nom du compte d'hébergement, inutile à l'écran. */
    private function dossier(string $cle): ?string
    {
        $dossier = (string) config("integrations.ponts.{$cle}.dossier");

        return $dossier === '' ? null : (string) preg_replace('#^/home\d*/[^/]+/#', '~/', $dossier);
    }

    /**
     * Le journal ne garde que l'adresse appelée : la phrase vient du catalogue.
     *
     * @param  array<string, mixed>  $fiche
     * @return list<array{quoi: string, quand: string}>
     */
    private function dernieresActions(string $cle, array $fiche): array
    {
        return AuditLog::query()->depuisRemiseANeuf()->where('action', 'flow.action')->where('details->application', $cle)->latest('id')->limit(5)->get()
            ->map(fn (AuditLog $ligne): array => [
                'quoi' => $this->enClair($fiche, (string) ($ligne->details['methode'] ?? ''), (string) ($ligne->details['chemin'] ?? '')),
                'quand' => $ligne->created_at->translatedFormat('d M Y à H:i'),
            ])->all();
    }

    /**
     * @param  array<string, mixed>  $fiche
     */
    private function enClair(array $fiche, string $methode, string $chemin): string
    {
        $explication = CatalogueSuite::explication($fiche, $methode, $chemin);
        if ($explication !== null) {
            return trim(explode(' : ', $explication)[0]);
        }

        return match ($methode) {
            'POST' => 'Création',
            'DELETE' => 'Suppression',
            default => 'Modification',
        }.(str_starts_with($chemin, '/api/donald/tasks') ? ' d’une tâche' : '');
    }
}
