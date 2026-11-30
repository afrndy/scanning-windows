<?php

namespace App\Services;

use Illuminate\Container\Attributes\Config;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ScanRuleEngine
{
    private const LEVEL_CRITICAL = 1;

    private const LEVEL_ERROR = 2;

    private const CORE_LOGS = ['System', 'Application'];

    private const DEFENDER_LOG = 'Microsoft-Windows-Windows Defender/Operational';

    // 1006/1116: malware detected (1015/1117 report the action on the same threat), 1118/1119: action failed.
    private const DEFENDER_DETECTION_IDS = [1006, 1116];

    private const DEFENDER_ACTION_FAILED_IDS = [1118, 1119];

    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(#[Config('scanner')] private array $config) {}

    /**
     * @param  array<string, mixed>  $payload  Validated WinScan.ps1 payload.
     */
    public function evaluate(array $payload): Diagnosis
    {
        $diagnosis = new Diagnosis;
        $events = collect($payload['recent_errors'] ?? []);
        $period = $this->period($payload['event_hours'] ?? 72);

        $this->checkHungApps($diagnosis, collect($payload['hung_apps'] ?? []));
        $this->checkApplicationEvents($diagnosis, $events, $period);
        $this->checkCpuAndRam($diagnosis, $payload);
        $this->checkProcesses($diagnosis, collect($payload['top_processes'] ?? []));
        $this->checkSystemDrive($diagnosis, $payload);
        $this->checkLogicalDisks($diagnosis, collect($payload['logical_disks'] ?? []));
        $this->checkPhysicalDisks($diagnosis, collect($payload['physical_disks'] ?? []));
        $this->checkDiskEvents($diagnosis, $events);
        $this->checkUptime($diagnosis, $payload);
        $this->checkServices($diagnosis, collect($payload['stopped_auto_services'] ?? []));
        $this->checkDefender($diagnosis, $events, $period);
        $this->checkEventLog($diagnosis, $events, $period);

        return $diagnosis;
    }

    private function threshold(string $key): int|float
    {
        return $this->config['thresholds'][$key];
    }

    private function checkHungApps(Diagnosis $diagnosis, Collection $hungApps): void
    {
        foreach ($hungApps as $app) {
            $title = filled($app['MainWindowTitle'] ?? null) ? " \"{$app['MainWindowTitle']}\"" : '';

            $diagnosis->problem(
                sprintf('Aplikasi %s%s (PID %d) sedang hang / tidak merespons, RAM %s MB.',
                    $app['Name'], $title, $app['Id'], $this->number($app['RamMB'] ?? 0)),
                "Simpan pekerjaan di aplikasi lain, lalu tutup {$app['Name']} lewat Task Manager (End task).",
            );
        }
    }

    private function checkApplicationEvents(Diagnosis $diagnosis, Collection $events, string $period): void
    {
        $repeated = $this->threshold('repeated_hang_count');
        $appEvents = $events->where('LogName', 'Application');

        $groups = [
            'hang' => $appEvents->filter(fn (array $e) => in_array($e['ProviderName'], $this->config['hang_event_providers'], true)),
            'crash' => $appEvents->filter(fn (array $e) => in_array($e['ProviderName'], $this->config['crash_event_providers'], true)),
        ];

        foreach ($groups as $kind => $kindEvents) {
            $word = $kind === 'hang' ? 'hang' : 'crash';

            foreach ($kindEvents->groupBy(fn (array $e) => $this->appName($e)) as $app => $appEventsOfKind) {
                $count = $appEventsOfKind->count();

                if ($count >= $repeated) {
                    $diagnosis->problem(
                        "Aplikasi {$app} {$word} berulang: {$count} kali dalam {$period}.",
                        "Perbarui atau instal ulang {$app}, nonaktifkan add-in/plugin yang tidak perlu, lalu laporkan ke IT bila tetap {$word}.",
                    );
                } else {
                    $diagnosis->warning("Aplikasi {$app} tercatat {$word} {$count} kali dalam {$period}.", "Pantau {$app}; bila {$word} lagi, perbarui aplikasinya.");
                }
            }
        }
    }

    private function checkCpuAndRam(Diagnosis $diagnosis, array $payload): void
    {
        $cpu = $payload['cpu_load_pct'] ?? null;

        if ($cpu !== null && $cpu >= $this->threshold('cpu_problem_pct')) {
            $diagnosis->problem("Beban CPU sangat tinggi: {$this->number($cpu)}%.", 'Cek proses dengan CPU tertinggi di Task Manager dan tutup yang tidak dipakai.');
        } elseif ($cpu !== null && $cpu >= $this->threshold('cpu_warning_pct')) {
            $diagnosis->warning("Beban CPU tinggi: {$this->number($cpu)}%.", 'Cek proses dengan CPU tertinggi di Task Manager dan tutup yang tidak dipakai.');
        }

        $ram = $payload['used_ram_pct'] ?? null;
        $ramText = sprintf('%s%% (sisa %s GB dari %s GB)', $this->number($ram ?? 0), $this->number($payload['free_ram_gb'] ?? 0), $this->number($payload['total_ram_gb'] ?? 0));
        $ramAdvice = 'Tutup aplikasi/tab browser yang tidak dipakai. Bila RAM sering penuh, ajukan penambahan RAM ke IT.';

        if ($ram !== null && $ram >= $this->threshold('ram_problem_pct')) {
            $diagnosis->problem("Pemakaian RAM sangat tinggi: {$ramText}.", $ramAdvice);
        } elseif ($ram !== null && $ram >= $this->threshold('ram_warning_pct')) {
            $diagnosis->warning("Pemakaian RAM tinggi: {$ramText}.", $ramAdvice);
        }
    }

    private function checkProcesses(Diagnosis $diagnosis, Collection $processes): void
    {
        // Browsers and Office spawn many processes with the same name, so judge them together.
        $relevant = $processes->reject(fn (array $p) => Str::is($this->config['ignored_processes'], $p['Name'], ignoreCase: true));

        foreach ($relevant->groupBy('Name') as $name => $group) {
            $ramMb = $group->sum('RamMB');
            $cpuSec = $group->sum(fn (array $p) => $p['CpuSec'] ?? 0);
            $label = $group->count() > 1 ? "{$name} ({$group->count()} proses)" : $name;

            if ($ramMb >= $this->threshold('process_ram_warning_mb')) {
                $diagnosis->warning(
                    "Proses {$label} memakai RAM besar: {$this->number($ramMb)} MB.",
                    "Restart {$name} bila terasa lambat (untuk browser: tutup tab yang tidak dipakai).",
                );
            }

            if ($cpuSec >= $this->threshold('process_cpu_warning_sec')) {
                $diagnosis->warning(
                    "Proses {$label} sudah memakai CPU {$this->number($cpuSec / 60)} menit sejak berjalan.",
                    "Restart {$name} bila PC terasa lambat atau kipas terus berbunyi.",
                );
            }
        }
    }

    private function checkSystemDrive(Diagnosis $diagnosis, array $payload): void
    {
        $pct = $payload['c_drive_free_pct'] ?? null;
        $gb = $payload['c_drive_free_gb'] ?? null;

        if ($pct === null || $gb === null) {
            return;
        }

        $message = "sisa ruang drive C: {$this->number($gb)} GB ({$this->number($pct)}%).";
        $advice = 'Jalankan Disk Cleanup / Storage Sense, kosongkan Recycle Bin, hapus file lama di Downloads, dan pindahkan data ke drive lain atau server.';

        if ($pct < $this->threshold('c_free_problem_pct') || $gb < $this->threshold('c_free_problem_gb')) {
            $diagnosis->problem("Drive C: hampir penuh, {$message}", $advice);
        } elseif ($pct < $this->threshold('c_free_warning_pct')) {
            $diagnosis->warning("Drive C: mulai menipis, {$message}", $advice);
        }
    }

    private function checkLogicalDisks(Diagnosis $diagnosis, Collection $disks): void
    {
        foreach ($disks as $disk) {
            $freePct = $disk['FreePct'] ?? null;

            if (strtoupper($disk['DeviceID']) === 'C:' || $freePct === null) {
                continue;
            }

            if ($freePct < $this->threshold('other_disk_free_warning_pct')) {
                $diagnosis->warning(
                    "Drive {$disk['DeviceID']} hampir penuh: sisa {$this->number($disk['FreeGB'] ?? 0)} GB ({$this->number($freePct)}%).",
                    "Rapikan file di drive {$disk['DeviceID']} atau pindahkan ke server.",
                );
            }
        }
    }

    private function checkPhysicalDisks(Diagnosis $diagnosis, Collection $disks): void
    {
        $advice = 'Backup data penting sekarang dan hubungi IT untuk pemeriksaan/penggantian disk.';

        foreach ($disks as $disk) {
            $health = $disk['HealthStatus'] ?? null;
            $operational = $disk['OperationalStatus'] ?? null;

            if ($health !== null && strcasecmp($health, 'Healthy') !== 0) {
                $diagnosis->problem("Disk fisik {$disk['FriendlyName']} berstatus kesehatan {$health}.", $advice);
            }

            if ($operational !== null && strcasecmp($operational, 'OK') !== 0) {
                $diagnosis->problem("Disk fisik {$disk['FriendlyName']} berstatus operasional {$operational}.", $advice);
            }
        }
    }

    private function checkDiskEvents(Diagnosis $diagnosis, Collection $events): void
    {
        $diskEvents = $events->filter(fn (array $e) => $e['LogName'] === 'System'
            && in_array($e['ProviderName'], $this->config['disk_event_providers'], true));

        if ($diskEvents->isEmpty()) {
            return;
        }

        $diagnosis->problem(
            "Ada {$diskEvents->count()} error disk/file system di System log ({$this->topProviders($diskEvents)}).",
            'Jalankan "chkdsk C: /scan" sebagai administrator dan cek SMART disk; backup data penting.',
        );
    }

    private function checkUptime(Diagnosis $diagnosis, array $payload): void
    {
        $hours = $payload['uptime_hours'] ?? null;

        if ($hours === null || $hours < $this->threshold('uptime_warning_hours')) {
            return;
        }

        $days = $this->number($hours / 24);
        $advice = 'Restart PC (Start > Power > Restart) minimal sekali seminggu agar update dan memori bersih.';

        if ($hours >= $this->threshold('uptime_problem_hours')) {
            $diagnosis->problem("PC belum restart penuh selama {$days} hari.", $advice);
        } else {
            $diagnosis->warning("PC belum restart penuh selama {$days} hari.", $advice);
        }

        if (($payload['fast_startup_enabled'] ?? false) === true) {
            $diagnosis->recommend('Fast Startup aktif: "Shut down" tidak me-reset Windows. Gunakan "Restart" untuk restart penuh.');
        }
    }

    private function checkServices(Diagnosis $diagnosis, Collection $services): void
    {
        $relevant = $services->reject(fn (array $s) => Str::is($this->config['ignored_stopped_services'], $s['Name'], ignoreCase: true));
        [$criticalStopped, $otherStopped] = $relevant->partition(fn (array $s) => Str::is($this->config['critical_services'], $s['Name'], ignoreCase: true));

        foreach ($criticalStopped as $service) {
            $diagnosis->problem(
                "Service penting {$service['DisplayName']} ({$service['Name']}) berhenti padahal diset Automatic.",
                "Start service {$service['Name']} lewat services.msc; bila gagal start, hubungi IT.",
            );
        }

        if ($otherStopped->isNotEmpty()) {
            $names = $otherStopped->take(5)->pluck('DisplayName')->implode(', ');
            $more = $otherStopped->count() > 5 ? ' dan lainnya' : '';

            $diagnosis->warning(
                "{$otherStopped->count()} service Automatic berhenti: {$names}{$more}.",
                'Cek service Automatic yang berhenti di services.msc; restart PC biasanya menyalakannya kembali.',
            );
        }
    }

    private function checkEventLog(Diagnosis $diagnosis, Collection $events, string $period): void
    {
        $handledProviders = array_merge(
            $this->config['hang_event_providers'],
            $this->config['crash_event_providers'],
            $this->config['disk_event_providers'],
        );

        [$critical, $otherCritical] = $events->where('Level', self::LEVEL_CRITICAL)
            ->partition(fn (array $e) => in_array($e['LogName'], self::CORE_LOGS, true));

        if ($otherCritical->isNotEmpty()) {
            $diagnosis->recommend("Ada {$otherCritical->count()} event Critical di log layanan ({$this->topProviders($otherCritical)}); biasanya tidak berbahaya, tinjau bila ada keluhan.");
        }

        if ($critical->isNotEmpty()) {
            $unexpectedShutdowns = $critical->where('ProviderName', 'Microsoft-Windows-Kernel-Power')->where('Id', 41)->count();

            $diagnosis->problem(
                "Ada {$critical->count()} event Critical dalam {$period} ({$this->topProviders($critical)}).",
                $unexpectedShutdowns > 0
                    ? "PC mati mendadak {$unexpectedShutdowns} kali (Kernel-Power 41): cek kabel daya/UPS, suhu, dan driver."
                    : 'Laporkan event Critical ke IT untuk dianalisis.',
            );
        }

        // Other logs (Applications and Services) are noisy by design; only System/Application errors count here.
        $errors = $events->where('Level', self::LEVEL_ERROR)
            ->whereIn('LogName', self::CORE_LOGS)
            ->reject(fn (array $e) => in_array($e['ProviderName'], $handledProviders, true));

        if ($errors->count() >= $this->threshold('event_error_warning_count')) {
            $diagnosis->warning(
                "Ada {$errors->count()} event Error di log System/Application dalam {$period} ({$this->topProviders($errors)}).",
                'Tinjau sumber error terbanyak di Event Viewer atau minta IT memeriksanya.',
            );
        } elseif ($errors->isNotEmpty()) {
            $diagnosis->recommend("Ada {$errors->count()} event Error ringan ({$this->topProviders($errors)}); tinjau bila muncul keluhan.");
        }
    }

    private function checkDefender(Diagnosis $diagnosis, Collection $events, string $period): void
    {
        $defender = $events->where('LogName', self::DEFENDER_LOG);
        $detected = $defender->whereIn('Id', self::DEFENDER_DETECTION_IDS)->count();
        $failed = $defender->whereIn('Id', self::DEFENDER_ACTION_FAILED_IDS)->count();

        if ($detected === 0 && $failed === 0) {
            return;
        }

        $diagnosis->problem(
            "Windows Defender mendeteksi malware {$detected} kali dalam {$period}"
                .($failed > 0 ? ", {$failed} di antaranya gagal dibersihkan." : '.'),
            'Putuskan PC dari jaringan bila ada aktivitas aneh, jalankan Full Scan di Windows Security, dan laporkan ke IT.',
        );
    }

    private function period(int $hours): string
    {
        return $hours % 24 === 0 ? ($hours / 24).' hari terakhir' : "{$hours} jam terakhir";
    }

    private function appName(array $event): string
    {
        return filled($event['app_name'] ?? null) ? $event['app_name'] : 'tidak dikenal';
    }

    private function topProviders(Collection $events, int $limit = 3): string
    {
        return $events->countBy('ProviderName')
            ->sortDesc()
            ->take($limit)
            ->map(fn (int $count, string $provider) => "{$provider}: {$count}")
            ->implode(', ');
    }

    private function number(int|float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, ',', '.'), '0'), ',');
    }
}
