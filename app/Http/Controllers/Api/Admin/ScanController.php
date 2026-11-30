<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ComputerResource;
use App\Http\Resources\ScanLogResource;
use App\Models\Computer;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ScanController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        $computers = Computer::with('latestScanLog')->orderedBySeverity()->paginate(50);

        return ComputerResource::collection($computers);
    }

    public function history(Computer $computer): AnonymousResourceCollection
    {
        return ScanLogResource::collection(
            $computer->scanLogs()->latest('scanned_at')->latest('id')->paginate(20)
        );
    }
}
