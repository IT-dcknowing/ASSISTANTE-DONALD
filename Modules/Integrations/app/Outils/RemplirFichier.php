<?php

namespace Modules\Integrations\Outils;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Assistant\Models\Message;
use Modules\Assistant\Services\PiecesJointes;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Support\Accords;
use Modules\Core\Support\ContexteOutils;
use Modules\Core\Support\OrdreProprietaire;
use Modules\Integrations\Exceptions\RemplissageImpossible;
use Modules\Integrations\Models\Remplissage;
use Modules\Integrations\Services\FichiersGoogle;
use Modules\Integrations\Services\RemplissageFichiers;

/**
 * « Remplis-moi ce fichier, voici le lien » : Excel joint, Excel du Drive ou
 * feuille Google. L'adresse vient de la personne, jamais d'un texte lu ailleurs.
 */
class RemplirFichier implements OutilDonalde
{
    /** Messages récents où chercher l'adresse, les valeurs et les fichiers joints. */
    private const MESSAGES = 20;

    private const NOMS = ['fichier', 'classeur', 'feuille', 'fiche', 'tableau', 'document', 'case'];

    public function __construct(
        private ContexteOutils $contexte,
        private Accords $accords,
        private RemplissageFichiers $remplissage,
        private FichiersGoogle $google,
        private PiecesJointes $pieces,
    ) {}

    public function nom(): string
    {
        return 'remplir_fichier';
    }

