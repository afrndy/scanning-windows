<?php

namespace Tests\Concerns;

trait BuildsScanPayload
{
    /**
     * A payload shaped like WinScan.ps1 output for a healthy PC.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    protected function healthyPayload(array $overrides = []): array
    {
        return array_replace([
            'session_id' => '00000000-0000-0000-0000-000000000000',
            'hostname' => 'pc-fin-01',
            'ip_address' => '10.10.1.25',
            'os_caption' => 'Microsoft Windows 11 Pro',
            'uptime_hours' => 20.5,
            'fast_startup_enabled' => false,
            'cpu_load_pct' => 12.3,
            'used_ram_pct' => 55.1,
            'free_ram_gb' => 7.1,
            'total_ram_gb' => 15.8,
            'c_drive_free_pct' => 48.2,
            'c_drive_free_gb' => 114.7,
            'logical_disks' => [
                ['DeviceID' => 'C:', 'VolumeName' => 'OS', 'FileSystem' => 'NTFS', 'SizeGB' => 237.9, 'FreeGB' => 114.7, 'FreePct' => 48.2],
            ],
            'physical_disks' => [
                ['FriendlyName' => 'Samsung SSD 980', 'MediaType' => 'SSD', 'HealthStatus' => 'Healthy', 'OperationalStatus' => 'OK', 'SizeGB' => 238.5],
            ],
            'top_processes' => [
                ['Name' => 'chrome', 'Id' => 4120, 'RamMB' => 410.2, 'CpuSec' => 95.4, 'Responding' => true],
                ['Name' => 'OUTLOOK', 'Id' => 7788, 'RamMB' => 380.0, 'CpuSec' => 40.0, 'Responding' => true],
            ],
            'hung_apps' => [],
            'stopped_auto_services' => [],
            'recent_errors' => [],
        ], $overrides);
    }

    /**
     * @return array<string, mixed>
     */
    protected function event(string $provider, int $id, string $log = 'Application', int $level = 2, ?string $app = null): array
    {
        return [
            'ProviderName' => $provider,
            'Id' => $id,
            'Level' => $level,
            'LevelDisplayName' => $level === 1 ? 'Critical' : 'Error',
            'LogName' => $log,
            'TimeCreated' => now()->subHours(3)->toIso8601String(),
            'Message' => "{$provider} event {$id}",
            'app_name' => $app,
        ];
    }
}
