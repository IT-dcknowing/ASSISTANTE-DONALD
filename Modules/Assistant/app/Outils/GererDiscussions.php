<?php

namespace Modules\Assistant\Outils;

use Illuminate\Support\Facades\Gate;
use Modules\Assistant\Models\Conversation;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Models\AuditLog;
use Modules\Core\Support\ContexteOutils;

class GererDiscussions implements OutilDonalde
{
    public function __construct(private ContexteOutils $contexte) {}

    public function nom(): string
    {
        return 'gerer_discussions';
    }

    public function description(): string
    {
        return 'Discussions passées avec l’utilisateur : « lister » les retrouve par mot du titre, avec leur identifiant ; « renommer » change le titre (id absent : la discussion en cours).';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'action' => ['type' => 'string', 'enum' => ['lister', 'renommer']],
                'recherche' => ['type' => 'string', 'description' => 'Mot du titre, pour lister'],
                'id' => ['type' => 'integer'],
                'titre' => ['type' => 'string', 'description' => 'Nouveau titre, pour renommer'],
            ],
            'required' => ['action'],
        ];
    }

    public function executer(array $parametres): array
    {
        $auteur = $this->contexte->auteur();
        if ($auteur === null || Gate::forUser($auteur)->denies('gerer-conversations')) {
            return ['ok' => false, 'erreur' => 'Les discussions sont réservées au propriétaire.'];
        }

        return $parametres['action'] === 'renommer' ? $this->renommer($parametres) : $this->lister(trim((string) ($parametres['recherche'] ?? '')));
    }

    /**
     * @return array<string, mixed>
     */
    private function lister(string $recherche): array
    {
        $discussions = Conversation::query()
            ->when($recherche !== '', fn ($q) => $q->where('titre', 'like', "%{$recherche}%"))
            ->withCount('messages')->latest('updated_at')->limit(20)->get();

        return [
            'ok' => true,
            'resume' => $discussions->isEmpty() ? 'Aucune discussion trouvée.' : $discussions->count().' discussion(s).',
            'discussions' => $discussions->map(fn (Conversation $c): array => [
                'id' => $c->id,
                'titre' => $c->titre,
                'messages' => $c->messages_count,
                'derniere_activite' => $c->updated_at?->format('d/m/Y H:i'),
                'en_cours' => $c->id === $this->contexte->conversationId(),
                'lien' => route('assistant.index', ['conversation' => $c->id]),
            ])->all(),
        ];
    }

    /**
     * @param  array<string, mixed>  $parametres
     * @return array<string, mixed>
     */
    private function renommer(array $parametres): array
    {
        $discussion = Conversation::query()->find((int) ($parametres['id'] ?? $this->contexte->conversationId()));
        $titre = mb_substr(trim((string) ($parametres['titre'] ?? '')), 0, 120);
        if ($discussion === null || $titre === '') {
            return ['ok' => false, 'erreur' => $titre === '' ? 'Il faut un titre.' : 'Discussion introuvable.'];
        }

        $ancien = $discussion->titre;
        $discussion->update(['titre' => $titre]);
        AuditLog::noter('conversation.renommee', $discussion, ['avant' => $ancien, 'apres' => $titre], 'donalde');

        return ['ok' => true, 'resume' => "Discussion renommée « {$titre} »."];
    }
}
