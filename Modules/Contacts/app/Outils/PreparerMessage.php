<?php

namespace Modules\Contacts\Outils;

use Modules\Contacts\Models\Contact;
use Modules\Contacts\Services\Aiguillage;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Models\AuditLog;

/**
 * Aiguillage d'une tâche avec interlocuteur : identifier, choisir le canal,
 * rédiger, puis laisser l'utilisateur envoyer (cahier §9). N'envoie jamais rien.
 */
class PreparerMessage implements OutilDonalde
{
    public function __construct(private Aiguillage $aiguillage) {}

    public function nom(): string
    {
        return 'preparer_message';
    }

    public function description(): string
    {
        return "Prépare un message pour un interlocuteur (WhatsApp, SMS, mail) ou les points d'un appel. Cherche le contact par son nom ; s'il est introuvable, l'outil le signale : demande alors ses coordonnées et passe-les dans 'nouveau_contact'. Rédige le message toi-même selon la relation (pasteur, client, famille, administration) et passe-le dans 'message'. L'outil renvoie un bouton qui ouvre l'application déjà remplie : l'utilisateur envoie lui-même. Ne prétends jamais avoir envoyé le message. Pour un e-mail que Donalde enverra lui-même après validation, utilise plutôt preparer_envoi.";
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'nom' => ['type' => 'string', 'description' => 'Nom (ou partie du nom) du contact'],
                'canal' => ['type' => 'string', 'enum' => array_keys(Contact::CANAUX), 'description' => 'Facultatif : canal préféré du contact par défaut'],
                'message' => ['type' => 'string', 'description' => 'Texte rédigé, ou points à aborder pour un appel'],
                'objet' => ['type' => 'string', 'description' => 'Objet pour un mail'],
                'nouveau_contact' => [
                    'type' => 'object',
                    'properties' => [
                        'relation' => ['type' => 'string', 'enum' => array_keys(Contact::RELATIONS)],
                        'telephone' => ['type' => 'string'],
                        'whatsapp' => ['type' => 'string'],
                        'email' => ['type' => 'string'],
                    ],
                ],
            ],
            'required' => ['nom', 'message'],
        ];
    }

    public function executer(array $parametres): array
    {
        $contacts = Contact::query()->where('nom', 'like', '%'.$parametres['nom'].'%')->limit(5)->get();

        if ($contacts->isEmpty() && isset($parametres['nouveau_contact'])) {
            $contacts = collect([Contact::query()->create(['nom' => $parametres['nom']] + array_filter($parametres['nouveau_contact']))]);
            AuditLog::noter('contact.cree', $contacts->first(), [], 'donalde');
        }

        if ($contacts->isEmpty()) {
            return ['ok' => false, 'contact_introuvable' => true, 'consigne' => "Demande à l'utilisateur le numéro ou l'e-mail de {$parametres['nom']} et sa relation, puis rappelle l'outil avec nouveau_contact."];
        }
        if ($contacts->count() > 1) {
            return ['ok' => false, 'plusieurs_contacts' => $contacts->map(fn (Contact $c) => ['nom' => $c->nom, 'relation' => $c->relation])->all()];
        }

        $contact = $contacts->first();
        $canal = $parametres['canal'] ?? $contact->canal_prefere;
        $lien = $this->aiguillage->lien($contact, $canal, $canal === 'appel' ? '' : $parametres['message'], $parametres['objet'] ?? null);

        AuditLog::noter('message.prepare', $contact, ['canal' => $canal], 'donalde');

        return [
            'ok' => $lien !== null,
            'contact' => $contact->nom,
            'canal' => $canal,
            'message' => $parametres['message'],
            'boutons' => $lien ? [$lien] : [],
            'remarque' => $lien ? "Prêt : l'utilisateur doit appuyer sur le bouton puis sur Envoyer." : "Aucune coordonnée pour le canal {$canal}.",
        ];
    }
}
