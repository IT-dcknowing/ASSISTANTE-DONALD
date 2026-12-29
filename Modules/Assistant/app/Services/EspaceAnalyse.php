<?php

namespace Modules\Assistant\Services;

use Anthropic\Client;
use Anthropic\Core\FileParam;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Modules\Assistant\Models\Conversation;
use Modules\Assistant\Models\Message;
use Modules\Assistant\Support\TypeFichier;
use Throwable;

/**
 * Espace d'analyse de Donalde : bac à sable de l'API Claude (sans accès à
 * Internet ni à notre serveur) où elle ouvre les fichiers joints, fait ses
 * calculs et fabrique PDF, tableaux, documents et graphiques.
 *
 * Les copies déposées chez Anthropic expirent seules ; les fichiers produits
 * sont rapatriés sur notre disque privé puis effacés chez Anthropic.
 */
class EspaceAnalyse
{
    /** Durée de vie des copies déposées, comme celle du bac à sable (30 jours). */
    private const DUREE_DEPOT = 30 * 86400;

    /** Une copie bientôt expirée est redéposée. */
    private const MARGE = 86400;

    private const OCTETS_MAX = 100_000_000;

    private const PRODUITS_MAX = 20;

    private const ATELIER = 'donalde_atelier.py';

    private const PARLE_DE_DOCUMENTS = '/\b(pdf|excel|xlsx?|word|docx?|powerpoint|pptx?|html|csv|fichiers?|documents?|rapports?|tableaux?|tableurs?|classeurs?|pr[ée]sentations?|graphiques?|pages?|sites?|styles?|design\w*|maquettes?|mise en page|factures?|devis|affiches?|bilans?|suivi|plaquettes?|lettres?|courriers?)\b/iu';

    private const COMPETENCES = ['docx', 'pdf', 'pptx', 'xlsx'];

    /** Canaux qui n'affichent pas de fichiers. */
    private const CANAUX_SANS_FICHIERS = ['whatsapp', 'mobile'];

    /**
     * @param  array{analyse?: mixed}  $config
     */
    public function __construct(private array $config, private PiecesJointes $pieces) {}

    public function actifPour(Conversation $conversation): bool
    {
        return $conversation->exists
            && ! in_array($conversation->canal, self::CANAUX_SANS_FICHIERS, true)
            && ! in_array(strtolower(trim((string) ($this->config['analyse'] ?? 'oui'))), ['non', 'no', '0', 'false', 'faux', 'off'], true);
    }

    /**
     * @return array{type: string, name: string}
     */
    public function outil(): array
    {
        return ['type' => 'code_execution_20260521', 'name' => 'code_execution'];
    }

    /**
     * Le même espace sert toute la discussion : les fichiers déjà ouverts ou produits y restent.
     *
     * @return array{id?: string, skills: list<array{type: string, skillID: string, version: string}>}
     */
    public function conteneur(?string $identifiant): array
    {
        return array_filter(['id' => $identifiant]) + [
            'skills' => array_map(fn (string $c): array => ['type' => 'anthropic', 'skillID' => $c, 'version' => 'latest'], self::COMPETENCES),
        ];
    }

    /**
     * Dépose les fichiers de la discussion qui ne le sont pas encore.
     *
     * @param  Collection<int, Message>  $messages
     */
    public function deposer(Client $client, Collection $messages, bool $refaire = false): void
    {
        $reste = self::OCTETS_MAX;
        foreach ($messages->reverse() as $message) {
            $pieces = $message->pieces ?? [];
            foreach ($pieces as $i => $piece) {
                if (! $refaire && isset($piece['distant']) && ($piece['distant_fin'] ?? 0) > time() + self::MARGE) {
                    continue;
                }

                unset($pieces[$i]['distant'], $pieces[$i]['distant_fin']);
                $disque = Storage::disk('local');
                $taille = $disque->exists($piece['chemin']) ? $disque->size($piece['chemin']) : 0;
                if ($taille === 0 || $taille > $reste) {
                    continue;
                }

                try {
                    $depot = $client->files->upload(
                        file: FileParam::fromString((string) $disque->get($piece['chemin']), $piece['nom'], $piece['mime'] ?: 'application/octet-stream'),
                        expiresInSeconds: self::DUREE_DEPOT,
                    );
                    $reste -= $taille;
                    $pieces[$i]['distant'] = $depot->id;
                    $pieces[$i]['distant_fin'] = time() + self::DUREE_DEPOT;
                } catch (Throwable $exception) {
                    Log::warning('Donalde : fichier non déposé dans l’espace d’analyse', ['message' => $exception->getMessage()]);
                }
            }

            if ($pieces !== ($message->pieces ?? [])) {
                $message->update(['pieces' => $pieces]);
            }
        }
    }

