<?php

namespace App\Models;

use App\Enums\HealthStatus;
use Database\Factories\ComputerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['hostname', 'ip_address', 'os_caption', 'status', 'problem_count', 'warning_count', 'last_scanned_at'])]
class Computer extends Model
{
    /** @use HasFactory<ComputerFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => HealthStatus::class,
            'last_scanned_at' => 'datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'hostname';
    }

    public function scopeOrderedBySeverity(Builder $query): void
    {
        $query->orderByRaw("case status when 'problem' then 0 when 'warning' then 1 else 2 end")
            ->orderByDesc('last_scanned_at');
    }

    public function scanLogs(): HasMany
    {
        return $this->hasMany(ScanLog::class);
    }

    public function latestScanLog(): HasOne
    {
        return $this->hasOne(ScanLog::class)->latestOfMany('scanned_at');
    }
}
