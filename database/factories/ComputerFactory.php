<?php

namespace Database\Factories;

use App\Enums\HealthStatus;
use App\Models\Computer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Computer>
 */
class ComputerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'hostname' => 'PC-'.strtoupper(fake()->unique()->bothify('???-###')),
            'ip_address' => fake()->localIpv4(),
            'os_caption' => 'Microsoft Windows 11 Pro',
            'status' => HealthStatus::Ok,
            'problem_count' => 0,
            'warning_count' => 0,
            'last_scanned_at' => now(),
        ];
    }
}
