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
    public const ALERTE_SUSPECT = 'Message suspect, vérifiez l’expéditeur avant toute action.';

    private const HEURES_BOITE_MUETTE = 6;

    public function __construct(private Decisions $decisions) {}

    public function points(): iterable
    {
        yield from $this->boitesMuettes();

        $delai = max(1, (int) Setting::lire('suivi.delai_reponse', 48));
        $invisibles = Releve::envoyesInvisibles();
        $courriels = Courriel::query()->aDecider()->parEcheance()
            ->with(['propositions' => fn ($q) => $q->enAttente()])->limit(60)->get();

        foreach ($courriels as $courriel) {
            yield $this->point($courriel, $delai, in_array($courriel->dossier, $invisibles, true));
        }
    }

    private function point(Courriel $courriel, int $delai, bool $reponsesInvisibles): PointAttention
    {
        $attendu = $courriel->suivi === SuiviCourriel::ATraiter;
        $haute = $attendu && $courriel->urgence === UrgenceCourriel::Haute;
        $suspect = $courriel->suspect ? self::ALERTE_SUSPECT.' ' : '';
        $invisible = $reponsesInvisibles && $courriel->attendu?->estClosParUneReponse()
            ? ' Si vous avez déjà répondu, indiquez que c’est réglé : je ne vois pas les messages envoyés de cette boîte.' : '';

        return new PointAttention(
            cle: $courriel->clePoint(),
            titre: ($courriel->signal !== null ? $courriel->signal->libelle().' : ' : '').$courriel->expediteur().' · '.($courriel->action ?: $courriel->sujet ?: 'sans objet'),
            lien: route('courriels.show', $courriel),
            detail: $suspect.$this->quand($courriel).' '.$courriel->apercu().$invisible,
            haute: $haute,
            // Une urgence est annoncée à toute heure ; les autres messages, en journée.
            immediat: ($haute || CourrielsRecus::heureDesAnnonces()) && $courriel->recu_le?->gte(now()->subDays(2)) === true,
            rappelDes: $attendu ? $this->rappelDes($courriel, $delai) : null,
            relanceHeures: match (true) {
                $courriel->echeance_le === null => 48,
                $haute => 44,
                default => 20,
            },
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
            annonce: trim($suspect.$courriel->expliquer().$invisible),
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
        $echeance = $courriel->echeanceEnClair();

        return ($echeance !== null ? "Échéance : {$echeance}. " : '')."Reçu le {$courriel->recuEnClair()}"
            .($courriel->repondu_le !== null ? ', répondu le '.$courriel->repondu_le->translatedFormat('j F') : '').'.';
    }

    /**
     * Avec une échéance : la veille puis le jour même (trois jours avant si
     * c'est urgent). Sans échéance : après le délai réglé, moitié moins si
     * c'est urgent, jamais si rien ne presse. L'annonce compte dans les trois rappels.
     */
    private function rappelDes(Courriel $courriel, int $delai): ?Carbon
    {
        $haute = $courriel->urgence === UrgenceCourriel::Haute;

        return match (true) {
            $courriel->echeance_le !== null => $courriel->echeance_le->copy()->subDays($haute ? 3 : 1)->startOfDay(),
            $courriel->urgence === UrgenceCourriel::Basse => null,
            default => $courriel->recu_le?->copy()->addHours($haute ? intdiv($delai + 1, 2) : $delai),
        };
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
