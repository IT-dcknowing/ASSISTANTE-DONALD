<?php

namespace Modules\Reunions\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Core\Enums\Pole;
use Modules\Core\Enums\Role;
use Modules\Reunions\Enums\StatutReunion;
use Modules\Reunions\Models\Reunion;
use Modules\Reunions\Models\SegmentReunion;
use Modules\Reunions\Outils\LireReunions;
use Tests\TestCase;

class ReunionsTelechargementTest extends TestCase
{
    use RefreshDatabase;

    public function test_telechargement_texte_audio_et_acces_donald_par_titre(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['role' => Role::Proprietaire, 'actif' => true]);

        $reunion = Reunion::query()->create([
            'user_id' => $user->id,
            'titre' => 'Comité stratégique DCK',
            'pole' => Pole::Cabinet,
            'statut' => StatutReunion::Terminee,
            'debut_at' => now()->subHour(),
            'fin_at' => now(),
            'rapport' => ['contexte' => 'Point mensuel', 'decisions' => ['Lancer V2']],
        ]);

        SegmentReunion::query()->create([
            'reunion_id' => $reunion->id,
            'source' => SegmentReunion::NAVIGATEUR,
            'sequence' => 1,
            'debut_seconde' => 0,
            'texte' => 'Bonjour à tous, on lance la V2.',
        ]);

        Storage::disk('local')->put("reunions/{$reunion->id}/enregistrements/1.webm", 'audio-binaire');

        $this->actingAs($user)
            ->get(route('reunions.telecharger-texte', $reunion))
            ->assertOk()
            ->assertHeader('content-type', 'text/plain; charset=UTF-8');

        $this->actingAs($user)
            ->get(route('reunions.telecharger-audio', $reunion))
            ->assertOk();

        $outil = app(LireReunions::class);
        $resultat = $outil->executer(['recherche' => 'Comité stratégique DCK']);
        $this->assertTrue($resultat['ok']);
        $this->assertSame(1, $resultat['reunions'][0]['audio_fichiers']);
        $this->assertNotEmpty($resultat['reunions'][0]['url_texte']);
        $this->assertNotEmpty($resultat['reunions'][0]['url_audio']);
    }
}
