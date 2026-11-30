<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ScanSession;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ScriptController extends Controller
{
    private const EXECUTION_POLICIES = ['AllSigned', 'RemoteSigned', 'Bypass'];

    /**
     * The signed WinScan.ps1 is never modified per session (that would break its
     * Authenticode signature). The session-specific .cmd launcher downloads it and
     * passes the session ID and upload URL as parameters.
     */
    public function launcher(Request $request, ScanSession $scanSession): Response
    {
        abort_unless($scanSession->acceptsUpload(), 410, 'Sesi scan sudah dipakai atau kedaluwarsa.');

        $baseUrl = rtrim(config('scanner.public_url') ?: $request->root(), '/');

        // These values are pasted into a batch file, so only allow characters that are inert in cmd.exe and PowerShell.
        abort_unless(preg_match('#^https?://[A-Za-z0-9.\-:\[\]]+(/[A-Za-z0-9._~/-]*)?$#', $baseUrl) === 1, 400, 'Alamat server tidak valid.');

        $policy = config('scanner.execution_policy');
        abort_unless(in_array($policy, self::EXECUTION_POLICIES, true), 500, 'SCANNER_EXECUTION_POLICY tidak valid.');

        $scriptUrl = $baseUrl.route('scanner.script-file', absolute: false);
        $uploadUrl = $baseUrl.route('api.upload', absolute: false);
        $localFile = '%TEMP%\\WinScan-'.substr($scanSession->id, 0, 8).'.ps1';

        $lines = [
            '@echo off',
            'setlocal',
            'title Windows Health Scanner',
            'set "WINSCAN_PS1='.$localFile.'"',
            'echo Mengunduh WinScan.ps1 dari server ...',
            'powershell.exe -NoProfile -NonInteractive -Command "[Net.ServicePointManager]::SecurityProtocol = [Net.ServicePointManager]::SecurityProtocol -bor [Net.SecurityProtocolType]::Tls12; Invoke-WebRequest -UseBasicParsing -Uri \''.$scriptUrl.'\' -OutFile $env:WINSCAN_PS1"',
            'if errorlevel 1 goto failed',
            'powershell.exe -NoProfile -ExecutionPolicy '.$policy.' -File "%WINSCAN_PS1%" -SessionId '.$scanSession->id.' -UploadUrl "'.$uploadUrl.'"',
            'if errorlevel 1 goto failed',
            'del "%WINSCAN_PS1%" >nul 2>&1',
            'echo.',
            'echo Scan selesai. Kembali ke browser untuk melihat hasil diagnosis.',
            'pause',
            'exit /b 0',
            ':failed',
            'del "%WINSCAN_PS1%" >nul 2>&1',
            'echo.',
            'echo Scan gagal. Kirim tangkapan layar jendela ini ke tim IT.',
            'pause',
            'exit /b 1',
        ];

        return response(implode("\r\n", $lines)."\r\n", 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="WinScan-'.substr($scanSession->id, 0, 8).'.cmd"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function file(): BinaryFileResponse
    {
        return response()->download(config('scanner.script_path'), 'WinScan.ps1', [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'no-store',
        ]);
    }
}
