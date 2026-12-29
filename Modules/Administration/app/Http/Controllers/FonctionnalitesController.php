<?php

namespace Modules\Administration\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Modules\Core\Models\AuditLog;
use Nwidart\Modules\Facades\Module;

/**
 * Fonctionnalités (modules) de l'application : activer ou suspendre un
 * module sans toucher au code. Les modules socles ne se désactivent pas.
 */
class FonctionnalitesController extends Controller
{
    /** @var list<string> */
    public const SOCLES = ['Core', 'Administration', 'Assistant'];

    /** @var array<string, string> */
    private const DESCRIPTIONS = [
        'Core' => 'Socle : connexion, sécurité, navigation, journal.',
        'Administration' => 'Cette console : clés, configuration, surveillance.',
        'Assistant' => 'Discussion avec Donalde, moteur IA et voix.',
        'Taches' => 'Tâches et engagements par pôle.',
        'Agenda' => 'Rendez-vous, créneaux protégés, synchronisation du calendrier.',
        'Rituels' => 'Briefing du matin, relances, rapport du soir.',
        'Finances' => 'Trésorerie, budget, paiements récurrents.',
        'PlanDeMatch' => 'Objectifs, projets et routines.',
        'Contacts' => 'Contacts personnels et messages pré-remplis.',
        'Integrations' => 'WhatsApp, TaskFlow et autres connexions.',
        'Tiers' => 'Clients, fournisseurs et missions du cabinet.',
        'Mobile' => 'API et application Android.',
        'Courriels' => 'Relève et résumé de la boîte mail de l’administrateur.',
        'Reunions' => 'Assistance aux réunions et comptes rendus.',
        'Travaux' => 'Travaux longs de Donalde en mode agent : analyses, rapports et fichiers.',
        'Messages' => 'E-mails rédigés par Donalde pour les correspondants, envoyés après validation du propriétaire.',
    ];

    public function index(): View
    {
        $modules = collect(Module::all())
            ->sortBy(fn ($module): string => $module->getName())
            ->map(fn ($module): array => [
                'nom' => $module->getName(),
                'description' => self::DESCRIPTIONS[$module->getName()] ?? '',
                'actif' => $module->isEnabled(),
                'socle' => in_array($module->getName(), self::SOCLES, true),
            ])
            ->values();

        return view('administration::pages.fonctionnalites', ['modules' => $modules]);
    }

    public function basculer(string $nom): RedirectResponse
    {
        $module = Module::find($nom);
        abort_if($module === null || in_array($module->getName(), self::SOCLES, true), 404);

        $module->isEnabled() ? $module->disable() : $module->enable();
        AuditLog::noter('administration.module_bascule', details: ['module' => $module->getName(), 'actif' => $module->isEnabled()]);

        return back()->with('succes', $module->getName().($module->isEnabled() ? ' activé.' : ' suspendu.'));
    }
}
