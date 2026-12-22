<?php

namespace Modules\Rituels\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Modules\Core\Casts\DateSimple;
use Modules\Core\Enums\Role;

/**
 * @property int $id
 * @property string $type
 * @property Carbon $jour
 * @property string $titre
 * @property ?string $introduction
 * @property list<array{cle: string, titre: string, lignes: list<string>, alerte: bool, externe?: bool}> $rubriques
 * @property ?int $conversation_id
 */
class Rapport extends Model
{
    public const TYPES = [
        'briefing' => 'Briefing du matin',
        'relance' => 'Relance',
        'rapport' => 'Rapport du soir',
        'preparation' => 'Préparation du lendemain',
    ];

    protected $table = 'rapports';

    protected $fillable = ['type', 'jour', 'titre', 'introduction', 'rubriques', 'conversation_id'];

    protected function casts(): array
    {
        return ['jour' => DateSimple::class, 'rubriques' => 'array'];
    }

    /**
     * @param  bool  $sansExterne  ne garde que le titre des rubriques tirées de messages de tiers
     */
    public function enTexte(bool $sansExterne = false): string
    {
        $texte = $this->titre."\n\n".($this->introduction ? $this->introduction."\n\n" : '');
        foreach ($this->rubriques as $rubrique) {
            $texte .= mb_strtoupper($rubrique['titre'])."\n";
            foreach ($sansExterne && ($rubrique['externe'] ?? false) ? [] : $rubrique['lignes'] as $ligne) {
                $texte .= "- {$ligne}\n";
            }
            $texte .= "\n";
        }

        return trim($texte);
    }

    /**
     * Version à montrer à une personne : ce qui vient des messages reçus par
     * le propriétaire (courriels, points à suivre) n'est que pour lui.
     */
    public function pour(?object $personne): self
    {
        if ($personne instanceof User && $personne->role === Role::Proprietaire) {
            return $this;
        }

        $copie = clone $this;
        $copie->rubriques = array_values(array_filter($this->rubriques, fn (array $r): bool => ! ($r['externe'] ?? false)));

        return $copie;
    }

    public function aDesAlertes(): bool
    {
        return collect($this->rubriques)->contains('alerte', true);
    }
}
