<?php

namespace Modules\Core\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Administration\Models\DriveGoogle;
use Modules\Core\Enums\Role;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Courriels\Services\Boites;
use Tests\TestCase;

class GoogleOAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_peut_connecter_google_drive_en_un_clic(): void
    {
        config([
            'agenda.google.client_id' => 'client-id-google',
            'agenda.google.client_secret' => 'client-secret-google',
        ]);

        $admin = User::factory()->create(['role' => Role::SuperAdmin, 'actif' => true]);
        $reponse = $this->actingAs($admin)->get(route('google.oauth.rediriger', 'drive'));
        $reponse->assertRedirectContains('https://accounts.google.com/o/oauth2/v2/auth');

        parse_str((string) parse_url((string) $reponse->headers->get('Location'), PHP_URL_QUERY), $demande);
        $etat = $demande['state'];

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'access-123',
                'refresh_token' => 'refresh-drive-123',
            ], 200),
            'www.googleapis.com/oauth2/v2/userinfo' => Http::response([
                'email' => 'cabinet@dcknowing.com',
                'name' => 'Cabinet DCK',
            ], 200),
        ]);

        $this->actingAs($admin)->get(route('google.oauth.callback', [
            'state' => $etat,
            'code' => 'code-google-1',
        ]))->assertRedirect(route('admin.drives.index'));

        $this->assertDatabaseHas('drives_google', [
            'email' => 'cabinet@dcknowing.com',
            'type' => 'google',
            'actif' => true,
        ]);
        $this->assertSame('refresh-drive-123', DriveGoogle::first()->refresh_token);
    }

    public function test_proprietaire_peut_connecter_mail_google_en_un_clic(): void
    {
        $this->mock(Boites::class)->shouldReceive('essayer')->once();

        config([
            'agenda.google.client_id' => 'client-id-google',
            'agenda.google.client_secret' => 'client-secret-google',
        ]);

        $proprietaire = User::factory()->create(['role' => Role::SuperAdmin, 'actif' => true]);
        $reponse = $this->actingAs($proprietaire)->get(route('google.oauth.rediriger', 'mail'));
        $reponse->assertRedirectContains('https://accounts.google.com/o/oauth2/v2/auth');

        parse_str((string) parse_url((string) $reponse->headers->get('Location'), PHP_URL_QUERY), $demande);
        $etat = $demande['state'];

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'access-mail-123',
                'refresh_token' => 'refresh-mail-123',
            ], 200),
            'www.googleapis.com/oauth2/v2/userinfo' => Http::response([
                'email' => 'constant@gmail.com',
                'name' => 'Constant Keyman',
            ], 200),
        ]);

        $this->actingAs($proprietaire)->get(route('google.oauth.callback', [
            'state' => $etat,
            'code' => 'code-google-2',
        ]))->assertRedirect(route('courriels.boites.index'));

        $this->assertDatabaseHas('boites_mail', [
            'fournisseur' => 'google',
            'identifiant' => 'constant@gmail.com',
            'dossier' => 'INBOX',
        ]);
        $this->assertSame('refresh-mail-123', BoiteMailConfig::first()->oauth_refresh_token);
    }
}
