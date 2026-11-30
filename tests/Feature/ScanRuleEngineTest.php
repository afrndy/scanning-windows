<?php

namespace Tests\Feature;

use App\Enums\HealthStatus;
use App\Services\Diagnosis;
use App\Services\ScanRuleEngine;
use Tests\Concerns\BuildsScanPayload;
use Tests\TestCase;

class ScanRuleEngineTest extends TestCase
{
    use BuildsScanPayload;

    private function evaluate(array $overrides = []): Diagnosis
    {
        return app(ScanRuleEngine::class)->evaluate($this->healthyPayload($overrides));
    }

    public function test_healthy_pc_is_ok_without_findings(): void
    {
        $diagnosis = $this->evaluate();

        $this->assertSame(HealthStatus::Ok, $diagnosis->status());
        $this->assertSame([], $diagnosis->problems());
        $this->assertSame([], $diagnosis->warnings());
    }

    public function test_hung_gui_app_is_a_problem(): void
    {
        $diagnosis = $this->evaluate([
            'hung_apps' => [['Name' => 'EXCEL', 'Id' => 5512, 'MainWindowTitle' => 'Laporan.xlsx - Excel', 'RamMB' => 950.5, 'CpuSec' => 300]],
        ]);

        $this->assertSame(HealthStatus::Problem, $diagnosis->status());
        $this->assertStringContainsString('EXCEL', $diagnosis->problems()[0]);
        $this->assertStringContainsString('5512', $diagnosis->problems()[0]);
        $this->assertStringContainsString('End task', $diagnosis->recommendations()[0]);
    }

    public function test_repeated_application_hang_is_a_problem_and_single_hang_a_warning(): void
    {
        $events = [
            $this->event('Application Hang', 1002, app: 'EXCEL.EXE'),
            $this->event('Application Hang', 1002, app: 'EXCEL.EXE'),
            $this->event('Application Hang', 1002, app: 'EXCEL.EXE'),
            $this->event('Application Error', 1000, app: 'Teams.exe'),
        ];

        $diagnosis = $this->evaluate(['recent_errors' => $events]);

        $this->assertSame(HealthStatus::Problem, $diagnosis->status());
        $this->assertSame(['Aplikasi EXCEL.EXE hang berulang: 3 kali dalam 3 hari terakhir.'], $diagnosis->problems());
        $this->assertSame(['Aplikasi Teams.exe tercatat crash 1 kali dalam 3 hari terakhir.'], $diagnosis->warnings());
    }

    public function test_cpu_and_ram_thresholds(): void
    {
        $warning = $this->evaluate(['cpu_load_pct' => 80, 'used_ram_pct' => 85]);
        $problem = $this->evaluate(['cpu_load_pct' => 97, 'used_ram_pct' => 94]);

        $this->assertCount(2, $warning->warnings());
        $this->assertSame(HealthStatus::Warning, $warning->status());
        $this->assertCount(2, $problem->problems());
        $this->assertStringContainsString('97%', $problem->problems()[0]);
    }

    public function test_processes_with_the_same_name_are_summed(): void
    {
        $diagnosis = $this->evaluate(['top_processes' => [
            ['Name' => 'chrome', 'Id' => 1, 'RamMB' => 1200, 'CpuSec' => 10, 'Responding' => true],
            ['Name' => 'chrome', 'Id' => 2, 'RamMB' => 1100, 'CpuSec' => 10, 'Responding' => true],
        ]]);

        $this->assertSame(['Proses chrome (2 proses) memakai RAM besar: 2.300 MB.'], $diagnosis->warnings());
    }

    public function test_low_system_drive_and_unhealthy_disk_are_problems(): void
    {
        $diagnosis = $this->evaluate([
            'c_drive_free_pct' => 4.1,
            'c_drive_free_gb' => 9.8,
            'physical_disks' => [['FriendlyName' => 'WDC HDD', 'MediaType' => 'HDD', 'HealthStatus' => 'Warning', 'OperationalStatus' => 'Predictive Failure', 'SizeGB' => 500]],
            'recent_errors' => [$this->event('disk', 7, 'System')],
        ]);

        $problems = implode("\n", $diagnosis->problems());

        $this->assertStringContainsString('Drive C: hampir penuh', $problems);
        $this->assertStringContainsString('kesehatan Warning', $problems);
        $this->assertStringContainsString('Predictive Failure', $problems);
        $this->assertStringContainsString('error disk/file system', $problems);
    }

