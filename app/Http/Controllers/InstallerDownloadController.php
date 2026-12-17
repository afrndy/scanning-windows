<?php

namespace App\Http\Controllers;

use App\Enums\InstallerType;
use App\Models\Installer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InstallerDownloadController extends Controller
{
    /**
     * A .cmd launcher that asks for admin rights, downloads the installer through a
     * signed, expiring link, checks its SHA-256 and runs it silently. The installer
     * itself is never public: the launcher's link is the only way to fetch it.
     */
    public function launcher(Request $request, Installer $installer): Response
    {
        abort_unless($installer->is_public || Auth::check(), 404);

        $baseUrl = rtrim(config('scanner.public_url') ?: $request->root(), '/');

        // Pasted into a batch file, so only allow characters that are inert in cmd.exe and PowerShell.
        abort_unless(preg_match('#^https?://[A-Za-z0-9.\-:\[\]]+(/[A-Za-z0-9._~/-]*)?$#', $baseUrl) === 1, 400, 'Alamat server tidak valid.');

        $fileUrl = $baseUrl.URL::temporarySignedRoute(
            'installers.file',
            now()->addHours(config('scanner.installers.link_ttl_hours')),
            $installer,
            absolute: false,
        );

        return response(implode("\r\n", $this->launcherLines($installer, $fileUrl))."\r\n", 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="Install-'.$installer->slug.'.cmd"',
            'Cache-Control' => 'no-store',
        ]);
    }

    public function file(Installer $installer): StreamedResponse
    {
        abort_unless(Installer::disk()->exists($installer->file_path), 404);

        return Installer::disk()->download($installer->file_path, $installer->file_name, [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * @return list<string>
     */
    private function launcherLines(Installer $installer, string $fileUrl): array
    {
        $powershell = 'powershell.exe -NoProfile -NonInteractive -Command "$ErrorActionPreference = \'Stop\'; $ProgressPreference = \'SilentlyContinue\'; ';
        $arguments = $installer->effectiveArguments();
        $argumentSuffix = $arguments === '' ? '' : ' '.$arguments;

        $lines = [
            '@echo off',
            'setlocal',
            'title Instalasi '.$installer->name,
            'set "WS_SELF=%~f0"',
            'net session >nul 2>&1',
            'if not errorlevel 1 goto elevated',
            'echo Meminta hak administrator ...',
            $powershell.'try { Start-Process -FilePath $env:WS_SELF -Verb RunAs } catch { exit 1 }"',
            'if errorlevel 1 goto denied',
            'exit /b 0',
            ':denied',
            'echo Hak administrator ditolak. Instalasi dibatalkan.',
            'pause',
            'exit /b 1',
            ':elevated',
            'set "WS_DIR=%TEMP%\\WinScanInstall-'.$installer->slug.'-%RANDOM%"',
            'set "WS_FILE=%WS_DIR%\\'.$installer->file_name.'"',
            'echo Mengunduh '.$installer->file_name.' ('.$installer->humanFileSize().') dari server ...',
            $powershell.'[Net.ServicePointManager]::SecurityProtocol = [Net.ServicePointManager]::SecurityProtocol -bor [Net.SecurityProtocolType]::Tls12; '
                .'New-Item -ItemType Directory -Force -Path $env:WS_DIR | Out-Null; '
                .'Invoke-WebRequest -UseBasicParsing -Uri \''.$fileUrl.'\' -OutFile $env:WS_FILE; '
                .'if ((Get-FileHash -Algorithm SHA256 -LiteralPath $env:WS_FILE).Hash -ne \''.strtoupper($installer->sha256).'\') { Write-Host \'File rusak: hash SHA-256 tidak cocok.\'; exit 1 }"',
            'if errorlevel 1 goto failed',
        ];

        if ($installer->type === InstallerType::Zip) {
            array_push(
                $lines,
                'echo Mengekstrak paket ...',
                $powershell.'Expand-Archive -LiteralPath $env:WS_FILE -DestinationPath (Join-Path $env:WS_DIR \'pkg\') -Force"',
                'if errorlevel 1 goto failed',
                'set "WS_TARGET=%WS_DIR%\\pkg\\'.$installer->entry_file.'"',
                'if not exist "%WS_TARGET%" echo File '.$installer->entry_file.' tidak ada di dalam zip.',
                'if not exist "%WS_TARGET%" goto failed',
            );
        } else {
            $lines[] = 'set "WS_TARGET=%WS_FILE%"';
        }

        array_push(
            $lines,
            'for %%I in ("%WS_TARGET%") do cd /d "%%~dpI"',
            'echo Menginstal '.$installer->name.'. Jangan tutup jendela ini ...',
            $installer->runsMsi()
                ? 'start "" /wait msiexec.exe /i "%WS_TARGET%"'.$argumentSuffix
                : 'start "" /wait "%WS_TARGET%"'.$argumentSuffix,
            'set "WS_CODE=%errorlevel%"',
            'if "%WS_CODE%"=="0" goto done',
            'if "%WS_CODE%"=="3010" goto reboot',
            'if "%WS_CODE%"=="1641" goto reboot',
            'echo Installer berhenti dengan kode %WS_CODE%.',
            'goto failed',
            ':done',
            'call :cleanup',
            'echo.',
            'echo Instalasi '.$installer->name.' selesai.',
            'pause',
            'exit /b 0',
            ':reboot',
            'call :cleanup',
            'echo.',
            'echo Instalasi '.$installer->name.' selesai. Restart PC agar perubahan berlaku.',
            'pause',
            'exit /b 0',
            ':failed',
            'call :cleanup',
            'echo.',
            'echo Instalasi gagal. Kirim tangkapan layar jendela ini ke tim IT.',
            'pause',
            'exit /b 1',
            ':cleanup',
            'cd /d "%TEMP%"',
            'rd /s /q "%WS_DIR%" >nul 2>&1',
            'exit /b 0',
        );

        return $lines;
    }
}
