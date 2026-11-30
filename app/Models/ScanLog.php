<?php

namespace App\Models;

use App\Enums\HealthStatus;
use Database\Factories\ScanLogFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'computer_id', 'scan_session_id', 'hostname', 'ip_address', 'os_caption', 'status',
    'uptime_hours', 'cpu_load_pct', 'used_ram_pct', 'free_ram_gb', 'total_ram_gb',
    'c_drive_free_pct', 'c_drive_free_gb', 'problems', 'warnings', 'recommendations',
    'payload', 'scanned_at',
])]
class ScanLog extends Model
{
    /** @use HasFactory<ScanLogFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'status' => HealthStatus::class,
            'uptime_hours' => 'float',
            'cpu_load_pct' => 'float',
            'used_ram_pct' => 'float',
            'free_ram_gb' => 'float',
            'total_ram_gb' => 'float',
            'c_drive_free_pct' => 'float',
            'c_drive_free_gb' => 'float',
            'problems' => 'array',
            'warnings' => 'array',
            'recommendations' => 'array',
            'payload' => 'array',
            'scanned_at' => 'datetime',
        ];
    }

    public function computer(): BelongsTo
    {
        return $this->belongsTo(Computer::class);
    }

    public function scanSession(): BelongsTo
    {
        return $this->belongsTo(ScanSession::class);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function payloadList(string $key): array
    {
        return array_values($this->payload[$key] ?? []);
    }
}
