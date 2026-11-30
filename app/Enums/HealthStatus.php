<?php

namespace App\Enums;

enum HealthStatus: string
{
    case Problem = 'problem';
    case Warning = 'warning';
    case Ok = 'ok';

    public function label(): string
    {
        return strtoupper($this->value);
    }

    public function color(): string
    {
        return match ($this) {
            self::Problem => 'danger',
            self::Warning => 'warning',
            self::Ok => 'success',
        };
    }
}
