<?php

namespace Modules\Rituels\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Modules\Agenda\Models\Evenement;
use Modules\Core\Support\Outils;
use Modules\Courriels\Enums\CategorieCourriel;
use Modules\Courriels\Enums\StatutProposition;
use Modules\Courriels\Enums\SuiviCourriel;
use Modules\Courriels\Enums\TypeProposition;
use Modules\Courriels\Enums\UrgenceCourriel;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Services\Classement;
use Modules\Courriels\Services\Decisions;
use Modules\Courriels\Services\Reprise;
use Modules\Rituels\Contracts\RedacteurBilan;
use Modules\Rituels\Models\Bilan;
use Modules\Taches\Models\Tache;
use Modules\Tiers\Models\Tiers;

/**
 * Récapitulatif d'un mois : tâches faites et restantes, plans d'action, réunions,
 * clients, ce que disent les mails, et un planning proposé. Les nombres et les
 * listes sortent de la base ; seule la synthèse est rédigée, en une fois, à partir
 * des résumés déjà faits : aucun mail n'est relu.
 */
class BilanDuMois
{
    private const PAR_JOUR = 3;

    private const PLANNING_MAX = 24;

    /** Jours fériés à date fixe en Côte d'Ivoire : rien ne s'y propose. */
    private const FERIES = ['01-01', '05-01', '08-07', '08-15', '11-01', '11-15', '12-25'];

    public function __construct(private RedacteurBilan $redacteur, private Reprise $reprise, private Outils $outils, private Decisions $decisions, private BilanDesActions $actions) {}

    /**
     * @param  bool  $rediger  faux : les faits tout de suite, la synthèse plus tard ({@see rediger})
     */
    public function produire(Carbon $mois, string $origine, bool $rediger = true): Bilan
    {
        $debut = $mois->copy()->startOfMonth();
        $contenu = $this->faits($debut);
        $contenu['redaction'] = $this->redacteur->estDisponible() ? 'en_cours' : 'indisponible';

        $bilan = Bilan::query()->firstOrNew(['mois' => $debut->format('Y-m')]);
        // Une tâche déjà ajoutée depuis l'ancien planning ne se repropose pas.
        $ajoutees = collect($bilan->contenu['planning'] ?? [])->whereNotNull('tache_id')->pluck('tache_id', 'cle');
        $contenu['planning'] = array_map(fn (array $p): array => $ajoutees->has($p['cle']) ? [...$p, 'tache_id' => $ajoutees[$p['cle']]] : $p, $contenu['planning']);
        $bilan->fill(['origine' => $origine, 'contenu' => $contenu, 'fait_le' => now(), 'vu_le' => null, 'envoye_a' => null, 'envoye_le' => null, 'erreur_envoi' => null])->save();

        return $rediger ? $this->rediger($bilan) : $bilan;
    }

    public function rediger(Bilan $bilan): Bilan
    {
        $ecrit = null;
        if ($this->redacteur->estDisponible()) {
            $messages = $this->courriels($bilan->debut())->whereNotNull('resume')->latest('recu_le')->get()
                ->map(fn (Courriel $c): array => [
                    'date' => (string) $c->recu_le?->translatedFormat('j F'), 'expediteur' => $c->expediteur(), 'sujet' => (string) $c->sujet,
                    'resume' => (string) $c->resume, 'suivi' => $c->suivi->libelle(),
                ])->all();
            $ecrit = $this->redacteur->rediger($bilan->periodeEnClair(), $messages, BilanDesActions::enLignes($bilan->contenu));
        }

        $texte = fn (mixed $v, int $max): string => is_string($v) ? Str::limit(trim($v), $max) : '';
        $bilan->update(['contenu' => [
            ...$bilan->contenu,
            'redaction' => $ecrit === null ? 'indisponible' : 'faite',
            'synthese' => $ecrit === null ? null : $texte($ecrit['synthese'], 2000),
            'sujets' => collect($ecrit['sujets'] ?? [])->filter(fn (mixed $s): bool => is_array($s))->take(8)
                ->map(fn (array $s): array => ['titre' => $texte($s['titre'] ?? '', 120), 'dit' => $texte($s['dit'] ?? '', 700), 'etat' => $texte($s['etat'] ?? '', 250)])->values()->all(),
        ]]);

        return $bilan;
    }

