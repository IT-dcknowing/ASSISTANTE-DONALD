<?php

namespace Modules\Travaux\Outils;

use Illuminate\Support\Str;
use Modules\Core\Contracts\OutilDonalde;
use Modules\Core\Models\AuditLog;
use Modules\Travaux\Contracts\MoteurAgent;
use Modules\Travaux\Jobs\ExecuterTravail;
use Modules\Travaux\Models\Travail;

/**
 * Confie depuis la discussion un travail long à l'agent (rapport, analyse,
 * recherche, document à produire) et renvoie le lien de suivi.
 */
class LancerTravail implements OutilDonalde
{
    public function __construct(private MoteurAgent $moteur) {}

    public function nom(): string
    {
        return 'lancer_travail';
    }

    public function description(): string
    {
        return 'Lance un travail de fond confié à Donalde en mode agent : analyse de données volumineuses, recherche sur le web, rédaction d’un rapport ou d’un document complet produit en fichier (Word, Excel, PowerPoint, PDF, CSV, graphiques). À utiliser dès qu’une demande dépasse une simple réponse (plusieurs étapes, calculs, document à livrer). Le travail se poursuit en arrière-plan ; renvoie le lien où suivre l’avancement et télécharger les fichiers. Pour analyser des fichiers de l’utilisateur, invite-le à les déposer sur la page Travaux.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'consigne' => ['type' => 'string', 'description' => 'Consigne complète et autonome : objectif, contenu attendu, période, destinataire du document, contraintes.'],
                'format' => ['type' => 'string', 'enum' => ['word', 'excel', 'powerpoint', 'pdf', 'csv', 'graphique', 'texte'], 'description' => 'Format du livrable souhaité'],
            ],
            'required' => ['consigne'],
        ];
    }

    public function executer(array $parametres): array
    {
        $consigne = trim((string) ($parametres['consigne'] ?? ''));
        if ($consigne === '') {
            return ['ok' => false, 'erreur' => 'Consigne vide.'];
        }
        if (! $this->moteur->estDisponible()) {
            return ['ok' => false, 'erreur' => 'Le mode agent n’est pas disponible (désactivé ou clé API absente).'];
        }

        $travail = Travail::query()->create([
            'user_id' => auth()->id(),
            'titre' => Str::limit($consigne, 140),
            'consigne' => Str::limit($consigne, 20000, ''),
            'format' => $parametres['format'] ?? null,
        ]);
        AuditLog::noter('travail.lance', $travail, ['depuis' => 'discussion'], 'donalde');
        ExecuterTravail::dispatch($travail->id);

        return [
            'ok' => true,
            'resume' => 'Travail lancé : suivez l’avancement et récupérez les fichiers sur la page du travail.',
            'lien' => route('travaux.show', $travail),
        ];
    }
}
