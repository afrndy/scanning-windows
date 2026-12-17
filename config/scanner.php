<?php

return [

    // Base URL the PowerShell launcher uses to reach this server. Leave empty to
    // use the host the user opened the page with.
    'public_url' => env('SCANNER_PUBLIC_URL'),

    'session_ttl_minutes' => (int) env('SCANNER_SESSION_TTL', 30),

    // AllSigned for production (WinScan.ps1 must be signed and the certificate
    // trusted on the client). Use Bypass only while testing an unsigned script.
    'execution_policy' => env('SCANNER_EXECUTION_POLICY', 'AllSigned'),

    'script_path' => resource_path('scripts/WinScan.ps1'),

    // Installer files uploaded in /admin/installers. The disk must not be public:
    // files are only served through a signed, expiring link inside the launcher.
    'installers' => [
        'disk' => env('INSTALLER_DISK', 'local'),
        'max_upload_mb' => (int) env('INSTALLER_MAX_UPLOAD_MB', 4096),
        'link_ttl_hours' => (int) env('INSTALLER_LINK_TTL', 24),
    ],

    // Used by `php artisan admin:bootstrap` (run on container start) when no user exists.
    // An empty password makes the command generate one and print it once.
    'initial_admin' => [
        'username' => env('ADMIN_USERNAME', 'admin'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    'thresholds' => [
        'cpu_warning_pct' => 75,
        'cpu_problem_pct' => 90,
        'ram_warning_pct' => 80,
        'ram_problem_pct' => 90,
        'c_free_warning_pct' => 20,
        'c_free_problem_pct' => 10,
        'c_free_problem_gb' => 5,
        'other_disk_free_warning_pct' => 10,
        'uptime_warning_hours' => 72,
        'uptime_problem_hours' => 336,
        'process_ram_warning_mb' => 2048,
        'process_cpu_warning_sec' => 3600,
        'repeated_hang_count' => 3,
        'event_error_warning_count' => 20,
    ],

    // Auto-start services that are normally stopped (trigger start / updater).
    // Wildcards (*) allowed, matched case-insensitively.
    'ignored_stopped_services' => [
        'AppXSvc', 'BITS', 'CDPSvc', 'clr_optimization_*', 'DoSvc', 'edgeupdate*',
        'gpsvc', 'gupdate*', 'GoogleUpdater*', 'Intel(R) TPM Provisioning Service', 'MapsBroker',
        'MicrosoftEdgeElevationService', 'RemoteRegistry', 'ShellHWDetection', 'sppsvc',
        'StateRepository', 'tiledatamodelsvc', 'TrustedInstaller', 'UsoSvc', 'WbioSrvc',
        'wuauserv',
    ],

    // Windows-managed processes whose memory use is not something a user can act on.
    'ignored_processes' => ['Memory Compression', 'System', 'Registry', 'Idle', 'MsMpEng'],

    // Stopped auto services that break basic office work.
    'critical_services' => [
        'Dhcp', 'Dnscache', 'EventLog', 'LanmanWorkstation', 'mpssvc',
        'Spooler', 'WinDefend', 'Winmgmt', 'NlaSvc', 'netprofm',
    ],

    'disk_event_providers' => ['disk', 'Ntfs', 'volmgr', 'storahci', 'stornvme', 'iaStorA', 'iaStorAC'],

    'hang_event_providers' => ['Application Hang'],

    'crash_event_providers' => ['Application Error', 'Windows Error Reporting'],

];
