<?php

namespace App\Models;

use App\Enums\ScanSessionStatus;
use Database\Factories\ScanSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable(['status', 'requester_ip', 'expires_at', 'completed_at'])]
class ScanSession extends Model
{
    /** @use HasFactory<ScanSessionFactory> */
    use HasFactory, HasUuids, Prunable;

    protected function casts(): array
    {
        return [
            'status' => ScanSessionStatus::class,
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function scanLog(): HasOne
    {
        return $this->hasOne(ScanLog::class);
    }

    public function acceptsUpload(): bool
    {
        return $this->status === ScanSessionStatus::Pending && $this->expires_at->isFuture();
    }

    public function currentStatus(): ScanSessionStatus
    {
        if ($this->status === ScanSessionStatus::Pending && $this->expires_at->isPast()) {
            return ScanSessionStatus::Expired;
        }

        return $this->status;
    }

    public function prunable(): Builder
    {
        return static::where('status', ScanSessionStatus::Pending)
            ->where('expires_at', '<', now()->subDay());
    }
}
