<?php

namespace Tests\Feature;

use App\Http\Controllers\HomeController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AndroidDownloadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Storage isolado: nunca toca no APK real da máquina
        $this->useTempStorage();
        mkdir(dirname(HomeController::androidApkPath()), 0775, true);
    }

    public function test_home_hides_button_and_download_404_without_apk(): void
    {
        $this->get('/')->assertOk()->assertDontSee('Baixar app Android');
        $this->get('/download/android')->assertNotFound();
    }

    public function test_home_shows_button_and_serves_apk_when_present(): void
    {
        file_put_contents(HomeController::androidApkPath(), 'fake-apk');

        $this->get('/')->assertOk()->assertSee('Baixar app Android')->assertSee('download/android');

        $response = $this->get('/download/android');
        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/vnd.android.package-archive');
        $this->assertStringContainsString('prestacao-de-contas.apk', (string) $response->headers->get('Content-Disposition'));
    }
}