    /**
     * Messages du mois écrits par des personnes ou des organismes, et envois automatiques
     * qui demandaient quelque chose ; les autres envois automatiques sont seulement comptés.
     */
    private function courriels(Carbon $debut): Builder
    {
        return $this->recus($debut)->where(fn ($q) => $q->whereNull('categorie')->orWhereNotIn('categorie', CategorieCourriel::secondaires())->orWhere('suivi', '!=', SuiviCourriel::Aucun->value));
    }

    private function recus(Carbon $debut): Builder
    {
        return Courriel::query()->whereBetween('recu_le', [$debut, $debut->copy()->endOfMonth()]);
    }

    /**
     * @return array<string, mixed>
     */
    private function faits(Carbon $debut): array
    {
        $fin = $debut->copy()->endOfMonth();
        $recus = $this->recus($debut)->count();
        $automatiques = $this->recus($debut)->whereIn('categorie', CategorieCourriel::secondaires())->count();
        $courriels = $this->courriels($debut)->with('propositions')->latest('recu_le')->get();
        $traites = $courriels->whereIn('suivi', [SuiviCourriel::Traite, SuiviCourriel::Repondu]);
        $ouverts = $courriels->where('suivi', SuiviCourriel::ATraiter)
            ->sortBy([fn (Courriel $a, Courriel $b): int => ($a->echeance_le ?? now()->addYears(5)) <=> ($b->echeance_le ?? now()->addYears(5)), fn (Courriel $a, Courriel $b): int => $a->recu_le <=> $b->recu_le]);

        $taches = Tache::query()->ouvertes()->orderByRaw('echeance_at is null')->orderBy('echeance_at')->get();
        $rendezVous = Evenement::query()->rendezVous()->where('debut_at', '>=', now())->where('debut_at', '<=', now()->addDays(31))->orderBy('debut_at')->limit(30)->get();
        $reprise = $this->reprise->etat();

        return [
            'recus' => $recus,
            'personnes' => $recus - $automatiques,
            'automatiques' => $automatiques,
            'boites' => BoiteMailConfig::query()->whereIn('id', $this->recus($debut)->toBase()->distinct()->pluck('boite_mail_id')->filter()->all())->orderBy('identifiant')->pluck('identifiant')->all(),
            'a_expliquer' => $this->recus($debut)->whereNull('analyse_le')->count(),
            'releve_en_cours' => $reprise['commencee'] && ! $reprise['terminee'] && $reprise['depuis']?->lte($fin) === true,
            'demandes' => $traites->count() + $ouverts->count(),
            'clients' => $courriels->where('categorie', CategorieCourriel::Client)
                ->groupBy(fn (Courriel $c): string => Classement::domainePropre($c->expediteur_email) ?? $c->expediteur_email)
                ->map(fn (Collection $m): array => ['nom' => $this->nomDuClient($m), 'messages' => $m->count(), 'ouverts' => $m->where('suivi', SuiviCourriel::ATraiter)->count()])
                ->sortByDesc('messages')->values()->all(),
            'urgents' => $courriels->where('urgence', UrgenceCourriel::Haute)->map($this->fiche(...))->values()->all(),
            'traites' => $traites->map($this->fiche(...))->values()->all(),
            'non_traites' => $ouverts->map($this->fiche(...))->values()->all(),
            ...$this->actions->faits($debut, $fin),
            'planning' => $this->planning($ouverts, $taches, $rendezVous),
            'synthese' => null,
            'sujets' => [],
        ];
    }

