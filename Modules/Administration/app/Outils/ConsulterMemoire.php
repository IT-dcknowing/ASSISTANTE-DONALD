<?php

namespace Modules\Administration\Outils;

use Illuminate\Support\Str;
use Modules\Administration\Models\MemoireCategorie;
use Modules\Administration\Models\MemoireEntree;
use Modules\Administration\Services\DepotMemoire;
use Modules\Core\Contracts\OutilDonalde;

/**
 * Permet à Donalde de consulter la mémoire injectée dans la console Super Admin
 * (comptes WhatsApp, clients, église, sorties, etc.) sans mélanger les sources.
 */
class ConsulterMemoire implements OutilDonalde
{
    /** Caractères renvoyés par entrée ; au-delà, l'entrée n'a pas été lue en entier. */
    public const EXTRAIT = 3500;

    /** Jointe aux entrées de la mémoire de base : elles disent des attentes, pas des faits du jour. */
    private const ORIGINE = 'Extrait du cahier des charges de Donalde, adressé au propriétaire (« tu », c’est lui). Il dit ses règles et ce qu’il attend, pas ce qui est déjà en place ni une donnée du jour. Ce qu’il a dit depuis passe avant.';

    public function __construct(private DepotMemoire $depot) {}

    public function nom(): string
    {
        return 'consulter_memoire';
    }

    public function description(): string
    {
        return 'Recherche dans la base de mémoire injectée (WhatsApp par compte, fiches clients, église, sorties, etc.) et la mémoire de base du propriétaire (plan et habitudes, règles du cabinet, finances, classement des documents). Utilise cet outil dès que l’utilisateur évoque un client, un compte WhatsApp, une conversation passée une règle du cabinet, une habitude ou une information personnalisée enregistrée en mémoire. Cherche avec un ou deux mots clés.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'requete' => ['type' => 'string', 'description' => 'Mot-clé, nom de client, compte WhatsApp ou identifiant (ex. MEM-WHATSAPP-0001).'],
                'categorie' => ['type' => 'string', 'description' => 'Nom ou slug de la mémoire (ex. whatsapp, eglise, clients).'],
                'source' => ['type' => 'string', 'description' => 'Nom exact ou partiel du compte ou du client pour ne pas mélanger les sources.'],
            ],
        ];
    }

    public function executer(array $parametres): array
    {
        $requete = isset($parametres['requete']) ? trim((string) $parametres['requete']) : null;
        $categorie = isset($parametres['categorie']) ? trim((string) $parametres['categorie']) : null;
        $source = isset($parametres['source']) ? trim((string) $parametres['source']) : null;

        $entrees = $this->depot->rechercher($requete ?: null, $categorie ?: null, $source ?: null, limite: 8);

        if ($entrees->isEmpty()) {
            $categories = MemoireCategorie::query()->orderBy('nom')->pluck('nom')->all();

            return [
                'ok' => true,
                'resume' => 'Aucune entrée trouvée en mémoire pour cette recherche.',
                'categories_disponibles' => $categories,
                'titres_disponibles' => MemoireEntree::query()->where('actif', true)->latest('updated_at')->limit(80)->pluck('titre')->all(),
                'resultats' => [],
            ];
        }

        return [
            'ok' => true,
            'resume' => $entrees->count().' entrée(s) trouvée(s) en mémoire.',
            'resultats' => $entrees->map(fn (MemoireEntree $e): array => [
                'id' => $e->id,
                'identifiant' => $e->identifiant,
                'categorie' => $e->categorie?->nom,
                'source' => $e->source ?? 'Générale',
                'titre' => $e->titre,
                'contenu' => Str::limit($e->contenu, self::EXTRAIT),
            ] + ($e->estDeBase() ? ['origine' => self::ORIGINE] : []))->all(),
        ];
    }
}
