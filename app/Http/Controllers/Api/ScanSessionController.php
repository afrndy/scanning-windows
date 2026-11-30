<?php

namespace App\Http\Controllers\Api;

use App\Enums\ScanSessionStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\ScanLogResource;
use App\Models\ScanSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ScanSessionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $session = ScanSession::create([
            'status' => ScanSessionStatus::Pending,
            'requester_ip' => $request->ip(),
            'expires_at' => now()->addMinutes(config('scanner.session_ttl_minutes')),
        ]);

        return response()->json([
            'session_id' => $session->id,
            'status' => $session->status->value,
            'expires_at' => $session->expires_at->toIso8601String(),
            'script_url' => route('api.script', $session),
            'status_url' => route('api.status', $session),
        ], 201);
    }

    public function show(ScanSession $scanSession): JsonResponse
    {
        $status = $scanSession->currentStatus();

        return response()->json([
            'session_id' => $scanSession->id,
            'status' => $status->value,
            'expires_at' => $scanSession->expires_at->toIso8601String(),
            'result' => $status === ScanSessionStatus::Completed
                ? new ScanLogResource($scanSession->scanLog)
                : null,
        ]);
    }
}