    /**
     * Le nom de sa fiche s'il en a une, sinon les personnes qui ont écrit.
     *
     * @param  Collection<int, Courriel>  $messages
     */
    private function nomDuClient(Collection $messages): string
    {
        $adresse = (string) $messages->first()?->expediteur_email;
        $domaine = Classement::domainePropre($adresse);
        $fiche = Tiers::query()->where(fn ($q) => $q->whereRaw('lower(email) = ?', [mb_strtolower($adresse)])->when($domaine, fn ($q) => $q->orWhereRaw('lower(email) like ?', ['%@'.$domaine])))->value('raison_sociale');

        return $fiche ?? $messages->map(fn (Courriel $c): string => $c->expediteur())->unique()->take(3)->join(', ');
    }

    /**
     * @return array<string, mixed>
     */
    private function fiche(Courriel $courriel): array
    {
        return [
            'id' => $courriel->id,
            'expediteur' => Str::limit($courriel->expediteur(), 80),
            'sujet' => Str::limit((string) ($courriel->sujet ?: 'Sans objet'), 140),
            'dit' => Str::limit($courriel->apercu(), 260),
            'recu_le' => $courriel->recu_le?->toDateString(),
            'action' => $courriel->action,
            'echeance' => $courriel->echeance_le?->toDateString(),
            'suivi' => $courriel->suivi->value,
            'urgent' => $courriel->urgence === UrgenceCourriel::Haute,
        ];
    }

    /**
     * Ce qui est déjà prévu, à sa date, et ce qui ne l'est pas encore, réparti
     * sur les prochains jours ouvrés : d'abord l'urgent, puis par échéance. Une
     * échéance lointaine se prépare trois jours avant.
     *
     * @param  Collection<int, Courriel>  $courriels
     * @param  Collection<int, Tache>  $taches
     * @param  Collection<int, Evenement>  $rendezVous
     * @return list<array{cle: string, jour: string, heure: ?string, titre: string, pourquoi: string, genre: string, courriel_id: ?int, tache_id: ?int, a_prevoir: bool}>
     */
    private function planning(Collection $courriels, Collection $taches, Collection $rendezVous): array
    {
        $ligne = fn (string $cle, Carbon $jour, string $titre, string $pourquoi, string $genre, ?int $courriel = null, bool $aPrevoir = false, ?string $heure = null): array => [
            'cle' => $cle, 'jour' => $jour->toDateString(), 'heure' => $heure, 'titre' => Str::limit($titre, 180), 'pourquoi' => $pourquoi, 'genre' => $genre,
            'courriel_id' => $courriel, 'tache_id' => null, 'a_prevoir' => $aPrevoir,
        ];
        $lignes = $rendezVous->map(fn (Evenement $e): array => $ligne("rdv:{$e->id}", $e->debut_at, $e->titre, $e->lieu ? "À {$e->lieu}" : 'Dans l’agenda', 'rendez_vous', heure: $e->toute_journee ? null : $e->debut_at->format('H\hi')))->all();

        $aPlacer = [];
        foreach ($taches as $tache) {
            if ($tache->echeance_at !== null && $tache->echeance_at->gte(today())) {
                if ($tache->echeance_at->lte(now()->addDays(31))) {
                    $lignes[] = $ligne("tache:{$tache->id}", $tache->echeance_at, $tache->titre, 'Déjà dans vos tâches', 'tache');
                }
            } else {
                $aPlacer[] = ['urgent' => $tache->echeance_at !== null, 'echeance' => null, 'titre' => $tache->titre, 'cle' => "tache:{$tache->id}", 'courriel' => null,
                    'pourquoi' => $tache->echeance_at !== null ? 'Tâche en retard depuis le '.$tache->echeance_at->translatedFormat('j F') : 'Tâche sans date'];
            }
        }
        foreach ($courriels as $courriel) {
            $echeance = $courriel->echeance_le?->gte(today()) ? $courriel->echeance_le : null;
            $aPlacer[] = [
                'urgent' => $courriel->urgence === UrgenceCourriel::Haute || ($courriel->echeance_le !== null && $echeance === null), 'echeance' => $echeance, 'courriel' => $courriel->id, 'cle' => "courriel:{$courriel->id}",
                'titre' => ($courriel->action ?: 'Répondre : '.($courriel->sujet ?: 'sans objet')),
                'pourquoi' => 'Mail de '.Str::limit($courriel->expediteur(), 60).($courriel->echeance_le !== null ? ', échéance '.$courriel->echeance_le->translatedFormat('j F') : ''),
            ];
        }
        usort($aPlacer, fn (array $a, array $b): int => [$a['urgent'] ? 0 : 1, $a['echeance']?->timestamp ?? PHP_INT_MAX] <=> [$b['urgent'] ? 0 : 1, $b['echeance']?->timestamp ?? PHP_INT_MAX]);

        $charge = [];
        foreach (array_slice($aPlacer, 0, self::PLANNING_MAX) as $point) {
            $jour = $this->jourOuvre(today()->addDay());
            if ($point['echeance'] !== null) {
                $jour = $jour->max($this->jourOuvre($point['echeance']->copy()->subDays(3), avant: true));
                $jour = $jour->min($point['echeance']->copy()->max(today()));
            }
            while (($charge[$jour->toDateString()] ?? 0) >= self::PAR_JOUR && ($point['echeance'] === null || $jour->copy()->addDay()->lte($point['echeance']))) {
                $jour = $this->jourOuvre($jour->copy()->addDay());
            }
            $charge[$jour->toDateString()] = ($charge[$jour->toDateString()] ?? 0) + 1;
            $lignes[] = $ligne($point['cle'], $jour, $point['titre'], $point['pourquoi'], 'propose', $point['courriel'], true);
        }

        usort($lignes, fn (array $a, array $b): int => [$a['jour'], $a['heure'] ?? '99'] <=> [$b['jour'], $b['heure'] ?? '99']);

        return $lignes;
    }

