<?php

namespace Database\Factories;

use App\Enums\HealthStatus;
use App\Models\Computer;
use App\Models\ScanLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScanLog>
 */
class ScanLogFactory extends Factory
{
    public function definition(): array
    {
        return [
            'computer_id' => Computer::factory(),
            'hostname' => fn (array $attributes) => Computer::find($attributes['computer_id'])->hostname,
            'ip_address' => fake()->localIpv4(),
            'os_caption' => 'Microsoft Windows 11 Pro',
            'status' => HealthStatus::Ok,
            'uptime_hours' => fake()->randomFloat(1, 1, 60),
            'cpu_load_pct' => fake()->randomFloat(1, 2, 60),
            'used_ram_pct' => fake()->randomFloat(1, 30, 75),
            'free_ram_gb' => 4.2,
            'total_ram_gb' => 16,
            'c_drive_free_pct' => 45.5,
            'c_drive_free_gb' => 108.3,
            'problems' => [],
            'warnings' => [],
            'recommendations' => [],
            'payload' => [
                'logical_disks' => [['DeviceID' => 'C:', 'VolumeName' => 'OS', 'FileSystem' => 'NTFS', 'SizeGB' => 238, 'FreeGB' => 108.3, 'FreePct' => 45.5]],
                'physical_disks' => [['FriendlyName' => 'NVMe SSD', 'MediaType' => 'SSD', 'HealthStatus' => 'Healthy', 'OperationalStatus' => 'OK', 'SizeGB' => 238.5]],
                'top_processes' => [['Name' => 'chrome', 'Id' => 4120, 'RamMB' => 512.4, 'CpuSec' => 120.5, 'Responding' => true]],
                'hung_apps' => [],
                'stopped_auto_services' => [],
                'recent_errors' => [],
            ],
            'scanned_at' => now(),
        ];
    }

    public function problem(string $message = 'Drive C: hampir penuh.'): static
    {
        return $this->state(fn () => ['status' => HealthStatus::Problem, 'problems' => [$message]]);
    }
}