    public function test_long_uptime_with_fast_startup_recommends_restart(): void
    {
        $diagnosis = $this->evaluate(['uptime_hours' => 400, 'fast_startup_enabled' => true]);

        $this->assertSame(['PC belum restart penuh selama 16,7 hari.'], $diagnosis->problems());
        $this->assertStringContainsString('Fast Startup', implode(' ', $diagnosis->recommendations()));
    }

    public function test_stopped_services_respect_ignore_and_critical_lists(): void
    {
        $diagnosis = $this->evaluate(['stopped_auto_services' => [
            ['Name' => 'Spooler', 'DisplayName' => 'Print Spooler', 'StartMode' => 'Auto', 'State' => 'Stopped'],
            ['Name' => 'sppsvc', 'DisplayName' => 'Software Protection', 'StartMode' => 'Auto', 'State' => 'Stopped'],
            ['Name' => 'GoogleUpdaterService159.0.8140.0', 'DisplayName' => 'Google Updater Service', 'StartMode' => 'Auto', 'State' => 'Stopped'],
            ['Name' => 'VendorAgent', 'DisplayName' => 'Vendor Agent', 'StartMode' => 'Auto', 'State' => 'Stopped'],
        ]]);

        $this->assertCount(1, $diagnosis->problems());
        $this->assertStringContainsString('Print Spooler', $diagnosis->problems()[0]);
        $this->assertSame(['1 service Automatic berhenti: Vendor Agent.'], $diagnosis->warnings());
    }

    public function test_defender_detection_is_a_problem_counted_once_per_threat(): void
    {
        $log = 'Microsoft-Windows-Windows Defender/Operational';

        $diagnosis = $this->evaluate([
            'event_hours' => 168,
            'recent_errors' => [
                $this->event('Microsoft-Windows-Windows Defender', 1116, $log, 3),
                $this->event('Microsoft-Windows-Windows Defender', 1117, $log, 3),
                $this->event('Microsoft-Windows-Windows Defender', 1118, $log, 2),
            ],
        ]);

        $this->assertSame(
            ['Windows Defender mendeteksi malware 1 kali dalam 7 hari terakhir, 1 di antaranya gagal dibersihkan.'],
            $diagnosis->problems(),
        );
    }

    public function test_critical_in_service_log_is_only_a_recommendation(): void
    {
        $diagnosis = $this->evaluate([
            'recent_errors' => [$this->event('Microsoft-Windows-Diagnosis-Scheduled', 1, 'Microsoft-Windows-Diagnosis-Scheduled/Operational', 1)],
            'top_processes' => [['Name' => 'Memory Compression', 'Id' => 4, 'RamMB' => 2600, 'CpuSec' => null, 'Responding' => true]],
        ]);

        $this->assertSame(HealthStatus::Ok, $diagnosis->status());
        $this->assertStringContainsString('log layanan', $diagnosis->recommendations()[0]);
    }

    public function test_error_volume_ignores_noisy_service_logs(): void
    {
        $diagnosis = $this->evaluate([
            'recent_errors' => array_fill(0, 30, $this->event('Microsoft-Windows-DeviceSetupManager', 131, 'Microsoft-Windows-DeviceSetupManager/Admin')),
        ]);

        $this->assertSame([], $diagnosis->warnings());
    }

    public function test_critical_events_and_error_volume(): void
    {
        $errors = array_fill(0, 20, $this->event('Service Control Manager', 7000, 'System'));
        $errors[] = $this->event('Microsoft-Windows-Kernel-Power', 41, 'System', 1);

        $diagnosis = $this->evaluate(['recent_errors' => $errors]);

        $this->assertStringContainsString('1 event Critical', $diagnosis->problems()[0]);
        $this->assertStringContainsString('Kernel-Power 41', implode(' ', $diagnosis->recommendations()));
        $this->assertStringContainsString('20 event Error', $diagnosis->warnings()[0]);
    }
}
