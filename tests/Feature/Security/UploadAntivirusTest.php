<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\ScanUploadedFiles;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Process\InvokedProcess;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Lot F : chaque fichier téléversé est analysé par ClamAV (protocole clamd INSTREAM) avant tout traitement. */
final class UploadAntivirusTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    private ?InvokedProcess $clamd = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        config(['mail.default' => 'array', 'security.monitoring.alert_recipients' => ['securite@universite.test']]);
        $this->dir = sys_get_temp_dir().'/usk-av-'.bin2hex(random_bytes(4));
        File::makeDirectory($this->dir);
        Route::middleware('web')->post('/_test/depot', fn () => 'reçu')->name('test.upload');
    }

    protected function tearDown(): void
    {
        $this->clamd?->signal(SIGTERM);
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    /** Chaîne de test standard EICAR, assemblée à l'exécution (inoffensive, reconnue par tous les antivirus). */
    private static function eicar(): string
    {
        return 'X5O!P%@AP[4\\PZX54(P^)7CC)7}$'.'EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*';
    }

    /** Faux clamd : lit le flux INSTREAM et répond comme ClamAV. */
    private function startFakeClamd(): string
    {
        // USK_TEST_CLAMD_SOCKET=unix:///chemin/clamd.sock : même scénario contre un vrai ClamAV (signatures officielles).
        if ($real = getenv('USK_TEST_CLAMD_SOCKET')) {
            return $real;
        }
        $socket = $this->dir.'/clamd.sock';
        File::put($this->dir.'/clamd.php', <<<'PHP'
            <?php
            $server = stream_socket_server('unix://'.$argv[1], $errno, $error);
            while ($client = @stream_socket_accept($server, 30)) {
                $command = '';
                while (! str_ends_with($command, "\0")) { $command .= fread($client, 1); }
                $data = '';
                while (true) {
                    $length = unpack('N', stream_get_contents($client, 4))[1];
                    if ($length === 0) break;
                    $data .= stream_get_contents($client, $length);
                }
                fwrite($client, str_contains($data, 'EICAR-STANDARD-ANTIVIRUS-TEST-FILE') ? "stream: Eicar-Test-Signature FOUND\0" : "stream: OK\0");
                fclose($client);
            }
            PHP);
        $this->clamd = Process::start([PHP_BINARY, $this->dir.'/clamd.php', $socket]);
        for ($i = 0; $i < 50 && ! file_exists($socket); $i++) {
            usleep(100_000);
        }
        $this->assertFileExists($socket, 'faux clamd démarré');

        return 'unix://'.$socket;
    }

    private function upload(string $content, string $name = 'preuve.pdf'): TestResponse
    {
        return $this->actingAs(User::factory()->create())
            ->post('/_test/depot', ['document' => UploadedFile::fake()->createWithContent($name, $content)]);
    }

    public function test_a_clean_file_reaches_the_controller(): void
    {
        config(['security.antivirus.socket' => $this->startFakeClamd()]);

        $this->upload('%PDF-1.7 relevé de paiement')->assertOk()->assertSee('reçu');
    }

    public function test_an_infected_file_is_refused_recorded_and_alerted(): void
    {
        config(['security.antivirus.socket' => $this->startFakeClamd()]);

        $this->upload(self::eicar(), 'facture.pdf')->assertSessionHasErrors('document');

        $event = DB::table('security_events')->where('event', 'malware_blocked')->sole();
        $this->assertSame('Eicar-Test-Signature', json_decode($event->context, true)['signature']);
        $subjects = array_map(fn ($sent) => $sent->getOriginalMessage()->getSubject(), iterator_to_array(app('mailer')->getSymfonyTransport()->messages()));
        $this->assertContains('[Sécurité] Fichier malveillant bloqué', $subjects);
    }

    public function test_an_unreachable_antivirus_refuses_uploads_by_default(): void
    {
        config(['security.antivirus.socket' => 'unix://'.$this->dir.'/absent.sock']);

        $this->upload('%PDF-1.7')->assertSessionHasErrors('document');
        $this->assertTrue(DB::table('security_events')->where('event', 'antivirus_unavailable')->exists());

        config(['security.antivirus.fail_closed' => false]);
        $this->upload('%PDF-1.7')->assertOk();
    }

    public function test_without_configuration_uploads_are_unchanged(): void
    {
        config(['security.antivirus.socket' => '']);

        $this->upload(self::eicar())->assertOk();
    }

    public function test_every_real_upload_route_goes_through_the_antivirus(): void
    {
        $router = app(Router::class);
        $checked = 0;
        foreach (['dashboard.admin.enrollments.documents.review', 'dashboard.admin.finance.proofs.review', 'api.site.store'] as $name) {
            if ($route = Route::getRoutes()->getByName($name)) {
                $this->assertContains(ScanUploadedFiles::class, $router->gatherRouteMiddleware($route), $name);
                $checked++;
            }
        }
        foreach (Route::getRoutes() as $route) {
            $groups = $route->gatherMiddleware();
            if (array_intersect($groups, ['web', 'api']) !== []) {
                $this->assertContains(ScanUploadedFiles::class, $router->gatherRouteMiddleware($route), $route->uri());
                $checked++;
            }
        }
        $this->assertGreaterThan(100, $checked);
    }
}