    /**
     * Dépose l'atelier de mise en page (code Python de l'application) quand la
     * discussion parle de documents ; une seule copie sert toutes les discussions.
     *
     * @param  Collection<int, Message>  $messages
     */
    public function atelier(Client $client, Collection $messages, bool $refaire = false): ?string
    {
        $demandes = $messages->where('role', 'user')->reverse()->take(6)->pluck('contenu')->join(' ');
        if (preg_match(self::PARLE_DE_DOCUMENTS, $demandes) !== 1) {
            return null;
        }

        $chemin = module_path('Assistant', 'resources/atelier/'.self::ATELIER);
        $cle = 'donald.atelier.'.sha1_file($chemin);
        $connu = $refaire ? null : Cache::get($cle);
        if ($connu !== null) {
            return $connu;
        }

        try {
            $depot = $client->files->upload(
                file: FileParam::fromString((string) file_get_contents($chemin), self::ATELIER, 'text/x-python'),
                expiresInSeconds: self::DUREE_DEPOT,
            );
            Cache::put($cle, $depot->id, self::DUREE_DEPOT - 2 * self::MARGE);

            return $depot->id;
        } catch (Throwable $exception) {
            Log::warning('Donalde : atelier de mise en page non déposé', ['message' => $exception->getMessage()]);

            return null;
        }
    }

    /**
     * Identifiants des fichiers qu'une réponse de l'API vient de produire.
     *
     * @param  array<int, object>  $contenu
     * @return list<string>
     */
    public static function produits(array $contenu): array
    {
        $identifiants = [];
        foreach ($contenu as $bloc) {
            if (! in_array($bloc->type, ['bash_code_execution_tool_result', 'code_execution_tool_result'], true)
                || ! in_array($bloc->content->type ?? '', ['bash_code_execution_result', 'code_execution_result'], true)) {
                continue;
            }
            foreach ($bloc->content->content as $fichier) {
                $identifiants[] = $fichier->fileID;
            }
        }

        return $identifiants;
    }

    /**
     * Rapatrie les fichiers produits ; un même nom refait plusieurs fois ne garde que la dernière version.
     *
     * @param  list<string>  $identifiants
     * @return array{pieces: list<array{nom: string, chemin: string, mime: string, taille: int}>, manquants: int}
     */
    public function rapatrier(Client $client, array $identifiants): array
    {
        $derniers = [];
        $manquants = 0;
        foreach (array_unique($identifiants) as $identifiant) {
            try {
                $infos = $client->files->retrieveMetadata($identifiant);
                $derniers[$infos->filename][] = $infos;
            } catch (Throwable $exception) {
                $manquants++;
                Log::warning('Donalde : fichier produit introuvable', ['message' => $exception->getMessage()]);
            }
        }

        $pieces = [];
        foreach ($derniers as $nom => $versions) {
            $infos = end($versions);
            if (TypeFichier::estRefuse((string) $nom) || $infos->sizeBytes > self::OCTETS_MAX || count($pieces) >= self::PRODUITS_MAX) {
                $manquants++;

                continue;
            }

            try {
                $pieces[] = $this->pieces->rangerProduit($client->files->download($infos->id), (string) $nom, $infos->mimeType);
            } catch (Throwable $exception) {
                $manquants++;
                Log::warning('Donalde : fichier produit non récupéré', ['message' => $exception->getMessage()]);

                continue;
            }

            $this->oublier($client, array_map(fn (object $version): string => $version->id, $versions));
        }

        return ['pieces' => $pieces, 'manquants' => $manquants];
    }

    /**
     * Efface des copies chez Anthropic (sans gravité en cas d'échec : elles expirent seules).
     *
     * @param  list<string>  $identifiants
     */
    public function oublier(Client $client, array $identifiants): void
    {
        foreach ($identifiants as $identifiant) {
            try {
                $client->files->delete($identifiant);
            } catch (Throwable $exception) {
                Log::info('Donalde : copie distante non effacée', ['message' => $exception->getMessage()]);
            }
        }
    }
}
