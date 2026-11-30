<?php

namespace Database\Factories;

use App\Enums\ScanSessionStatus;
use App\Models\ScanSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScanSession>
 */
class ScanSessionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'status' => ScanSessionStatus::Pending,
            'requester_ip' => fake()->localIpv4(),
            'expires_at' => now()->addMinutes(30),
        ];
    }

    public function expired(): static
    {
        return $this->state(fn () => ['expires_at' => now()->subMinute()]);
    }

    public function completed(): static
    {
        return $this->state(fn () => ['status' => ScanSessionStatus::Completed, 'completed_at' => now()]);
    }
}