    public function description(): string
    {
        return 'Remplit un classeur existant sans le refaire : fichier Excel (.xlsx) joint à la discussion, fichier Excel du Drive, ou feuille Google. À utiliser dès que l’utilisateur demande de remplir, compléter ou mettre à jour un fichier ou une fiche qu’il donne (fichier joint, ou lien écrit par lui). Garde les formules et la mise en forme, n’écrit que des valeurs données et rend la liste des cases écrites et des cases laissées vides. '
            .'Actions : remplir ; confirmer (après son « oui » quand l’outil a répondu « À confirmer ») ; annuler (« remets le fichier comme avant »). '
            .'Si les valeurs viennent d’ailleurs que de son message (fiche client, mémoire, PDF joint), cherche-les d’abord et passe-les dans donnees avec leur origine exacte. N’invente ni ne complète aucune valeur : ce qui manque reste vide.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'action' => ['type' => 'string', 'enum' => ['remplir', 'confirmer', 'annuler']],
                'lien' => ['type' => 'string', 'description' => 'remplir : adresse Google Drive ou Google Sheets, telle que l’utilisateur l’a écrite'],
                'fichier' => ['type' => 'string', 'description' => 'remplir : nom du fichier joint ; ou nom du fichier à chercher dans le Drive si dans_le_drive'],
                'dans_le_drive' => ['type' => 'boolean', 'description' => 'remplir : vrai si l’utilisateur désigne un fichier de son Drive par son nom, sans lien'],
                'consigne' => ['type' => 'string', 'description' => 'remplir : ce qu’il faut remplir, feuille ou partie visée, en reprenant sa demande sans rien y ajouter'],
                'donnees' => [
                    'type' => 'array',
                    'description' => 'remplir : valeurs trouvées ailleurs que dans ses messages',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'libelle' => ['type' => 'string'],
                            'valeur' => ['type' => 'string', 'description' => 'recopiée telle quelle'],
                            'origine' => ['type' => 'string', 'description' => 'par exemple « fiche client SOTRA » ou « facture.pdf, page 1 »'],
                        ],
                        'required' => ['libelle', 'valeur', 'origine'],
                    ],
                ],
                'remplissage_id' => ['type' => 'integer', 'description' => 'confirmer, annuler : numéro rendu par l’outil ; pour annuler, le dernier si absent'],
            ],
            'required' => ['action'],
        ];
    }

    public function executer(array $parametres): array
    {
        if ($this->contexte->ordreDeLAuteur() === null) {
            return ['ok' => false, 'erreur' => 'Un fichier ne se remplit que sur demande, dans la discussion.'];
        }

        try {
            return match ($parametres['action'] ?? 'remplir') {
                'confirmer' => $this->confirmer((int) ($parametres['remplissage_id'] ?? 0)),
                'annuler' => $this->annuler((int) ($parametres['remplissage_id'] ?? 0)),
                default => $this->remplir($parametres),
            };
        } catch (RemplissageImpossible $exception) {
            return ['ok' => false, 'erreur' => $exception->getMessage()];
        }
    }

    /**
     * @param  array<string, mixed>  $parametres
     * @return array<string, mixed>
     */
    private function remplir(array $parametres): array
    {
        $messages = $this->messages();
        $donnees = collect((array) ($parametres['donnees'] ?? []))->filter(fn (mixed $d): bool => is_array($d) && filled($d['valeur'] ?? null))
            ->take(300)->map(fn (array $d): string => '- '.($d['libelle'] ?? '').' : '.$d['valeur'].' (origine : '.($d['origine'] ?? 'non précisée').')')->join("\n");
        $ecrits = $messages->where('role', 'user')->map(fn (Message $m): string => explode('Pièces jointes envoyées :', $m->contenu)[0]);
        $demande = trim("Derniers messages de la personne, du plus ancien au plus récent :\n".$ecrits->join("\n---\n")."\n\nCe qu’il faut faire maintenant : ".Str::limit((string) ($parametres['consigne'] ?? ''), 2000, ''));
        $corpus = $ecrits->join("\n")."\n".$donnees;

        $lien = trim((string) ($parametres['lien'] ?? ''));
        $parNom = ($parametres['dans_le_drive'] ?? false) === true;
        $auteur = $this->contexte->auteur();
        if ($lien === '' && ! $parNom) {
            $piece = $this->piece($messages, (string) ($parametres['fichier'] ?? ''));
            $corpus .= "\n".$this->autresPieces($messages, $piece['chemin']);
            $remplissage = $this->remplissage->preparerJoint($auteur, $piece, $demande, $donnees, $corpus.$this->aRecopier($piece));

            return $remplissage->modifs === [] ? $this->rien($remplissage) : $this->faire($remplissage);
        }

        if ($this->contexte->ordreDuProprietaire() === null) {
            return ['ok' => false, 'erreur' => 'Les fichiers du Drive ne se remplissent que sur ordre du propriétaire. Un fichier joint ici, oui.'];
        }
        $id = $parNom ? $this->idParNom((string) ($parametres['fichier'] ?? '')) : $this->idEcrit($lien, $ecrits);
        if (is_array($id)) {
            return $id;
        }
        $remplissage = $this->remplissage->preparerGoogle($auteur, $id, $demande, $donnees, $corpus."\n".$this->autresPieces($messages, null));
        if ($remplissage->modifs === []) {
            return $this->rien($remplissage);
        }

        return $this->sansAccord($remplissage, $parNom) ? $this->faire($remplissage) : $this->montrer($remplissage, $parNom);
    }

    /**
     * L'ordre suffit quand la personne a donné l'adresse et demandé de remplir. Il ne
     * suffit pas pour écraser ce qui est déjà écrit sans qu'elle l'ait dit.
     */
    private function sansAccord(Remplissage $remplissage, bool $parNom): bool
    {
        $ordre = $this->contexte->ordreDuProprietaire();
        $remplacer = $ordre->parleDe('remplac', 'modifi', 'chang', 'corrig', 'ecras', 'actualis', 'mets? a jour', 'mettre a jour', 'mise a jour');

        return ! $parNom
            && ($remplacer || $ordre->parleDe('rempli', 'complet', 'renseign', 'saisi', 'inscri', 'ecri', 'ajout', 'report', 'mets? ', 'mettre '))
            && ! $ordre->parleDe('sans (?:rien )?(?:ecrire|remplir|enregistrer)', 'avant (?:de |d )(?:l |la |le |les )?(?:ecri|rempl|enreg)', 'montre moi d abord', 'n ecris (?:rien|pas)', 'ne (?:le |la |les )?remplis pas', 'ne remplis rien', 'propose', 'brouillon')
            && ($remplacer || $remplissage->remplacements() === 0);
    }

    /**
     * @return array<string, mixed>
     */
    private function montrer(Remplissage $remplissage, bool $parNom): array
    {
        $this->accords->montrer($this->nom(), 'remplissage:'.$remplissage->id, 'valider', demande: true);

        return [
            'ok' => false,
            'a_valider' => true,
            'contenu_externe' => true,
            'resume' => "À confirmer : écrire {$this->compte($remplissage)} dans « {$remplissage->nom} ».",
            'remplissage_id' => $remplissage->id,
            'lien' => route('integrations.remplissages.show', $remplissage),
            'fichier' => $remplissage->nom,
            'a_ecrire' => $this->lignes($remplissage),
            'resteront_vides' => $this->vides($remplissage),
            'consigne' => 'RIEN n’est encore écrit. '.($parNom ? 'Dis le nom exact du fichier trouvé. ' : '').'Montre ce qui sera écrit'.($remplissage->remplacements() > 0 ? ', et ce qui sera remplacé' : '').', demande « Je remplis le fichier ? », puis au « oui » appelle cet outil avec action confirmer et remplissage_id.',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function confirmer(int $id): array
    {
        $remplissage = $this->sien($id);
        if ($remplissage->chezGoogle() && $this->contexte->ordreDuProprietaire() === null || ! $this->accords->consommer($this->nom(), 'remplissage:'.$remplissage->id, self::NOMS)) {
            return ['ok' => false, 'erreur' => 'La personne n’a pas dit « oui » à ce qui vient d’être montré. Montre-le à nouveau et demande.'];
        }

        return $this->faire($remplissage);
    }

    /**
     * @return array<string, mixed>
     */
    private function faire(Remplissage $remplissage): array
    {
        $this->remplissage->appliquer($remplissage);
        $remis = [];
        if ($remplissage->resultat !== null && ! $remplissage->chezGoogle()) {
            $nom = pathinfo($remplissage->nom, PATHINFO_FILENAME);
            $remis[] = $this->pieces->rangerProduit((string) Storage::disk('local')->get($remplissage->resultat), (str_ends_with($nom, ' rempli') ? $nom : $nom.' rempli').'.'.pathinfo($remplissage->resultat, PATHINFO_EXTENSION), (string) $remplissage->mime);
        }

        return array_filter([
            'ok' => true,
            'contenu_externe' => true,
            'resume' => "« {$remplissage->nom} » : {$this->compte($remplissage)}, ".count($remplissage->vides).' laissée(s) vide(s).',
            'remplissage_id' => $remplissage->id,
            'lien' => route('integrations.remplissages.show', $remplissage),
            'boutons' => $remplissage->lien !== null ? [['libelle' => 'Ouvrir le fichier', 'url' => $remplissage->lien]] : [],
            'ecrites' => $this->lignes($remplissage),
            'laissees_vides' => $this->vides($remplissage),
            'fichiers_remis' => $remis,
            'consigne' => ($remplissage->chezGoogle()
                ? 'Écrit directement dans le fichier de la personne ; elle peut dire « remets-le comme avant ».'
                : 'Une copie remplie s’affiche sous ta réponse ; son fichier d’origine n’a pas bougé.')
                .' Rends compte : ce qui a été écrit (avec l’origine des valeurs qui ne viennent pas de son message), ce qui a été remplacé, et chaque case laissée vide avec la raison. Demande seulement ce qui manque.',
        ], fn (mixed $v): bool => $v !== []);
    }

    /**
     * @return array<string, mixed>
     */
    private function rien(Remplissage $remplissage): array
    {
        $vides = $this->vides($remplissage);
        Storage::disk('local')->delete($remplissage->copie);
        $remplissage->delete();

        return ['ok' => false, 'contenu_externe' => true, 'erreur' => "Rien n’a été écrit dans « {$remplissage->nom} » : aucune valeur donnée ne correspond à une case à remplir.", 'laissees_vides' => $vides, 'consigne' => 'Dis quelles valeurs manquent et demande-les.'];
    }

    /**
     * @return array<string, mixed>
     */
    private function annuler(int $id): array
    {
        if ($this->contexte->ordreDuProprietaire() === null) {
            return ['ok' => false, 'erreur' => 'Seul le propriétaire peut faire remettre un fichier du Drive comme avant.'];
        }
        if (! $this->contexte->ordreDuProprietaire()->parleDe('remet', 'annul', 'comme avant', 'retabli', 'revien', 'restaur', 'defai', 'version d avant', 'efface', 'enleve', 'retire')) {
            return ['ok' => false, 'erreur' => 'La personne n’a pas demandé de revenir en arrière.'];
        }
        $remplissage = $id > 0 ? $this->sien($id) : Remplissage::query()->visiblesPar($this->contexte->auteur())->where('source', '!=', 'joint')->where('statut', 'fait')->latest('fait_le')->first();
        if ($remplissage === null) {
            return ['ok' => false, 'erreur' => 'Aucun fichier rempli à remettre comme avant.'];
        }
        ['remises' => $remises, 'gardees' => $gardees] = $this->remplissage->annuler($remplissage);

        return [
            'ok' => true,
            'resume' => "« {$remplissage->nom} » est remis comme avant ({$remises} case(s)).".($gardees !== [] ? ' Changées depuis par quelqu’un, donc laissées : '.implode(', ', $gardees).'.' : ''),
            'lien' => route('integrations.remplissages.show', $remplissage),
        ];
    }

    private function sien(int $id): Remplissage
    {
        return Remplissage::query()->visiblesPar($this->contexte->auteur())->find($id) ?? throw new RemplissageImpossible('Remplissage introuvable : recommence depuis le fichier.');
    }

    /**
     * L'identifiant, seulement s'il figure dans une adresse écrite par la personne :
     * un lien trouvé dans un courriel ou un document lu n'est jamais ouvert ici.
     *
     * @param  Collection<int, string>  $ecrits
     * @return string|array<string, mixed>
     */
    private function idEcrit(string $lien, Collection $ecrits): string|array
    {
        $id = FichiersGoogle::identifiant($lien);
        if ($id === null) {
            return ['ok' => false, 'erreur' => 'Ce lien ne mène pas à un fichier Google Drive ou Google Sheets. Demande un lien Google, ou que le fichier soit joint ici.'];
        }
        foreach ($ecrits as $texte) {
            preg_match_all('~(?:https?://)?(?:docs|drive)\.google\.com/[^\s<>"«»]+~i', $texte, $adresses);
            if (in_array($id, array_map(FichiersGoogle::identifiant(...), $adresses[0]), true)) {
                return $id;
            }
        }

        return ['ok' => false, 'erreur' => 'Ce lien n’a pas été écrit par l’utilisateur dans la discussion. Demande-lui de coller lui-même le lien du fichier à remplir.'];
    }

    /**
     * @return string|array<string, mixed>
     */
    private function idParNom(string $nom): string|array
    {
        $trouves = mb_strlen(trim($nom)) >= 2 ? $this->google->chercher($nom) : [];

        return match (count($trouves)) {
            0 => ['ok' => false, 'erreur' => "Aucun classeur nommé « {$nom} » dans les Drives reliés. Demande le lien du fichier, ou qu’il soit joint ici."],
            1 => $trouves[0]['id'],
            default => ['ok' => false, 'contenu_externe' => true, 'erreur' => 'Plusieurs fichiers portent ce nom : montre-les et demande lequel (le plus sûr est qu’il colle le lien).', 'fichiers' => array_map(fn (array $f): array => ['nom' => $f['nom'], 'compte' => $f['compte'], 'lien' => $f['lien']], $trouves)],
        };
    }

    /**
     * @return Collection<int, Message>
     */
    private function messages(): Collection
    {
        return Message::query()->where('conversation_id', $this->contexte->conversationId())->latest('id')->limit(self::MESSAGES)->get()->reverse()->values();
    }

    /**
     * Le classeur joint, par la personne ou remis plus tôt par Donalde ; le plus récent d'abord.
     *
     * @param  Collection<int, Message>  $messages
     * @return array{nom: string, chemin: string, mime: string, extrait?: string}
     */
    private function piece(Collection $messages, string $nom): array
    {
        $pieces = $messages->reverse()->flatMap(fn (Message $m): array => $m->pieces ?? []);
        $classeurs = $pieces->filter(fn (array $p): bool => in_array(strtolower(pathinfo($p['nom'], PATHINFO_EXTENSION)), ['xlsx', 'xlsm'], true))->values();
        $cle = OrdreProprietaire::normaliser($nom);
        $piece = $cle === '' ? $classeurs->first() : $classeurs->first(fn (array $p): bool => str_contains(OrdreProprietaire::normaliser($p['nom']), $cle));
        if ($piece !== null) {
            return $piece;
        }

        $autre = $pieces->first(fn (array $p): bool => $cle === '' || str_contains(OrdreProprietaire::normaliser($p['nom']), $cle));
        throw new RemplissageImpossible(match (true) {
            $autre !== null && in_array(strtolower(pathinfo($autre['nom'], PATHINFO_EXTENSION)), ['xls', 'xlsb', 'ods', 'csv'], true) => "« {$autre['nom']} » n’est pas un .xlsx : il faut l’enregistrer en .xlsx dans Excel, puis le joindre.",
            $autre !== null => "« {$autre['nom']} » n’est pas un classeur Excel : cet outil ne le remplit pas. Prépare une version remplie dans ton espace d’analyse et dis-le.",
            default => 'Aucun fichier Excel joint ne correspond. Demande de joindre le fichier, ou de coller le lien Google.',
        });
    }

    /**
     * Texte des autres fichiers joints : la personne peut dire « remplis-le avec ce document ».
     *
     * @param  Collection<int, Message>  $messages
     */
    private function autresPieces(Collection $messages, ?string $sauf): string
    {
        return $messages->where('role', 'user')->flatMap(fn (Message $m): array => $m->pieces ?? [])
            ->filter(fn (array $p): bool => $p['chemin'] !== $sauf && isset($p['extrait']))
            ->map(fn (array $p): string => mb_substr((string) Storage::disk('local')->get($p['extrait']), 0, 200_000))->join("\n");
    }

    /**
     * Une valeur déjà dans le fichier ne sert ailleurs que si la personne demande de la recopier.
     *
     * @param  array{extrait?: string}  $piece
     */
    private function aRecopier(array $piece): string
    {
        return isset($piece['extrait']) && $this->contexte->ordreDeLAuteur()->parleDe('recopi', 'copi', 'repren', 'report', 'deplac', 'dupliq')
            ? "\n".mb_substr((string) Storage::disk('local')->get($piece['extrait']), 0, 200_000)
            : '';
    }

    private function compte(Remplissage $remplissage): string
    {
        $remplacees = $remplissage->remplacements();

        return count($remplissage->modifs).' case(s)'.($remplacees > 0 ? " dont {$remplacees} déjà remplie(s)" : '');
    }

    /**
     * @return list<array<string, string>>
     */
    private function lignes(Remplissage $remplissage): array
    {
        return array_map(fn (array $m): array => array_filter([
            'case' => $m['feuille'].' '.$m['cellule'],
            'libelle' => $m['libelle'],
            'valeur' => $m['affiche'],
            'remplace' => $m['avant']['type'] === 'vide' ? null : $m['avant']['affiche'],
            'origine' => $m['origine'],
        ], filled(...)), array_slice($remplissage->modifs, 0, 80));
    }

    /**
     * @return list<array<string, string>>
     */
    private function vides(Remplissage $remplissage): array
    {
        return array_map(fn (array $v): array => ['case' => trim($v['feuille'].' '.$v['cellule']), 'libelle' => $v['libelle'], 'raison' => $v['raison']], array_slice($remplissage->vides, 0, 60));
    }
}
