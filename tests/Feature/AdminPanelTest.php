<?php

namespace Tests\Feature;

use App\Enums\HealthStatus;
use App\Models\Computer;
use App\Models\ScanLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_sees_login_form_on_admin(): void
    {
        $this->get('/admin')
            ->assertOk()
            ->assertSee('Login Admin')
            ->assertSee(route('admin.login'), false)
            ->assertSee('Halaman Scan')
            ->assertDontSee('Daftar PC');
    }

    public function test_scan_page_links_to_admin_login(): void
    {
        $this->get('/')->assertOk()->assertSee('Login Admin')->assertSee(route('admin'), false);

        $this->actingAs(User::factory()->create())->get('/')->assertSee('Dashboard Admin');
    }

    public function test_guest_cannot_read_admin_data(): void
    {
        $computer = Computer::factory()->create();

        $this->getJson('/api/admin/scans')->assertUnauthorized();
        $this->getJson("/api/admin/scans/{$computer->hostname}/history")->assertUnauthorized();
        $this->get("/admin/computers/{$computer->hostname}")->assertRedirect(route('admin'));
    }

    public function test_admin_can_log_in_and_out(): void
    {
        $user = User::factory()->create(['password' => 'secret-password-123']);

        $this->post('/admin/login', ['username' => $user->username, 'password' => 'secret-password-123'])
            ->assertRedirect(route('admin'));
        $this->assertAuthenticatedAs($user);

        $this->post('/admin/logout')->assertRedirect(route('admin'));
        $this->assertGuest();
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = User::factory()->create(['password' => 'secret-password-123']);

        $this->from('/admin')
            ->post('/admin/login', ['username' => $user->username, 'password' => 'wrong'])
            ->assertRedirect('/admin')
            ->assertSessionHasErrors('username');
        $this->assertGuest();
    }

    public function test_dashboard_lists_computers_with_status_and_detail_link_without_diagnosis(): void
    {
        $problemLog = ScanLog::factory()->problem('Aplikasi EXCEL sedang hang.')->create();
        $problemLog->computer->update(['status' => HealthStatus::Problem, 'problem_count' => 1, 'ip_address' => '10.1.1.7']);
        ScanLog::factory()->create();

        $this->actingAs(User::factory()->create())
            ->get('/admin')
            ->assertOk()
            ->assertSee('Daftar PC')
            ->assertSee('Logout')
            ->assertSee(route('admin.logout'), false)
            ->assertSee($problemLog->computer->hostname)
            ->assertSee('10.1.1.7')
            ->assertSee('PROBLEM')
            ->assertSee('Detail')
            ->assertSee(route('admin.computers.show', $problemLog->computer), false)
            ->assertDontSee('Aplikasi EXCEL sedang hang.');
    }

    public function test_computer_detail_shows_metrics_lists_and_history(): void
    {
        $computer = Computer::factory()->create();
        $old = ScanLog::factory()->for($computer)->problem()->create(['scanned_at' => now()->subDay()]);
        ScanLog::factory()->for($computer)->create();

        $this->actingAs(User::factory()->create())
            ->get("/admin/computers/{$computer->hostname}")
            ->assertOk()
            ->assertSee($computer->hostname)
            ->assertSee('Hung Apps')
            ->assertSee('chrome')
            ->assertSee('NVMe SSD')
            ->assertDontSee('Lihat scan terbaru');

        $this->actingAs(User::factory()->create())
            ->get("/admin/computers/{$computer->hostname}?scan={$old->id}")
            ->assertOk()
            ->assertSee('Drive C: hampir penuh.')
            ->assertSee('Lihat scan terbaru');
    }

    public function test_bootstrap_creates_first_admin_with_generated_password(): void
    {
        config(['scanner.initial_admin' => ['username' => 'itadmin', 'password' => null]]);

        $this->artisan('admin:bootstrap')
            ->expectsOutputToContain('Admin awal dibuat, username: itadmin')
            ->expectsOutputToContain('Password awal:')
            ->assertExitCode(0);

        $this->assertDatabaseHas('users', ['username' => 'itadmin']);
    }

    public function test_bootstrap_uses_configured_password_and_skips_when_users_exist(): void
    {
        config(['scanner.initial_admin' => ['username' => 'itadmin', 'password' => 'configured-pass-123']]);

        $this->artisan('admin:bootstrap')->doesntExpectOutputToContain('Password awal:')->assertExitCode(0);
        $this->post('/admin/login', ['username' => 'itadmin', 'password' => 'configured-pass-123'])->assertRedirect(route('admin'));

        config(['scanner.initial_admin.username' => 'other']);
        $this->artisan('admin:bootstrap')->assertExitCode(0);

        $this->assertDatabaseCount('users', 1);
    }

    public function test_admin_commands_create_user_and_reset_password(): void
    {
        $this->artisan('admin:create', ['username' => 'itadmin'])
            ->expectsQuestion('Password (min. 12 karakter)', 'first-password-123')
            ->expectsOutput('Admin itadmin dibuat.')
            ->assertExitCode(0);

        $this->artisan('admin:create', ['username' => 'bad name'])
            ->expectsQuestion('Password (min. 12 karakter)', 'first-password-123')
            ->assertExitCode(1);

        $this->artisan('admin:password', ['username' => 'itadmin'])
            ->expectsQuestion('Password baru (min. 12 karakter)', 'second-password-123')
            ->expectsOutput('Password itadmin diganti.')
            ->assertExitCode(0);

        $this->post('/admin/login', ['username' => 'itadmin', 'password' => 'second-password-123'])->assertRedirect(route('admin'));
        $this->assertAuthenticated();
    }

    public function test_admin_api_returns_scans_and_history(): void
    {
        $computer = Computer::factory()->create(['status' => HealthStatus::Warning]);
        ScanLog::factory()->for($computer)->count(3)->create();

        $admin = User::factory()->create();

        $this->actingAs($admin)
            ->getJson('/api/admin/scans')
            ->assertOk()
            ->assertJsonPath('data.0.hostname', $computer->hostname)
            ->assertJsonPath('data.0.status_label', 'WARNING')
            ->assertJsonPath('data.0.latest_scan.details.top_processes.0.Name', 'chrome');

        $this->actingAs($admin)
            ->getJson("/api/admin/scans/{$computer->hostname}/history")
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.total', 3);
    }
}
