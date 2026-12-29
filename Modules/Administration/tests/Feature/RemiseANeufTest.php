<?php

namespace Modules\Administration\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Administration\Models\DriveGoogle;
use Modules\Administration\Models\MemoireEntree;
use Modules\Administration\Services\RemiseANeuf;
use Modules\Agenda\Models\Evenement;
use Modules\Agenda\Outils\BilanAgenda;
use Modules\Agenda\Services\LectureGoogle;
use Modules\Agenda\Services\PlacesAgenda;
use Modules\Core\Enums\Role;
use Modules\Core\Http\Middleware\ExigerConfirmationRecente;
use Modules\Core\Models\AuditLog;
use Modules\Core\Models\Setting;
use Modules\Core\Support\Totp;
use Modules\Courriels\Models\BoiteMailConfig;
use Modules\Finances\Database\Seeders\FinancesDatabaseSeeder;
use Modules\Taches\Models\Tache;
use Modules\Travaux\Contracts\MoteurAgent;
use Modules\Travaux\Models\Travail;
use Tests\TestCase;

class RemiseANeufTest extends TestCase
{
    use RefreshDatabase;

    private const ESSAI = 'testeur.essai@gmail.com';

    private const AUTRE_ESSAI = 'second.essai@cabinet.test';

    private const NOM = 'Zéphyrin';

    private string $stockage;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        Http::fake();

