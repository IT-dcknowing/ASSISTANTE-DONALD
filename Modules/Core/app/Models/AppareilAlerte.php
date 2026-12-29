<?php

namespace Modules\Core\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Appareil qui reçoit les alertes de Donalde, application fermée.
 *
 * - navigateur : abonnement aux notifications web (adresse et clés chiffrées) ;
 * - android : jeton qui ne sait que relever les alertes, sans aucun autre accès
 *   au compte. Seule son empreinte est stockée.
 *
 * @property int $id
 * @property int $user_id
 * @property string $type
 * @property string $nom
 * @property string $empreinte
 * @property ?string $adresse
 * @property ?string $cle_publique
 * @property ?string $secret
 * @property ?Carbon $actif_le
 * @property Carbon $created_at
 * @property ?User $utilisateur
 */
#[Hidden(['empreinte', 'adresse', 'cle_publique', 'secret'])]
class AppareilAlerte extends Model
{
    public const NAVIGATEUR = 'navigateur';

    public const ANDROID = 'android';

    private const PREFIXE = 'dna_';

    protected $table = 'appareils_alertes';

    protected $fillable = ['type', 'nom', 'empreinte', 'adresse', 'cle_publique', 'secret', 'actif_le'];

    protected function casts(): array
    {
        return [
            'adresse' => 'encrypted',
            'cle_publique' => 'encrypted',
            'secret' => 'encrypted',
            'actif_le' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function utilisateur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Le même navigateur qui se réabonne garde sa ligne.
     */
    public static function abonnerNavigateur(User $utilisateur, string $nom, string $adresse, string $clePublique, string $secret): self
    {
        $appareil = self::query()->firstOrNew(['empreinte' => hash('sha256', $adresse)]);
        $appareil->fill([
            'type' => self::NAVIGATEUR,
            'nom' => self::nomPropre($nom),
            'adresse' => $adresse,
            'cle_publique' => $clePublique,
            'secret' => $secret,
            'actif_le' => now(),
        ]);
        $appareil->user_id = $utilisateur->id;
        $appareil->save();
        self::limiter($utilisateur);

        return $appareil;
    }

    /**
     * @return array{0: self, 1: string} l'appareil et son jeton en clair, donné une seule fois
     */
    public static function emettrePourAndroid(User $utilisateur, string $nom): array
    {
        $clair = self::PREFIXE.Str::random(60);
        $appareil = new self([
            'type' => self::ANDROID,
            'nom' => self::nomPropre($nom),
            'empreinte' => hash('sha256', $clair),
            'actif_le' => now(),
        ]);
        $appareil->user_id = $utilisateur->id;
        $appareil->save();
        self::limiter($utilisateur);

        return [$appareil, $clair];
    }

    public static function trouverParJeton(string $clair): ?self
    {
        if (! str_starts_with($clair, self::PREFIXE) || strlen($clair) !== 64) {
            return null;
        }

        return self::query()->with('utilisateur')
            ->where('type', self::ANDROID)
            ->where('empreinte', hash('sha256', $clair))
            ->where('actif_le', '>', now()->subDays((int) config('core.alertes.inactivite_jours', 90)))
            ->first();
    }

    private static function limiter(User $utilisateur): void
    {
        $anciens = self::query()->where('user_id', $utilisateur->id)->orderByDesc('actif_le')->orderByDesc('id')
            ->skip((int) config('core.alertes.max_par_utilisateur', 6))->take(PHP_INT_MAX)->pluck('id');
        self::query()->whereIn('id', $anciens)->delete();
    }

    private static function nomPropre(string $nom): string
    {
        return Str::limit(trim(strip_tags($nom)) ?: 'Appareil', 97);
    }
}
