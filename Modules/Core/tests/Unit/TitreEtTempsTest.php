<?php

namespace Modules\Core\Tests\Unit;

use Illuminate\Support\Carbon;
use Modules\Core\Support\TempsRestant;
use Modules\Core\Support\TitreCourt;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class TitreEtTempsTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function titres(): array
    {
        return [
            'déjà court' => ['Appeler SOTRA', 'Appeler SOTRA'],
            'coupé au bon mot' => ["Vérifier la prise en charge de la panne Selflow par l'équipe informatique", 'Vérifier la prise en charge de la panne Selflow…'],
            'première proposition' => ['Répondre à Mme Koné : elle attend le devis de la mission 2027 avant vendredi', 'Répondre à Mme Koné'],
            'première ligne' => ["Déposer la DSF\nPenser à joindre les annexes", 'Déposer la DSF'],
            'une virgule de nombre ne coupe pas' => ['Envoyer les 1,5 million à la DGI (acompte de décembre) avec la note jointe', 'Envoyer les 1,5 million à la DGI'],
        ];
    }

    #[DataProvider('titres')]
    public function test_un_titre_tient_sur_une_ligne(string $texte, string $attendu): void
    {
        $this->assertSame($attendu, TitreCourt::de($texte));
    }

    public function test_un_mot_sans_fin_ne_deborde_pas(): void
    {
        $this->assertLessThanOrEqual(61, mb_strlen(TitreCourt::de(str_repeat('a', 300))));
    }

    /** @return array<string, array{string, bool, string, string}> */
    public static function delais(): array
    {
        return [
            'heures' => ['2026-12-29 13:00', true, 'Dans 3 heures', TempsRestant::JOUR],
            'minutes' => ['2026-12-29 10:25', true, 'Dans 25 minutes', TempsRestant::JOUR],
            'heure passée' => ['2026-12-29 08:00', true, 'En retard de 2 heures', TempsRestant::RETARD],
            'jour sans heure' => ['2026-12-29 00:00', false, 'Aujourd’hui', TempsRestant::JOUR],
            'demain' => ['2026-12-30 12:00', true, 'Demain 12h00', TempsRestant::CINQ_JOURS],
            'cinq jours' => ['2027-01-03 09:00', true, 'Dans 5 jours', TempsRestant::CINQ_JOURS],
            'dix jours' => ['2027-01-08 00:00', false, 'Dans 10 jours', TempsRestant::DIX_JOURS],
            'loin' => ['2027-01-09 00:00', false, 'Dans 11 jours', TempsRestant::PLUS_TARD],
            'retard' => ['2026-12-27 23:59', false, 'En retard de 2 jours', TempsRestant::RETARD],
        ];
    }

    #[DataProvider('delais')]
    public function test_le_temps_restant_se_dit_simplement(string $quand, bool $aUneHeure, string $texte, string $tranche): void
    {
        Carbon::setTestNow('2026-12-29 10:00:00');
        $reste = new TempsRestant(Carbon::parse($quand), $aUneHeure);

        $this->assertSame($texte, $reste->enClair());
        $this->assertSame($tranche, $reste->tranche());
    }
}
