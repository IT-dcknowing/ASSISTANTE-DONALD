<?php

namespace Modules\Reunions\Outils;

use Modules\Core\Contracts\OutilDonalde;
use Modules\Reunions\Models\Reunion;

class LireReunions implements OutilDonalde
{
    /** @var array<string, int> */
    private const PERIODES = ['jour' => 0, 'semaine' => 7, 'mois' => 30];

    /** Caractères de transcription renvoyés pour une réunion précise. */
    private const TRANSCRIPTION_MAX = 30000;

    public function nom(): string
    {
        return 'lire_reunions';
    }

    public function description(): string
    {
        return 'Renvoie les réunions suivies par Donalde (par titre/mot-clé, par période, ou par identifiant) avec leur compte rendu, décisions, actions, transcription et fichiers téléchargeables (texte + audio). Dès que l’utilisateur cite le titre d’une réunion, passe son titre dans « recherche » pour y accéder directement.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'periode' => ['type' => 'string', 'enum' => array_keys(self::PERIODES), 'description' => 'Défaut : semaine'],
                'recherche' => ['type' => 'string', 'description' => 'Mot du titre ou des participants'],
                'id' => ['type' => 'integer', 'description' => 'Identifiant d’une réunion précise (quelle que soit sa date), avec des extraits de sa transcription'],
            ],
        ];
    }

    public function executer(array $parametres): array
    {
        if (isset($parametres['id'])) {
            return $this->une((int) $parametres['id']);
        }

        $jours = self::PERIODES[$parametres['periode'] ?? 'semaine'] ?? 7;
        $recherche = trim((string) ($parametres['recherche'] ?? ''));

        $reunions = Reunion::query()
            ->when($recherche === '', fn ($q) => $q->where('debut_at', '>=', today()->subDays($jours)))
            ->when($recherche !== '', fn ($q) => $q->where(fn ($r) => $r->where('titre', 'like', "%{$recherche}%")->orWhere('participants', 'like', "%{$recherche}%")))
            ->latest('debut_at')
            ->limit(5)
            ->get();

        if ($recherche !== '' && $reunions->count() === 1) {
            return $this->une($reunions->first()->id);
        }

        return [
            'ok' => true,
            'resume' => $reunions->isEmpty() ? 'Aucune réunion sur cette période.' : $reunions->count().' réunion(s).',
            'contenu_externe' => true,
            'reunions' => $reunions->map(fn (Reunion $r): array => [
                'id' => $r->id,
                'titre' => $r->titre,
                'date' => $r->debut_at->format('d/m/Y H\hi'),
                'duree' => $r->duree(),
                'statut' => $r->statut->libelle(),
                'participants' => $r->participants,
                'compte_rendu' => $r->rapport === null ? null : array_intersect_key($r->rapport, array_flip(['contexte', 'points', 'decisions', 'actions', 'suspens', 'prochaine_etape'])),
                'lien' => route('reunions.show', $r),
            ])->all(),
        ];
    }

    /**
     * Une réunion précise, avec son compte rendu et le début de sa transcription.
     *
     * @return array<string, mixed>
     */
    private function une(int $id): array
    {
        $reunion = Reunion::query()->find($id);
        if ($reunion === null) {
            return ['ok' => false, 'resume' => 'Réunion introuvable.'];
        }

        return [
            'ok' => true,
            'resume' => 'Réunion « '.$reunion->titre.' ».',
            'contenu_externe' => true,
            'reunions' => [[
                'id' => $reunion->id,
                'titre' => $reunion->titre,
                'date' => $reunion->debut_at->format('d/m/Y H\hi'),
                'duree' => $reunion->duree(),
                'statut' => $reunion->statut->libelle(),
                'participants' => $reunion->participants,
                'compte_rendu' => $reunion->rapport === null ? null : array_intersect_key($reunion->rapport, array_flip(['contexte', 'points', 'decisions', 'actions', 'suspens', 'prochaine_etape'])),
                'transcription' => mb_substr($reunion->texteTranscription(), 0, self::TRANSCRIPTION_MAX),
                'audio_fichiers' => count($reunion->fichiersAudio()),
                'url_texte' => route('reunions.telecharger-texte', $reunion),
                'url_audio' => $reunion->fichiersAudio() !== [] ? route('reunions.telecharger-audio', $reunion) : null,
                'lien' => route('reunions.show', $reunion),
            ]],
        ];
    }
}
