<?php

namespace Modules\Messages\Veille;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Core\Contracts\SourceDePoints;
use Modules\Core\Models\AuditLog;
use Modules\Core\Models\Setting;
use Modules\Core\Support\ActionProposee;
use Modules\Core\Support\PointAttention;
use Modules\Courriels\Models\Courriel;
use Modules\Messages\Enums\StatutEnvoi;
use Modules\Messages\Models\Envoi;

/**
 * E-mails envoyés par Donalde qui attendaient une réponse et n'en ont pas reçu :
 * elle propose la relance, déjà rédigée. Comme tout e-mail à un tiers, elle ne
 * part qu'après validation sur la page Envois.
 */
class RelancesASuivre implements SourceDePoints
{
    private const JOURS_MAX = 30;

    /** Une question, ou une formule qui attend un retour. */
    private const ATTEND_REPONSE = '/\?|merci de (me|nous|bien)|dans l[’\']attente|votre (retour|réponse)|tenez[- ](moi|nous)|faire parvenir|veuillez/iu';

    public function points(): iterable
    {
        $delai = max(1, (int) Setting::lire('suivi.delai_relance', 4));
        $envois = Envoi::query()->where('canal', 'mail')->where('statut', StatutEnvoi::Envoye->value)
            ->whereBetween('envoye_le', [now()->subDays(self::JOURS_MAX), now()->subDays($delai)])
            ->oldest('envoye_le')->limit(50)->get();

        foreach ($envois as $envoi) {
            if (preg_match(self::ATTEND_REPONSE, $envoi->corps) !== 1 || $this->aEuUneSuite($envoi)) {
                continue;
            }
            $nom = $envoi->destinataire_nom ?: $envoi->destinataire_adresse;

            yield new PointAttention(
                cle: "relance:{$envoi->id}",
                titre: "Sans réponse de {$nom} : {$envoi->objet}",
                lien: route('messages.index'),
                detail: 'Envoyé le '.$envoi->envoye_le->translatedFormat('l j F').', la relance est prête à relire',
                rappelDes: $envoi->envoye_le->copy()->addDays($delai),
                relanceHeures: 96,
                actions: [new ActionProposee('relancer', 'Préparer la relance', fn (): array => $this->preparer($envoi), 'mail', $this->texte($envoi))],
                discret: 'Un correspondant ne vous a pas répondu',
            );
        }
    }

    /**
     * Réponse reçue, ou nouveau message déjà préparé ou envoyé à la même adresse.
     */
    private function aEuUneSuite(Envoi $envoi): bool
    {
        $adresse = mb_strtolower($envoi->destinataire_adresse);

        return Courriel::query()->where('recu_le', '>', $envoi->envoye_le)->where(DB::raw('lower(expediteur_email)'), $adresse)->exists()
            || Envoi::query()->where('id', '>', $envoi->id)->where('statut', '!=', StatutEnvoi::Refuse->value)->where(DB::raw('lower(destinataire_adresse)'), $adresse)->exists();
    }

    /**
     * @return array<string, mixed>
     */
    private function preparer(Envoi $envoi): array
    {
        $relance = Envoi::query()->create([
            'canal' => 'mail',
            'destinataire_nom' => $envoi->destinataire_nom,
            'destinataire_adresse' => $envoi->destinataire_adresse,
            'tiers_id' => $envoi->tiers_id,
            'contact_id' => $envoi->contact_id,
            'objet' => Str::limit(str_starts_with($envoi->objet, 'Relance : ') ? $envoi->objet : 'Relance : '.$envoi->objet, 250),
            'corps' => $this->texte($envoi),
            'statut' => StatutEnvoi::AValider,
            'prepare_par' => 'donalde',
        ]);
        AuditLog::noter('envoi.prepare', $relance, ['destinataire' => $relance->destinataire_adresse, 'relance_de' => $envoi->id], 'donalde');

        return ['ok' => true, 'resume' => 'Relance prête : relisez-la, puis envoyez-la.', 'lien' => route('messages.index'), 'ouvrir' => true];
    }

    private function texte(Envoi $envoi): string
    {
        return "Bonjour,\n\nJe reviens vers vous au sujet de mon message du {$envoi->envoye_le->translatedFormat('j F')}, « {$envoi->objet} », resté sans réponse à ce jour.\n\n"
            ."Pouvez-vous me dire où vous en êtes ? Si vous m’avez déjà répondu, merci de ne pas tenir compte de ce message.\n\nCordialement,\n".config('assistant.proprietaire', 'KEYMAN Constant');
    }
}
