<?php

namespace Modules\Courriels\Veille;

use Illuminate\Support\Carbon;
use Modules\Core\Contracts\SourceDePoints;
use Modules\Core\Models\Setting;
use Modules\Core\Support\ActionProposee;
use Modules\Core\Support\PointAttention;
use Modules\Courriels\Enums\SuiviCourriel;
use Modules\Courriels\Enums\UrgenceCourriel;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Models\Courriel;
use Modules\Courriels\Models\PropositionCourriel;
use Modules\Courriels\Services\Decisions;
use Modules\Courriels\Services\Releve;

/**
 * Courriels qui attendent un retour ou une décision, et boîtes qui ne se
 * relèvent plus (sans quoi leur silence passerait inaperçu).
 */
class CourrielsASuivre implements SourceDePoints
{
    private const HEURES_BOITE_MUETTE = 6;

    public function __construct(private Decisions $decisions) {}

    public function points(): iterable
    {
        yield from $this->boitesMuettes();

        $delai = max(1, (int) Setting::lire('suivi.delai_reponse', 48));
        $invisibles = Releve::envoyesInvisibles();
        $courriels = Courriel::query()->aDecider()->parUrgence()
            ->with(['propositions' => fn ($q) => $q->enAttente()])->limit(60)->get();

        foreach ($courriels as $courriel) {
            yield $this->point($courriel, $delai, in_array($courriel->dossier, $invisibles, true));
        }
    }

    private function point(Courriel $courriel, int $delai, bool $reponsesInvisibles): PointAttention
    {
        $attendu = $courriel->suivi === SuiviCourriel::ATraiter;
        $haute = $attendu && $courriel->urgence === UrgenceCourriel::Haute;

        return new PointAttention(
            cle: $courriel->clePoint(),
            titre: ($courriel->signal !== null ? $courriel->signal->libelle().' : ' : '').$courriel->expediteur().' · '.($courriel->action ?: $courriel->sujet ?: 'sans objet'),
            lien: route('courriels.show', $courriel),
            detail: ($courriel->suspect ? 'Message suspect, vérifiez l’expéditeur avant toute action. ' : '')
                .$this->quand($courriel)
                .($reponsesInvisibles && $courriel->attendu?->estClosParUneReponse() ? ' Si vous avez déjà répondu, indiquez que c’est réglé : je ne vois pas les messages envoyés de cette boîte.' : ''),
            haute: $haute,
            immediat: $haute && $courriel->recu_le?->gte(now()->subDays(2)) === true,
            rappelDes: $attendu ? $this->rappelDes($courriel, $delai) : null,
            actions: $courriel->propositions->map(fn (PropositionCourriel $p): ActionProposee => new ActionProposee(
                'proposition-'.$p->id,
                $p->type->bouton(),
                fn (): array => $this->accepter($p),
                $p->type->icone(),
                $p->texte ?? $p->enClair(),
                // Le courriel décide lui-même s'il reste ouvert (une réponse peut encore être attendue).
                clot: false,
            ))->values()->all(),
            regler: function () use ($courriel): array {
                $this->decisions->marquerTraite($courriel);

                return ['ok' => true, 'resume' => "Courriel de {$courriel->expediteur()} marqué comme traité."];
            },
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function accepter(PropositionCourriel $proposition): array
    {
        $reponse = $this->decisions->accepter($proposition);

        return [...$reponse['resultat'], 'ok' => $reponse['ok'], 'message' => $reponse['message'], 'resume' => $reponse['message']];
    }

    private function quand(Courriel $courriel): string
    {
        $echeance = match (true) {
            $courriel->echeance_le === null => '',
            $courriel->echeance_le->isToday() => 'Pour aujourd’hui. ',
            $courriel->echeance_le->isPast() => 'Échéance dépassée depuis le '.$courriel->echeance_le->translatedFormat('j F').'. ',
            default => 'Avant le '.$courriel->echeance_le->translatedFormat('l j F').'. ',
        };

        return $echeance.'Reçu '.($courriel->recu_le?->isToday() ? 'aujourd’hui à '.$courriel->recu_le->format('H\hi') : 'le '.$courriel->recu_le?->translatedFormat('l j F'))
            .($courriel->repondu_le !== null ? ', répondu le '.$courriel->repondu_le->translatedFormat('j F') : '').'.';
    }

    /**
     * Après le délai réglé (moitié moins si c'est urgent), ou la veille de
     * l'échéance si elle tombe avant. Un message peu pressé n'est rappelé que pour son échéance.
     */
    private function rappelDes(Courriel $courriel, int $delai): ?Carbon
    {
        $sansRetour = $courriel->urgence === UrgenceCourriel::Basse || $courriel->recu_le === null
            ? null
            : $courriel->recu_le->copy()->addHours($courriel->urgence === UrgenceCourriel::Haute ? intdiv($delai + 1, 2) : $delai);
        $veille = $courriel->echeance_le?->copy()->subDay()->startOfDay();

        return collect([$sansRetour, $veille])->filter()->sort()->first();
    }

    /**
     * @return iterable<PointAttention>
     */
    private function boitesMuettes(): iterable
    {
        $limite = now()->subHours(self::HEURES_BOITE_MUETTE);
        $boites = BoiteMailConfig::query()->where('actif', true)
            ->where(fn ($q) => $q->where('derniere_releve_at', '<', $limite)
                ->orWhere(fn ($q) => $q->whereNull('derniere_releve_at')->where('created_at', '<', $limite)))
            ->get();

        foreach ($boites as $boite) {
            yield new PointAttention(
                cle: "boite:{$boite->id}:".($boite->derniere_releve_at?->format('YmdHi') ?? 'jamais'),
                titre: "Je ne lis plus la boîte « {$boite->libelle} »",
                lien: route('core.mes-connexions'),
                detail: ($boite->derniere_releve_at ? 'Dernière lecture '.$boite->derniere_releve_at->diffForHumans().'. ' : 'Elle n’a jamais pu être lue. ')
                    .($boite->fournisseur === 'google' ? 'Reconnectez le compte Gmail depuis Connexions.' : 'Le mot de passe ou le serveur est à vérifier par l’équipe technique.'),
                haute: true,
                rappelDes: now(),
                relanceHeures: 24,
            );
        }
    }
}
