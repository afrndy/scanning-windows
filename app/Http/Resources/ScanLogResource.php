<?php

namespace App\Http\Resources;

use App\Models\ScanLog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ScanLog */
class ScanLogResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'hostname' => $this->hostname,
            'ip_address' => $this->ip_address,
            'os_caption' => $this->os_caption,
            'status' => $this->status->value,
            'status_label' => $this->status->label(),
            'metrics' => [
                'uptime_hours' => $this->uptime_hours,
                'cpu_load_pct' => $this->cpu_load_pct,
                'used_ram_pct' => $this->used_ram_pct,
                'free_ram_gb' => $this->free_ram_gb,
                'total_ram_gb' => $this->total_ram_gb,
                'c_drive_free_pct' => $this->c_drive_free_pct,
                'c_drive_free_gb' => $this->c_drive_free_gb,
            ],
            'problems' => $this->problems,
            'warnings' => $this->warnings,
            'recommendations' => $this->recommendations,
            'details' => $this->when($request->routeIs('api.admin.*'), fn () => [
                'logical_disks' => $this->payloadList('logical_disks'),
                'physical_disks' => $this->payloadList('physical_disks'),
                'top_processes' => $this->payloadList('top_processes'),
                'hung_apps' => $this->payloadList('hung_apps'),
                'stopped_auto_services' => $this->payloadList('stopped_auto_services'),
                'recent_errors' => $this->payloadList('recent_errors'),
                'event_summary' => $this->payloadList('event_summary'),
                'event_skipped_logs' => $this->payloadList('event_skipped_logs'),
                'event_hours' => $this->payload['event_hours'] ?? null,
                'is_admin' => $this->payload['is_admin'] ?? null,
            ]),
            'scanned_at' => $this->scanned_at->toIso8601String(),
        ];
    }
}
