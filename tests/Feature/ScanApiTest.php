<?php

namespace Tests\Feature;

use App\Enums\HealthStatus;
use App\Enums\ScanSessionStatus;
use App\Models\Computer;
use App\Models\ScanSession;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsScanPayload;
use Tests\TestCase;

class ScanApiTest extends TestCase
{
    use BuildsScanPayload, RefreshDatabase;

    public function test_session_can_be_created(): void
    {
        $response = $this->postJson('/api/session')->assertCreated();

        $id = $response->json('session_id');
        $response->assertJsonPath('status', 'pending')
            ->assertJsonPath('script_url', route('api.script', $id))
            ->assertJsonPath('status_url', route('api.status', $id));

        $this->assertDatabaseHas('scan_sessions', ['id' => $id, 'status' => 'pending']);
    }

    public function test_launcher_embeds_session_id_and_upload_url(): void
    {
        config(['scanner.execution_policy' => 'AllSigned']);
        $session = ScanSession::factory()->create();

        $response = $this->get("/api/script/{$session->id}")->assertOk();

        $content = $response->getContent();
        $this->assertStringContainsString("-SessionId {$session->id}", $content);
        $this->assertStringContainsString('-UploadUrl "'.route('api.upload').'"', $content);
        $this->assertStringContainsString("-Uri '".route('scanner.script-file')."'", $content);
        $this->assertStringContainsString('-ExecutionPolicy AllSigned', $content);
        $this->assertStringContainsString("\r\n", $content);
        $this->assertStringContainsString('attachment; filename="WinScan-'.substr($session->id, 0, 8).'.cmd"', $response->headers->get('Content-Disposition'));
    }

    public function test_launcher_is_refused_for_expired_session(): void
    {
        $session = ScanSession::factory()->expired()->create();

        $this->get("/api/script/{$session->id}")->assertGone();
    }

    public function test_signed_script_is_served_unchanged(): void
    {
        $response = $this->get('/downloads/WinScan.ps1')->assertOk();

        $this->assertSame(file_get_contents(resource_path('scripts/WinScan.ps1')), $response->streamedContent());
    }

    public function test_upload_stores_scan_and_completes_session(): void
    {
        $session = ScanSession::factory()->create();

        $this->postJson('/api/upload', $this->healthyPayload([
            'session_id' => $session->id,
            'hung_apps' => [['Name' => 'EXCEL', 'Id' => 5512, 'MainWindowTitle' => 'Book1', 'RamMB' => 900, 'CpuSec' => 12]],
        ]))
            ->assertCreated()
            ->assertJsonPath('hostname', 'PC-FIN-01')
            ->assertJsonPath('status', 'problem')
            ->assertJsonPath('problems', 1);

        $computer = Computer::firstWhere('hostname', 'PC-FIN-01');
        $this->assertSame(HealthStatus::Problem, $computer->status);
        $this->assertSame(1, $computer->problem_count);
        $this->assertDatabaseHas('scan_logs', ['computer_id' => $computer->id, 'scan_session_id' => $session->id, 'status' => 'problem']);
        $this->assertSame(ScanSessionStatus::Completed, $session->fresh()->status);
    }

    public function test_second_upload_updates_latest_status_and_keeps_history(): void
    {
        $first = ScanSession::factory()->create();
        $second = ScanSession::factory()->create();

        $this->postJson('/api/upload', $this->healthyPayload(['session_id' => $first->id, 'cpu_load_pct' => 99]))->assertCreated();
        $this->postJson('/api/upload', $this->healthyPayload(['session_id' => $second->id, 'ip_address' => '10.10.1.99']))->assertCreated();

        $computer = Computer::firstWhere('hostname', 'PC-FIN-01');
        $this->assertSame(HealthStatus::Ok, $computer->status);
        $this->assertSame('10.10.1.99', $computer->ip_address);
        $this->assertSame(2, $computer->scanLogs()->count());
    }

    public function test_upload_rejects_unknown_used_and_expired_sessions(): void
    {
        $this->postJson('/api/upload', $this->healthyPayload(['session_id' => '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d']))->assertNotFound();

        $used = ScanSession::factory()->completed()->create();
        $this->postJson('/api/upload', $this->healthyPayload(['session_id' => $used->id]))->assertConflict();

        $expired = ScanSession::factory()->expired()->create();
        $this->postJson('/api/upload', $this->healthyPayload(['session_id' => $expired->id]))->assertConflict();

        $this->assertDatabaseCount('scan_logs', 0);
    }

    public function test_upload_validates_payload(): void
    {
        $session = ScanSession::factory()->create();

        $this->postJson('/api/upload', $this->healthyPayload([
            'session_id' => $session->id,
            'hostname' => 'bad host<script>',
            'cpu_load_pct' => 140,
            'recent_errors' => [['ProviderName' => 'x', 'Id' => 1, 'Level' => 9, 'LogName' => 'Security']],
            'event_summary' => [['LogName' => 'System', 'Critical' => -1, 'Error' => 0, 'Warning' => 0]],
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['hostname', 'cpu_load_pct', 'recent_errors.0.Level', 'event_summary.0.Critical']);

        $this->assertSame(ScanSessionStatus::Pending, $session->fresh()->status);
    }

    public function test_status_reports_pending_completed_and_expired(): void
    {
        $session = ScanSession::factory()->create();

        $this->getJson("/api/status/{$session->id}")
            ->assertOk()
            ->assertJsonPath('status', 'pending')
            ->assertJsonPath('result', null);

        $this->postJson('/api/upload', $this->healthyPayload(['session_id' => $session->id]))->assertCreated();

        $this->getJson("/api/status/{$session->id}")
            ->assertOk()
            ->assertJsonPath('status', 'completed')
            ->assertJsonPath('result.hostname', 'PC-FIN-01')
            ->assertJsonPath('result.status', 'ok')
            ->assertJsonMissingPath('result.details');

        $expired = ScanSession::factory()->expired()->create();
        $this->getJson("/api/status/{$expired->id}")->assertJsonPath('status', 'expired');
    }
}