        // Journaux et état « fermée » dans un dossier à part : l'effacement ne touche pas la machine de travail.
        $this->stockage = sys_get_temp_dir().'/donalde-neuf-'.uniqid();
        File::ensureDirectoryExists($this->stockage.'/logs');
        File::ensureDirectoryExists($this->stockage.'/app');
        File::ensureDirectoryExists($this->stockage.'/framework');
        $this->app->useStoragePath($this->stockage);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->stockage);
        parent::tearDown();
    }

    /**
     * Une ligne qui porte l'adresse et le nom des essais dans chaque table à effacer.
     */
    private function remplirToutesLesTables(): void
    {
        $marque = self::NOM.' '.self::ESSAI;
        DB::statement('PRAGMA defer_foreign_keys = ON');
        foreach (array_merge(...array_values(RemiseANeuf::EFFACEES)) as $table) {
            $ligne = [];
            foreach (Schema::getColumns($table) as $colonne) {
                if ($colonne['auto_increment']) {
                    continue;
                }
                $ligne[$colonne['name']] = match (true) {
                    str_contains($colonne['type'], 'char') || str_contains($colonne['type'], 'text') => $marque,
                    str_contains($colonne['type'], 'date') || str_contains($colonne['type'], 'time') => '2026-12-29 10:00:00',
                    default => 1,
                };
            }
            DB::table($table)->insert($ligne);
        }
    }

    private function relierLesComptes(): void
    {
        foreach ([self::ESSAI, self::AUTRE_ESSAI, 'dirigeant@cabinet.test'] as $adresse) {
            BoiteMailConfig::query()->create(['fournisseur' => 'dck', 'libelle' => $adresse, 'serveur' => 'mail.cabinet.test', 'port' => 993, 'identifiant' => $adresse, 'mot_de_passe' => 'x', 'actif' => true, 'dernier_uid' => 40, 'connectee_le' => now()]);
        }
        foreach ([self::ESSAI, 'dirigeant@cabinet.test'] as $adresse) {
            DriveGoogle::query()->create(['type' => 'cabinet', 'libelle' => $adresse, 'email' => $adresse, 'client_id' => 'x', 'client_secret' => 'x', 'refresh_token' => 'x']);
        }
        app(PlacesAgenda::class)->relier(self::ESSAI, 'jeton-essai', null);
        app(PlacesAgenda::class)->relier('dirigeant@cabinet.test', 'jeton-dirigeant', null);
    }

    public function test_chaque_table_est_rangee_dans_ce_qui_part_ou_ce_qui_reste(): void
    {
        $rangees = [...array_merge(...array_values(RemiseANeuf::EFFACEES)), ...array_keys(RemiseANeuf::GARDEES)];
        $presentes = collect(Schema::getTables())->pluck('name')->reject(fn (string $t): bool => str_starts_with($t, 'sqlite_'))->sort()->values()->all();
        sort($rangees);

        $this->assertSame($presentes, $rangees, 'Une nouvelle table se range dans RemiseANeuf : EFFACEES ou GARDEES.');
    }

    public function test_apres_la_remise_a_neuf_les_essais_ne_se_retrouvent_nulle_part(): void
    {
        $proprietaire = User::factory()->create(['role' => Role::Proprietaire]);
        $this->relierLesComptes();
        $this->remplirToutesLesTables();
        foreach (array_keys(RemiseANeuf::DOSSIERS) as $dossier) {
            Storage::disk('local')->put("{$dossier}/1/".self::NOM.'.txt', self::ESSAI);
        }
        Storage::disk('local')->put('application-mobile/donalde.apk', 'apk');
        File::put($this->stockage.'/logs/laravel.log', 'Erreur pour '.self::ESSAI);
        File::put($this->stockage.'/app/reunion-3-audio.zip', 'son');
        Setting::ecrire('rituels.briefing', '06:30');
        Setting::ecrire('donald.fonction', 'Secrétaire générale');
        Setting::ecrire('plan.jour', ['taches' => [self::NOM]]);
        Cache::forever('essai', self::NOM);
        AuditLog::noter('evenement.cree', details: ['titre' => 'Rendez-vous de '.self::NOM], acteur: 'donalde');

        $options = ['--essai' => [self::ESSAI, self::AUTRE_ESSAI], '--nom' => [self::NOM]];
        $avant = app(RemiseANeuf::class)->chercher([self::ESSAI, self::NOM]);
        $this->assertGreaterThan(14, count($avant));

        $this->artisan('donalde:remise-a-neuf', $options)->expectsOutputToContain('Rien n’a été effacé')->assertSuccessful();
        $this->artisan('donalde:remise-a-neuf', $options + ['--confirmer' => 'vider'])->assertFailed();
        $this->assertSame($avant, app(RemiseANeuf::class)->chercher([self::ESSAI, self::NOM]));

        $this->artisan('donalde:remise-a-neuf', $options + ['--confirmer' => 'VIDER'])->expectsOutputToContain('C’est fait')->assertSuccessful();

        $this->assertSame(['Journal d’audit'], array_keys(app(RemiseANeuf::class)->chercher([self::ESSAI, self::AUTRE_ESSAI, self::NOM])));
        foreach (array_merge(...array_values(RemiseANeuf::EFFACEES)) as $table) {
            $attendu = match ($table) {
                'comptes' => 4,
                'memoire_entrees', 'memoire_categories' => null,
                default => 0,
            };
            $attendu === null ? $this->assertNotSame(0, DB::table($table)->count()) : $this->assertDatabaseCount($table, $attendu);
        }
        $this->assertSame([], array_filter(Storage::disk('local')->allFiles(), fn (string $f): bool => ! str_starts_with($f, 'memoire/') && $f !== 'application-mobile/donalde.apk'));
        Storage::disk('local')->assertExists('application-mobile/donalde.apk');
        $this->assertFileDoesNotExist($this->stockage.'/app/reunion-3-audio.zip');
        $this->assertNull(Cache::get('essai'));
        $this->assertFalse($this->app->isDownForMaintenance());

        // Reste ce qui est annoncé, et l'agenda gardé n'est plus celui des essais.
        $this->assertModelExists($proprietaire);
        $boite = BoiteMailConfig::query()->sole();
        $this->assertSame(['dirigeant@cabinet.test', 40, 'x'], [$boite->identifiant, $boite->dernier_uid, $boite->mot_de_passe]);
        $this->assertSame('dirigeant@cabinet.test', DriveGoogle::query()->sole()->email);
        $this->assertSame(['dirigeant@cabinet.test', null], array_column(app(PlacesAgenda::class)->etat(), 'adresse'));
        $this->assertSame('jeton-dirigeant', config('agenda.google.refresh_token'));
        $this->assertSame('06:30', Setting::lire('rituels.briefing'));
        $this->assertSame('Secrétaire générale', Setting::lire('donald.fonction'));
        $this->assertNull(Setting::lire('plan.jour'));
        $this->assertSame(0, MemoireEntree::query()->whereNull('cle_base')->count());

        // Le journal d'audit reste entier, mais Donalde n'y lit plus les essais.
        $this->assertNull(AuditLog::premiereRupture());
        $this->assertSame([], app(BilanAgenda::class)->executer([])['actions_de_donalde']);
    }

    public function test_la_recherche_lit_les_valeurs_chiffrees_et_les_comptes_utilisateurs(): void
    {
        User::factory()->create(['name' => self::NOM]);
        BoiteMailConfig::query()->create(['fournisseur' => 'dck', 'libelle' => 'x', 'serveur' => 'x', 'port' => 993, 'identifiant' => 'x', 'mot_de_passe' => 'secret de '.self::NOM]);

        $this->assertSame(
            ['Adresses mail (sauf les comptes d’essai)' => 1, 'Comptes utilisateurs' => 1],
            app(RemiseANeuf::class)->chercher(['zephyrin']),
        );
    }

    public function test_les_rendez_vous_des_essais_restent_dans_google_sans_revenir(): void
    {
        config(['agenda.google.client_id' => 'id', 'agenda.google.client_secret' => 'secret']);
        app(PlacesAgenda::class)->relier('dirigeant@cabinet.test', 'jeton', null);
        Evenement::factory()->createQuietly(['google_event_id' => 'evt-1', 'synchronise_at' => now()]);
        $element = fn (string $id, string $titre, string $cree, array $plus = []): array => $plus + [
            'id' => $id, 'summary' => $titre, 'status' => 'confirmed', 'created' => $cree,
            'start' => ['dateTime' => now()->addDay()->toRfc3339String()], 'end' => ['dateTime' => now()->addDay()->addHour()->toRfc3339String()],
        ];
        $deDonalde = ['extendedProperties' => ['private' => ['donald' => '1']]];
        Http::swap(new Factory);
        Http::fake([
            '*/events*' => Http::response(['items' => [
                $element('evt-1', 'Rendez-vous de '.self::NOM, now()->subDay()->toRfc3339String(), $deDonalde),
                $element('evt-2', 'Banque', now()->subDay()->toRfc3339String()),
                $element('evt-3', 'Après la remise', now()->addMinute()->toRfc3339String(), $deDonalde),
            ]]),
            '*' => Http::response(['access_token' => 'x', 'id' => 'dirigeant@cabinet.test']),
        ]);

        app(RemiseANeuf::class)->executer();
        app(LectureGoogle::class)->lire();

        $this->assertSame(['Après la remise', 'Banque'], Evenement::query()->orderBy('titre')->pluck('titre')->all());
        Http::assertNotSent(fn (Request $r): bool => $r->method() === 'DELETE');
    }

    public function test_un_arret_en_cours_de_route_ne_laisse_rien_relire_a_donalde(): void
    {
        AuditLog::noter('evenement.cree', details: ['titre' => self::NOM], acteur: 'donalde');
        $this->app->bind(FinancesDatabaseSeeder::class, fn () => throw new \LogicException('détail interne'));

        $this->artisan('donalde:remise-a-neuf', ['--confirmer' => 'VIDER'])
            ->expectsOutputToContain('Relancez la même opération')->doesntExpectOutputToContain('détail interne')->assertFailed();

        $this->assertSame([], app(BilanAgenda::class)->executer([])['actions_de_donalde']);
        $this->assertFalse($this->app->isDownForMaintenance());
    }

    public function test_les_travaux_des_agents_partent_aussi_chez_anthropic_et_un_echec_se_dit(): void
    {
        $travail = Travail::factory()->create(['session_id' => 'session-1']);
        $travail->fichiers()->create(['sens' => 'entree', 'nom' => 'a.pdf', 'chemin' => 'x', 'fichier_distant' => 'file-1']);
        $this->mock(MoteurAgent::class)->shouldReceive('oublier')->once()->with('session-1', ['file-1'])->andThrow(new \RuntimeException('refus'));

        $restes = app(RemiseANeuf::class)->executer()['restes'];

        $this->assertStringContainsString('Anthropic', $restes[0]);
        $this->assertDatabaseCount('travaux', 0);
    }

    public function test_la_boite_principale_se_choisit_et_se_signale(): void
    {
        config(['courriels.imap.identifiant' => self::ESSAI, 'courriels.imap.mot_de_passe' => 'x']);
        $remise = app(RemiseANeuf::class);

        $this->assertSame([self::ESSAI], $remise->adresses()->all());
        $this->assertStringContainsString(self::ESSAI, $remise->apercu()['avertissements'][0]);
    }

    public function test_sans_document_de_base_rien_n_est_efface(): void
    {
        Tache::factory()->create();
        config(['administration.memoire_base.fichier' => 'docs/absent.md']);

        $this->artisan('donalde:remise-a-neuf', ['--confirmer' => 'VIDER'])->expectsOutputToContain('absent ou vide')->assertFailed();
        $this->assertDatabaseCount('taches', 1);
        $this->assertFalse($this->app->isDownForMaintenance());
    }

    public function test_l_ecran_est_reserve_au_super_administrateur(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::Proprietaire]))
            ->get(route('admin.maintenance.index'))->assertNotFound();
    }

    public function test_a_l_ecran_il_faut_le_mot_et_la_sauvegarde(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['role' => Role::SuperAdmin])->save();
        $secret = $admin->preparerDoubleAuth();
        $admin->confirmerDoubleAuth(Totp::code($secret, Totp::pasCourant()));
        $client = $this->actingAs($admin)->withSession([ExigerConfirmationRecente::CLE => time()]);
        $this->relierLesComptes();
        Tache::factory()->create(['titre' => 'Tâche de '.self::NOM]);
        $gardee = MemoireEntree::query()->create(['categorie_id' => DB::table('memoire_categories')->insertGetId(['nom' => 'Clients', 'slug' => 'clients']), 'identifiant' => 'MEM-1', 'titre' => 'À garder', 'contenu' => 'Note']);

        $client->get(route('admin.maintenance.index'))->assertOk()->assertSee(self::ESSAI)->assertSee('Discussions, réflexions et groupes');

        $envoi = ['essais' => [self::ESSAI, self::AUTRE_ESSAI], 'noms' => self::NOM, 'garder_memoire' => '1'];
        $client->post(route('admin.maintenance.vider'), $envoi + ['confirmation' => 'VIDER'])->assertSessionHasErrors('sauvegarde');
        $client->post(route('admin.maintenance.vider'), $envoi + ['confirmation' => 'vider', 'sauvegarde' => '1'])->assertSessionHasErrors('confirmation');
        $client->post(route('admin.maintenance.vider'), ['essais' => ['inconnue@cabinet.test'], 'confirmation' => 'VIDER', 'sauvegarde' => '1'])->assertSessionHasErrors('essais.0');
        $this->assertDatabaseCount('taches', 1);

        $client->post(route('admin.maintenance.vider'), $envoi + ['confirmation' => 'VIDER', 'sauvegarde' => '1'])
            ->assertRedirect(route('admin.maintenance.index'))->assertSessionHas('succes');
        $this->assertDatabaseCount('taches', 0);
        $this->assertModelExists($gardee);
        $client->get(route('admin.maintenance.index'))->assertOk()->assertSee('Contrôle après l’effacement')->assertSee('Journal d’audit : ')->assertDontSee(self::ESSAI);
    }
}