    private function jourOuvre(Carbon $jour, bool $avant = false): Carbon
    {
        while ($jour->isWeekend() || in_array($jour->format('m-d'), self::FERIES, true)) {
            $avant ? $jour->subDay() : $jour->addDay();
        }

        return $jour;
    }

    /**
     * Met dans les tâches un point du planning (ou tous), sur le geste du propriétaire.
     *
     * @return int Nombre de points placés
     */
    public function placer(Bilan $bilan, ?string $cle = null): int
    {
        $contenu = $bilan->contenu;
        $places = 0;
        foreach ($contenu['planning'] as &$point) {
            if (! $point['a_prevoir'] || $point['tache_id'] !== null || ($cle !== null && $point['cle'] !== $cle)) {
                continue;
            }
            $quand = Carbon::parse($point['jour'])->max(today())->setTime(17, 0);
            $point['tache_id'] = $point['courriel_id'] === null ? $this->redater((int) Str::after($point['cle'], ':'), $quand) : $this->creer($point, $quand);
            $places += $point['tache_id'] !== null ? 1 : 0;
        }
        unset($point);
        $bilan->update(['contenu' => $contenu]);

        return $places;
    }

    private function redater(int $id, Carbon $quand): ?int
    {
        $tache = Tache::query()->ouvertes()->find($id);
        $tache?->reporter($quand);

        return $tache?->id;
    }

