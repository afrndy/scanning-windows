<?php

namespace App\Http\Resources;

use App\Models\Computer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Computer */
class ComputerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'hostname' => $this->hostname,
            'ip_address' => $this->ip_address,
            'os_caption' => $this->os_caption,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'problem_count' => $this->problem_count,
            'warning_count' => $this->warning_count,
            'last_scanned_at' => $this->last_scanned_at->toIso8601String(),
            'latest_scan' => new ScanLogResource($this->whenLoaded('latestScanLog')),
        ];
    }
}
