<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreScanUploadRequest extends FormRequest
{
    public function authorize(): bool
    {
        // The upload is authorised by a valid pending session_id, checked in the controller.
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $percent = ['nullable', 'numeric', 'between:0,100'];
        $positive = ['nullable', 'numeric', 'min:0'];
        $text = ['nullable', 'string', 'max:255'];

        return [
            'session_id' => ['required', 'uuid'],
            'hostname' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'],
            'ip_address' => ['nullable', 'ipv4'],
            'os_caption' => $text,
            'uptime_hours' => $positive,
            'fast_startup_enabled' => ['nullable', 'boolean'],
            'cpu_load_pct' => $percent,
            'used_ram_pct' => $percent,
            'free_ram_gb' => $positive,
            'total_ram_gb' => $positive,
            'c_drive_free_pct' => $percent,
            'c_drive_free_gb' => $positive,

            'logical_disks' => ['nullable', 'array', 'max:26'],
            'logical_disks.*.DeviceID' => ['required', 'string', 'max:8'],
            'logical_disks.*.VolumeName' => $text,
            'logical_disks.*.FileSystem' => ['nullable', 'string', 'max:16'],
            'logical_disks.*.SizeGB' => $positive,
            'logical_disks.*.FreeGB' => $positive,
            'logical_disks.*.FreePct' => $percent,

            'physical_disks' => ['nullable', 'array', 'max:32'],
            'physical_disks.*.FriendlyName' => ['required', 'string', 'max:255'],
            'physical_disks.*.MediaType' => ['nullable', 'string', 'max:32'],
            'physical_disks.*.HealthStatus' => ['nullable', 'string', 'max:32'],
            'physical_disks.*.OperationalStatus' => ['nullable', 'string', 'max:64'],
            'physical_disks.*.SizeGB' => $positive,

            'top_processes' => ['nullable', 'array', 'max:50'],
            'top_processes.*.Name' => ['required', 'string', 'max:255'],
            'top_processes.*.Id' => ['required', 'integer', 'min:0'],
            'top_processes.*.RamMB' => $positive,
            'top_processes.*.CpuSec' => $positive,
            'top_processes.*.Responding' => ['nullable', 'boolean'],

            'hung_apps' => ['nullable', 'array', 'max:50'],
            'hung_apps.*.Name' => ['required', 'string', 'max:255'],
            'hung_apps.*.Id' => ['required', 'integer', 'min:0'],
            'hung_apps.*.MainWindowTitle' => ['nullable', 'string', 'max:500'],
            'hung_apps.*.RamMB' => $positive,
            'hung_apps.*.CpuSec' => $positive,

            'stopped_auto_services' => ['nullable', 'array', 'max:300'],
            'stopped_auto_services.*.Name' => ['required', 'string', 'max:255'],
            'stopped_auto_services.*.DisplayName' => ['required', 'string', 'max:255'],
            'stopped_auto_services.*.StartMode' => ['nullable', 'string', 'max:32'],
            'stopped_auto_services.*.State' => ['nullable', 'string', 'max:32'],

            'is_admin' => ['nullable', 'boolean'],
            'event_hours' => ['nullable', 'integer', 'between:1,720'],

            'event_summary' => ['nullable', 'array', 'max:2000'],
            'event_summary.*.LogName' => ['required', 'string', 'max:255'],
            'event_summary.*.Critical' => ['required', 'integer', 'min:0'],
            'event_summary.*.Error' => ['required', 'integer', 'min:0'],
            'event_summary.*.Warning' => ['required', 'integer', 'min:0'],
            'event_summary.*.Capped' => ['nullable', 'boolean'],

            'event_skipped_logs' => ['nullable', 'array', 'max:2000'],
            'event_skipped_logs.*' => ['string', 'max:255'],

            'recent_errors' => ['nullable', 'array', 'max:1000'],
            'recent_errors.*.ProviderName' => ['required', 'string', 'max:255'],
            'recent_errors.*.Id' => ['required', 'integer', 'min:0'],
            'recent_errors.*.Level' => ['required', 'integer', 'between:0,5'],
            'recent_errors.*.LevelDisplayName' => ['nullable', 'string', 'max:64'],
            'recent_errors.*.LogName' => ['required', 'string', 'max:255'],
            'recent_errors.*.TimeCreated' => ['nullable', 'date'],
            'recent_errors.*.Message' => ['nullable', 'string', 'max:1000'],
            'recent_errors.*.app_name' => $text,
        ];
    }
}