    /**
     * @param  array<string, mixed>  $point
     */
    private function creer(array $point, Carbon $quand): ?int
    {
        $courriel = Courriel::query()->with('propositions')->find($point['courriel_id']);
        if ($courriel === null || $courriel->suivi !== SuiviCourriel::ATraiter) {
            return null;
        }

        // Donalde avait déjà proposé cette tâche en lisant le mail : c'est elle qui est acceptée.
        $proposition = $courriel->propositions->first(fn ($p): bool => $p->type === TypeProposition::Tache && $p->statut === StatutProposition::Proposee);
        if ($proposition !== null) {
            $reponse = $this->decisions->accepter($proposition, ['date' => $quand->toIso8601String()]);

            return $reponse['ok'] ? ($reponse['resultat']['id'] ?? null) : null;
        }

        $resultat = $this->outils->get('creer_tache')->executer([
            'titre' => $point['titre'], 'pole' => 'cabinet', 'priorite' => $courriel->urgence === UrgenceCourriel::Haute ? 2 : 3, 'echeance' => $quand->toIso8601String(),
            'interlocuteur' => $courriel->expediteur(), 'description' => "D’après le mail « {$courriel->sujet} » de {$courriel->expediteur()}, reçu le {$courriel->recu_le?->format('d/m/Y')}.\n{$courriel->resume}",
        ]);

        return ($resultat['ok'] ?? false) === true ? (int) $resultat['id'] : null;
    }

    /**
     * Le mois en quelques phrases, d'après les nombres seulement : ce qui a été fait, puis les mails.
     *
     * @param  array<string, mixed>  $c
     */
    public static function phrase(array $c): string
    {
        $c += BilanDesActions::VIDE;
        $s = fn (int $n, string $un, string $plusieurs): string => $n.' '.($n > 1 ? $plusieurs : $un);
        $phrases = [];

        $retard = count(array_filter($c['taches_ouvertes'], fn (array $t): bool => $t['retard']));
        if ($c['taches_faites'] !== [] || $c['taches_ouvertes'] !== []) {
            $phrases[] = $s(count($c['taches_faites']), 'tâche faite', 'tâches faites').', '.($c['taches_ouvertes'] === [] ? 'aucune ne reste ouverte' : $s(count($c['taches_ouvertes']), 'reste à faire', 'restent à faire')).($retard > 0 ? ", dont {$retard} en retard" : '').'.';
        }
        $aussi = array_filter([
            BilanDuJour::accorder(count(array_filter($c['projets'], fn (array $p): bool => $p['fini'])), 'projet terminé', 'projets terminés'),
            BilanDuJour::accorder(count($c['missions']), 'échéance client traitée', 'échéances clients traitées'),
            BilanDuJour::accorder(count($c['reunions']), 'réunion ou rendez-vous', 'réunions ou rendez-vous'),
        ]);
        if ($aussi !== []) {
            $phrases[] = ucfirst(implode(', ', $aussi)).'.';
        }
        if ($c['recus'] > 0) {
            $phrases[] = $s($c['recus'], 'mail reçu', 'mails reçus').', dont '.$s($c['personnes'], 'écrit par une personne ou un organisme', 'écrits par des personnes ou des organismes').'. '
                .($c['demandes'] === 0 ? 'Aucun ne demandait quelque chose de vous.'
                    : $s($c['demandes'], 'demandait', 'demandaient').' quelque chose de vous : '.$s(count($c['traites']), 'réglé', 'réglés').', '.count($c['non_traites']).' encore à traiter.');
        }

        return $phrases === [] ? 'Rien n’est enregistré pour ce mois.' : implode(' ', $phrases);
    }

    /**
     * Ce qui manque pour que le bilan soit complet, dit simplement ; null s'il l'est.
     *
     * @param  array<string, mixed>  $c
     */
    public static function reserve(array $c): ?string
    {
        return match (true) {
            $c['releve_en_cours'] => 'Je relis encore les anciens mails : ce bilan se complétera.',
            $c['a_expliquer'] > 1 => "{$c['a_expliquer']} mails de ce mois ne sont pas encore lus par Donalde : ils sont comptés, sans être classés.",
            $c['a_expliquer'] === 1 => 'Un mail de ce mois n’est pas encore lu par Donalde : il est compté, sans être classé.',
            default => null,
        };
    }
}
