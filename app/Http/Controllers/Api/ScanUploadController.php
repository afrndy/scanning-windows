<?php

namespace App\Http\Controllers\Api;

use App\Enums\ScanSessionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreScanUploadRequest;
use App\Models\Computer;
use App\Models\ScanLog;
use App\Models\ScanSession;
use App\Services\ScanRuleEngine;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class ScanUploadController extends Controller
{
    public function __invoke(StoreScanUploadRequest $request, ScanRuleEngine $engine): JsonResponse
    {
        $payload = $request->validated();
        $diagnosis = $engine->evaluate($payload);
        $hostname = strtoupper($payload['hostname']);

        $scanLog = DB::transaction(function () use ($payload, $diagnosis, $hostname): ScanLog {
            $session = ScanSession::lockForUpdate()->find($payload['session_id']);

            abort_if($session === null, 404, 'Sesi scan tidak ditemukan.');
            abort_unless($session->acceptsUpload(), 409, 'Sesi scan sudah dipakai atau kedaluwarsa.');

            $now = now();

            $computer = Computer::updateOrCreate(['hostname' => $hostname], [
                'ip_address' => $payload['ip_address'] ?? null,
                'os_caption' => $payload['os_caption'] ?? null,
                'status' => $diagnosis->status(),
                'problem_count' => count($diagnosis->problems()),
                'warning_count' => count($diagnosis->warnings()),
                'last_scanned_at' => $now,
            ]);

            $scanLog = $computer->scanLogs()->create([
                'scan_session_id' => $session->id,
                'hostname' => $hostname,
                'ip_address' => $payload['ip_address'] ?? null,
                'os_caption' => $payload['os_caption'] ?? null,
                'status' => $diagnosis->status(),
                'uptime_hours' => $payload['uptime_hours'] ?? null,
                'cpu_load_pct' => $payload['cpu_load_pct'] ?? null,
                'used_ram_pct' => $payload['used_ram_pct'] ?? null,
                'free_ram_gb' => $payload['free_ram_gb'] ?? null,
                'total_ram_gb' => $payload['total_ram_gb'] ?? null,
                'c_drive_free_pct' => $payload['c_drive_free_pct'] ?? null,
                'c_drive_free_gb' => $payload['c_drive_free_gb'] ?? null,
                'problems' => $diagnosis->problems(),
                'warnings' => $diagnosis->warnings(),
                'recommendations' => $diagnosis->recommendations(),
                'payload' => $payload,
                'scanned_at' => $now,
            ]);

            $session->update([
                'status' => ScanSessionStatus::Completed,
                'completed_at' => $now,
            ]);

            return $scanLog;
        });

        return response()->json([
            'session_id' => $payload['session_id'],
            'hostname' => $hostname,
            'status' => $scanLog->status->value,
            'problems' => count($scanLog->problems),
            'warnings' => count($scanLog->warnings),
            'recommendations' => count($scanLog->recommendations),
        ], 201);
    }
}
