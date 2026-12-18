<?php

namespace Modules\Integrations\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Modules\Administration\Models\DriveGoogle;
use Modules\Integrations\Outils\GoogleDriveOutil;
use Tests\TestCase;

class GoogleDriveOutilTest extends TestCase
{
    use RefreshDatabase;

    public function test_donalde_peut_lister_lire_et_creer_des_fichiers_sur_plusieurs_drives(): void
    {
        DriveGoogle::create([
            'type' => 'cabinet',
            'libelle' => 'Drive Cabinet DCK',
            'email' => 'cabinet@dcknowing.com',
            'client_id' => 'cid-1',
            'client_secret' => 'sec-1',
            'refresh_token' => 'rt-1',
            'actif' => true,
        ]);

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'jeton-drive-1'], 200),
            'www.googleapis.com/drive/v3/files?*' => Http::response([
                'files' => [
                    ['id' => 'doc-1', 'name' => 'Contrat Client.gdoc', 'mimeType' => 'application/vnd.google-apps.document', 'modifiedTime' => '2026-12-18T10:00:00Z', 'webViewLink' => 'https://drive.google.com/file/d/doc-1'],
                ],
            ], 200),
            'www.googleapis.com/drive/v3/files/doc-1/export*' => Http::response('Contenu du contrat DCK', 200),
            'www.googleapis.com/drive/v3/files/doc-1?*' => Http::response([
                'id' => 'doc-1',
                'name' => 'Contrat Client.gdoc',
                'mimeType' => 'application/vnd.google-apps.document',
                'webViewLink' => 'https://drive.google.com/file/d/doc-1',
            ], 200),
            'www.googleapis.com/upload/drive/v3/files*' => Http::response([
                'id' => 'note-2',
                'name' => 'Note.txt',
                'webViewLink' => 'https://drive.google.com/file/d/note-2',
            ], 200),
        ]);

        $outil = app(GoogleDriveOutil::class);

        $drives = $outil->executer(['action' => 'lister_drives']);
        $this->assertTrue($drives['ok']);
        $this->assertCount(1, $drives['drives']);

        $fichiers = $outil->executer(['action' => 'lister_fichiers']);
        $this->assertTrue($fichiers['ok']);
        $this->assertSame('Contrat Client.gdoc', $fichiers['fichiers'][0]['nom']);

        $lecture = $outil->executer(['action' => 'lire_fichier', 'fichier_id' => 'doc-1']);
        $this->assertTrue($lecture['ok']);
        $this->assertSame('Contenu du contrat DCK', $lecture['fichier']['contenu']);

        $creation = $outil->executer(['action' => 'creer_fichier', 'drive' => 'cabinet', 'nom' => 'Note.txt', 'contenu' => 'Bonjour']);
        $this->assertTrue($creation['ok']);
        $this->assertSame('note-2', $creation['fichier']['id']);
    }
}
