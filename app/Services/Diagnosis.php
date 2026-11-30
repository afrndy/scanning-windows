<?php

namespace App\Services;

use App\Enums\HealthStatus;

final class Diagnosis
{
    /** @var list<string> */
    private array $problems = [];

    /** @var list<string> */
    private array $warnings = [];

    /** @var list<string> */
    private array $recommendations = [];

    public function problem(string $message, ?string $recommendation = null): void
    {
        $this->problems[] = $message;
        $this->recommend($recommendation);
    }

    public function warning(string $message, ?string $recommendation = null): void
    {
        $this->warnings[] = $message;
        $this->recommend($recommendation);
    }

    public function recommend(?string $recommendation): void
    {
        if ($recommendation !== null && ! in_array($recommendation, $this->recommendations, true)) {
            $this->recommendations[] = $recommendation;
        }
    }

    public function status(): HealthStatus
    {
        return match (true) {
            $this->problems !== [] => HealthStatus::Problem,
            $this->warnings !== [] => HealthStatus::Warning,
            default => HealthStatus::Ok,
        };
    }

    /** @return list<string> */
    public function problems(): array
    {
        return $this->problems;
    }

    /** @return list<string> */
    public function warnings(): array
    {
        return $this->warnings;
    }

    /** @return list<string> */
    public function recommendations(): array
    {
        return $this->recommendations;
    }
}
