<?php

namespace App\Services;

use App\Enums\InstallerType;
use App\Models\Installer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;

/**
 * Builds the .cmd launcher: one UAC prompt, then every installer in turn is
 * downloaded through a signed, expiring link, checked against its SHA-256 and
 * run silently. A failed installer does not stop the ones after it.
 *
 * Every value written here (name, slug, file name, entry file, arguments) is
 * limited by InstallerRequest to characters that cmd.exe treats as plain text.
 */
class InstallerLauncher
{
    private const POWERSHELL = 'powershell.exe -NoProfile -NonInteractive -Command "$ErrorActionPreference = \'Stop\'; $ProgressPreference = \'SilentlyContinue\'; ';

    /**
     * @param  Collection<int, Installer>  $installers
     */
    public function build(Collection $installers, string $baseUrl): string
    {
        $title = $installers->count() === 1 ? 'Instalasi '.$installers->first()->name : 'Instalasi '.$installers->count().' aplikasi';

        $lines = $this->header($title);

        foreach ($installers->values() as $index => $installer) {
            array_push($lines, ...$this->installerSection($installer, $index + 1, $installers->count(), $baseUrl));
        }

        array_push($lines, ...$this->footer());

        return implode("\r\n", $lines)."\r\n";
    }

    /**
     * @return list<string>
     */
    private function header(string $title): array
    {
        return [
            '@echo off',
            'setlocal',
            'title '.$title,
            'set "WS_SELF=%~f0"',
            'net session >nul 2>&1',
            'if not errorlevel 1 goto elevated',
            'echo Meminta hak administrator ...',
            self::POWERSHELL.'try { Start-Process -FilePath $env:WS_SELF -Verb RunAs } catch { exit 1 }"',
            'if errorlevel 1 goto denied',
            'exit /b 0',
            ':denied',
            'echo Hak administrator ditolak. Instalasi dibatalkan.',
            'pause',
            'exit /b 1',
            ':elevated',
            'echo '.$title,
            'set "WS_ROOT=%TEMP%\\WinScanInstall-%RANDOM%%RANDOM%"',
            'set "WS_OK=0"',
            'set "WS_FAIL=0"',
            'set "WS_REBOOT=0"',
            'set "WS_FAILED="',
        ];
    }

    /**
     * @return list<string>
     */
    private function installerSection(Installer $installer, int $number, int $total, string $baseUrl): array
    {
        $fileUrl = $baseUrl.URL::temporarySignedRoute(
            'installers.file',
            now()->addHours(config('scanner.installers.link_ttl_hours')),
            $installer,
            absolute: false,
        );

        $arguments = $installer->effectiveArguments();
        $argumentSuffix = $arguments === '' ? '' : ' '.$arguments;

        $lines = [
            'echo.',
            'echo ['.$number.'/'.$total.'] '.$installer->name,
            'set "WS_DIR=%WS_ROOT%\\'.$number.'"',
            'set "WS_FILE=%WS_DIR%\\'.$installer->file_name.'"',
            'echo Mengunduh '.$installer->file_name.' ('.$installer->humanFileSize().') dari server ...',
            self::POWERSHELL.'[Net.ServicePointManager]::SecurityProtocol = [Net.ServicePointManager]::SecurityProtocol -bor [Net.SecurityProtocolType]::Tls12; '
                .'New-Item -ItemType Directory -Force -Path $env:WS_DIR | Out-Null; '
                .'Invoke-WebRequest -UseBasicParsing -Uri \''.$fileUrl.'\' -OutFile $env:WS_FILE; '
                .'if ((Get-FileHash -Algorithm SHA256 -LiteralPath $env:WS_FILE).Hash -ne \''.strtoupper($installer->sha256).'\') { Write-Host \'File rusak: hash SHA-256 tidak cocok.\'; exit 1 }"',
            'if errorlevel 1 goto fail_'.$number,
        ];

        if ($installer->type === InstallerType::Zip) {
            array_push(
                $lines,
                'echo Mengekstrak paket ...',
                self::POWERSHELL.'Expand-Archive -LiteralPath $env:WS_FILE -DestinationPath (Join-Path $env:WS_DIR \'pkg\') -Force"',
                'if errorlevel 1 goto fail_'.$number,
                'set "WS_TARGET=%WS_DIR%\\pkg\\'.$installer->entry_file.'"',
                'if not exist "%WS_TARGET%" echo File '.$installer->entry_file.' tidak ada di dalam zip.',
                'if not exist "%WS_TARGET%" goto fail_'.$number,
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
            'if "%WS_CODE%"=="0" goto ok_'.$number,
            'if "%WS_CODE%"=="3010" goto reboot_'.$number,
            'if "%WS_CODE%"=="1641" goto reboot_'.$number,
            'echo Installer berhenti dengan kode %WS_CODE%.',
            ':fail_'.$number,
            'set /a WS_FAIL+=1',
            'set "WS_FAILED=%WS_FAILED% ['.$installer->name.']"',
            'echo GAGAL: '.$installer->name,
            'goto next_'.$number,
            ':reboot_'.$number,
            'set "WS_REBOOT=1"',
            ':ok_'.$number,
            'set /a WS_OK+=1',
            'echo Selesai: '.$installer->name,
            ':next_'.$number,
            'cd /d "%TEMP%"',
            'rd /s /q "%WS_DIR%" >nul 2>&1',
        );

        return $lines;
    }

    /**
     * @return list<string>
     */
    private function footer(): array
    {
        return [
            'rd /s /q "%WS_ROOT%" >nul 2>&1',
            'echo.',
            'echo ========================================',
            'echo Berhasil: %WS_OK%   Gagal: %WS_FAIL%',
            'if not "%WS_FAIL%"=="0" echo Gagal dipasang:%WS_FAILED%',
            'if not "%WS_FAIL%"=="0" echo Kirim tangkapan layar jendela ini ke tim IT.',
            'if "%WS_REBOOT%"=="1" echo Restart PC agar perubahan berlaku.',
            'echo ========================================',
            'pause',
            'if not "%WS_FAIL%"=="0" exit /b 1',
            'exit /b 0',
        ];
    }
}
