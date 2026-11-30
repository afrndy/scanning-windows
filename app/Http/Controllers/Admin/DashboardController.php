<?php

namespace App\Http\Controllers\Admin;

use App\Enums\HealthStatus;
use App\Http\Controllers\Controller;
use App\Models\Computer;
use App\Models\ScanLog;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DashboardController extends Controller
{
    private const TREND_DAYS = 14;

    public function index(): View
    {
        if (! Auth::check()) {
            return view('admin.login');
        }

        $computers = Computer::with('latestScanLog')->orderedBySeverity()->get();

        $statusCounts = collect(HealthStatus::cases())
            ->mapWithKeys(fn (HealthStatus $status) => [$status->value => $computers->where('status', $status)->count()]);

        return view('admin.dashboard', [
            'computers' => $computers,
            'statusCounts' => $statusCounts,
            'donut' => [
                'labels' => collect(HealthStatus::cases())->map->label()->all(),
                'series' => $statusCounts->values()->all(),
            ],
            'scansLast24h' => ScanLog::where('scanned_at', '>=', now()->subDay())->count(),
            'trend' => $this->scanTrend(),
        ]);
    }

    public function show(Request $request, Computer $computer): View
    {
        $scan = $request->filled('scan')
            ? $computer->scanLogs()->findOrFail($request->integer('scan'))
            : $computer->latestScanLog()->firstOrFail();

        $history = $computer->scanLogs()
            ->latest('scanned_at')
            ->latest('id')
            ->limit(30)
            ->get(['id', 'status', 'cpu_load_pct', 'used_ram_pct', 'c_drive_free_pct', 'uptime_hours', 'problems', 'warnings', 'scanned_at']);

        $chronological = $history->reverse()->values();

        return view('admin.computer', [
            'computer' => $computer,
            'scan' => $scan,
            'history' => $history,
            'trend' => [
                'categories' => $chronological->map(fn (ScanLog $log) => $log->scanned_at->format('d M H:i')),
                'series' => [
                    ['name' => 'CPU %', 'data' => $chronological->pluck('cpu_load_pct')],
                    ['name' => 'RAM %', 'data' => $chronological->pluck('used_ram_pct')],
                    ['name' => 'C: kosong %', 'data' => $chronological->pluck('c_drive_free_pct')],
                ],
            ],
        ]);
    }

    /**
     * @return array{categories: list<string>, series: list<array{name: string, data: list<int>}>}
     */
    private function scanTrend(): array
    {
        $start = now()->subDays(self::TREND_DAYS - 1)->startOfDay();

        $logs = ScanLog::where('scanned_at', '>=', $start)->get(['status', 'scanned_at']);

        $days = collect(range(0, self::TREND_DAYS - 1))->map(fn (int $offset) => $start->copy()->addDays($offset));

        $series = collect(HealthStatus::cases())->map(fn (HealthStatus $status) => [
            'name' => $status->label(),
            'data' => $days->map(fn (Carbon $day) => $logs
                ->where('status', $status)
                ->filter(fn (ScanLog $log) => $log->scanned_at->isSameDay($day))
                ->count())->all(),
        ]);

        return [
            'categories' => $days->map(fn (Carbon $day) => $day->format('d M'))->all(),
            'series' => $series->all(),
        ];
    }
}
