<?php

namespace Tests\Feature;

use App\Enums\InstallerType;
use App\Models\Installer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class InstallerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_guest_cannot_manage_installers(): void
    {
        $installer = Installer::factory()->create();

        $this->get('/admin/installers')->assertRedirect(route('admin'));
        $this->post('/admin/installers', ['name' => 'Chrome'])->assertRedirect(route('admin'));
        $this->delete("/admin/installers/{$installer->slug}")->assertRedirect(route('admin'));

        $this->assertModelExists($installer);
    }

    public function test_admin_uploads_installer_and_sees_it_listed(): void
    {
        $file = UploadedFile::fake()->createWithContent('GoogleChromeEnterprise64.msi', 'fake msi bytes');

        $this->actingAs(User::factory()->create())
            ->post('/admin/installers', [
                'name' => 'Google Chrome',
                'version' => '131.0',
                'file' => $file,
                'is_public' => '1',
            ])
            ->assertRedirect(route('admin.installers.index'))
            ->assertSessionHasNoErrors();

        $installer = Installer::sole();
        $this->assertSame('google-chrome', $installer->slug);
        $this->assertSame(InstallerType::Msi, $installer->type);
        $this->assertSame('googlechromeenterprise64.msi', $installer->file_name);
        $this->assertSame(hash('sha256', 'fake msi bytes'), $installer->sha256);
        $this->assertTrue($installer->is_public);
        $this->assertNull($installer->entry_file);
        Storage::disk('local')->assertExists($installer->file_path);

        $this->get('/admin/installers')->assertOk()->assertSee('Google Chrome')->assertSee('/qn /norestart');
    }

    public function test_form_sent_by_script_gets_json_redirect_or_errors(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->postJson('/admin/installers', [
                'name' => 'Zoom',
                'file' => UploadedFile::fake()->create('ZoomInstallerFull.msi', 10),
            ])
            ->assertOk()
            ->assertJsonPath('redirect', route('admin.installers.index'));

        $this->get('/admin/installers')->assertSee('Installer Zoom ditambahkan.');

        $this->actingAs($admin)
            ->postJson('/admin/installers', ['name' => 'Zoom'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'file']);
    }

    public function test_upload_rejects_unsafe_arguments_and_zip_without_entry_file(): void
    {
        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->post('/admin/installers', [
                'name' => 'UltraViewer',
                'file' => UploadedFile::fake()->create('UltraViewer_setup.exe', 10),
                'arguments' => '/VERYSILENT & del C:\\*',
            ])
            ->assertSessionHasErrors('arguments');

        $this->actingAs($admin)
            ->post('/admin/installers', [
                'name' => 'Office',
                'file' => UploadedFile::fake()->create('office.zip', 10),
            ])
            ->assertSessionHasErrors('entry_file');

        $this->actingAs($admin)
            ->post('/admin/installers', [
                'name' => 'Notes',
                'file' => UploadedFile::fake()->create('notes.txt', 10),
            ])
            ->assertSessionHasErrors('file');

        $this->assertDatabaseCount('installers', 0);
    }

    public function test_replacing_file_deletes_old_one_and_delete_removes_file(): void
    {
        $admin = User::factory()->create();
        $installer = Installer::factory()->create(['name' => 'Zoom', 'slug' => 'zoom']);
        Storage::disk('local')->put($installer->file_path, 'old');
        $oldPath = $installer->file_path;

        $this->actingAs($admin)
            ->put('/admin/installers/zoom', [
                'name' => 'Zoom',
                'file' => UploadedFile::fake()->createWithContent('ZoomInstallerFull.msi', 'new'),
            ])
            ->assertRedirect(route('admin.installers.index'))
            ->assertSessionHasNoErrors();

        $installer->refresh();
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($installer->file_path);
        $this->assertSame(hash('sha256', 'new'), $installer->sha256);

        $this->actingAs($admin)->delete('/admin/installers/zoom')->assertRedirect(route('admin.installers.index'));

        $this->assertModelMissing($installer);
        Storage::disk('local')->assertMissing($installer->file_path);
    }

    public function test_home_lists_only_public_installers(): void
    {
        Installer::factory()->public()->create(['name' => 'Google Chrome', 'slug' => 'google-chrome']);
        Installer::factory()->create(['name' => 'Cortex XDR', 'slug' => 'cortex-xdr']);

        $this->get('/')
            ->assertOk()
            ->assertSee('Google Chrome')
            ->assertSee(route('installers.launcher', 'google-chrome'), false)
            ->assertDontSee('Cortex XDR');
    }

    public function test_msi_launcher_downloads_signed_file_checks_hash_and_installs_silently(): void
    {
        $installer = Installer::factory()->public()->create(['name' => 'Google Chrome', 'slug' => 'google-chrome']);

        $response = $this->get('/install/google-chrome')->assertOk();

        $content = $response->getContent();
        $this->assertStringContainsString("\r\n", $content);
        $this->assertStringContainsString('-Verb RunAs', $content);
        $this->assertStringContainsString("-Uri '".url('/install/google-chrome/file').'?expires=', $content);
        $this->assertStringContainsString('&signature=', $content);
        $this->assertStringContainsString(strtoupper($installer->sha256), $content);
        $this->assertStringContainsString('start "" /wait msiexec.exe /i "%WS_TARGET%" /qn /norestart', $content);
        $this->assertStringContainsString('attachment; filename="Install-google-chrome.cmd"', $response->headers->get('Content-Disposition'));
    }

    public function test_launcher_uses_https_address_from_trusted_reverse_proxy(): void
    {
        Installer::factory()->public()->create(['slug' => 'google-chrome']);

        $content = $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.5'])
            ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'winscan.lpdb.id', 'X-Forwarded-Port' => '443'])
            ->get('/install/google-chrome')
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString("-Uri 'https://winscan.lpdb.id/install/google-chrome/file?expires=", $content);
    }

    public function test_launcher_ignores_forwarded_headers_from_lan_clients(): void
    {
        Installer::factory()->public()->create(['slug' => 'google-chrome']);

        $content = $this->withServerVariables(['REMOTE_ADDR' => '192.168.6.50'])
            ->withHeaders(['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'evil.example'])
            ->get('/install/google-chrome')
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('evil.example', $content);
        $this->assertStringContainsString("-Uri '".url('/install/google-chrome/file').'?expires=', $content);
    }

    public function test_zip_launcher_extracts_and_runs_entry_file(): void
    {
        Installer::factory()->public()->zip('Office\\setup.exe')->create(['name' => 'Office', 'slug' => 'office']);

        $content = $this->get('/install/office')->assertOk()->getContent();

        $this->assertStringContainsString('Expand-Archive', $content);
        $this->assertStringContainsString('set "WS_TARGET=%WS_DIR%\\pkg\\Office\\setup.exe"', $content);
        $this->assertStringContainsString('start "" /wait "%WS_TARGET%" /configure configuration.xml', $content);
    }

    public function test_bundle_launcher_installs_ticked_apps_with_one_admin_prompt(): void
    {
        Installer::factory()->public()->create(['name' => 'Zoom', 'slug' => 'zoom']);
        Installer::factory()->public()->exe('/VERYSILENT')->create(['name' => 'UltraViewer', 'slug' => 'ultraviewer']);
        Installer::factory()->public()->create(['name' => 'Chrome', 'slug' => 'chrome']);
        Installer::factory()->create(['name' => 'Cortex XDR', 'slug' => 'cortex-xdr']);

        $response = $this->get('/install-all?'.http_build_query(['apps' => ['zoom', 'ultraviewer', 'cortex-xdr']]))->assertOk();

        $content = $response->getContent();
        $this->assertSame(1, substr_count($content, '-Verb RunAs'));
        $this->assertStringContainsString('echo [1/2] UltraViewer', $content);
        $this->assertStringContainsString('echo [2/2] Zoom', $content);
        $this->assertStringContainsString('start "" /wait "%WS_TARGET%" /VERYSILENT', $content);
        $this->assertStringContainsString(':fail_2', $content);
        $this->assertStringNotContainsString('Chrome', $content);
        $this->assertStringNotContainsString('Cortex XDR', $content);
        $this->assertStringContainsString('attachment; filename="Install-2-aplikasi.cmd"', $response->headers->get('Content-Disposition'));

        $adminContent = $this->actingAs(User::factory()->create())
            ->get('/install-all?'.http_build_query(['apps' => ['cortex-xdr']]))
            ->assertOk()
            ->getContent();
        $this->assertStringContainsString('echo [1/1] Cortex XDR', $adminContent);
    }

    public function test_bundle_needs_at_least_one_visible_app(): void
    {
        Installer::factory()->create(['slug' => 'cortex-xdr']);

        $this->getJson('/install-all')->assertUnprocessable()->assertJsonValidationErrors('apps');
        $this->get('/install-all?apps[]=cortex-xdr')->assertNotFound();
    }

    public function test_private_installer_launcher_is_admin_only(): void
    {
        Installer::factory()->create(['slug' => 'cortex-xdr']);

        $this->get('/install/cortex-xdr')->assertNotFound();
        $this->actingAs(User::factory()->create())->get('/install/cortex-xdr')->assertOk();
    }

    public function test_installer_file_needs_valid_signature(): void
    {
        $installer = Installer::factory()->create(['slug' => 'zoom']);
        Storage::disk('local')->put($installer->file_path, 'zoom bytes');

        $this->get('/install/zoom/file')->assertForbidden();

        $signed = URL::temporarySignedRoute('installers.file', now()->addHour(), $installer, absolute: false);
        $response = $this->get($signed)->assertOk();
        $this->assertSame('zoom bytes', $response->streamedContent());

        $expired = URL::temporarySignedRoute('installers.file', now()->subMinute(), $installer, absolute: false);
        $this->get($expired)->assertForbidden();
    }
}
