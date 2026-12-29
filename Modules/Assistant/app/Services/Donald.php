<?php

namespace Modules\Assistant\Services;

use App\Models\User;
use Illuminate\Support\Str;
use Modules\Assistant\Contracts\MoteurDonalde;
use Modules\Assistant\Models\Conversation;
use Modules\Assistant\Models\Message;
use Modules\Core\Support\ContexteOutils;

/**
 * Point d'entrée unique pour parler à Donalde, quel que soit le canal
 * (application, WhatsApp, rituels).
 */
class Donald
{
    public function __construct(private MoteurDonalde $moteur, private ContexteOutils $contexte) {}

    /**
     * @param  ?User  $auteur  Auteur vérifié de la demande (par défaut, l'utilisateur connecté)
     * @param  string  $ordre  Ce que l'auteur a lui-même écrit ou dicté, sans pièce jointe ni texte d'un tiers
     * @param  list<array{nom: string, chemin: string, mime: string}>  $pieces
     */
    public function demander(
        string $texte,
        ?Conversation $conversation = null,
        string $canal = 'application',
        ?string $consigne = null,
        ?User $auteur = null,
        string $ordre = '',
        array $pieces = [],
    ): Message {
        $message = $this->recevoir($texte, $conversation, $canal, $auteur, $pieces);

        return $this->repondre($message, $consigne, $auteur, $ordre);
    }

    /**
     * Enregistre le message de l'auteur, avec ses fichiers.
     *
     * @param  list<array{nom: string, chemin: string, mime: string}>  $pieces
     */
    public function recevoir(string $texte, ?Conversation $conversation = null, string $canal = 'application', ?User $auteur = null, array $pieces = []): Message
    {
        $conversation ??= Conversation::query()->create([
            'titre' => Str::limit($texte !== '' ? $texte : collect($pieces)->pluck('nom')->join(', '), 60),
            'canal' => $canal,
            'user_id' => ($auteur ?? auth()->user())?->id,
        ]);

        return $conversation->ajouter('user', $texte, pieces: $pieces);
    }

    /**
     * Réponse de Donalde à un message déjà enregistré.
     */
    public function repondre(Message $message, ?string $consigne = null, ?User $auteur = null, string $ordre = ''): Message
    {
        $conversation = $message->conversation;
        $messagePrecedent = $conversation->messages()->where('role', 'user')->where('id', '<', $message->id)->max('id');
        $this->contexte->definir(
            $conversation->id,
            $message->id,
            $auteur ?? auth()->user(),
            $ordre,
            $messagePrecedent === null ? null : (int) $messagePrecedent,
        );

        try {
            $reponse = $this->moteur->repondre($conversation, $message->contenu, $consigne);
        } finally {
            $this->contexte->effacer();
        }

        return $conversation->ajouter('assistant', $reponse->texte, $reponse->actions, $reponse->jetonsEntree, $reponse->jetonsSortie, $reponse->fichiers, $reponse->reflexion);
    }
}
