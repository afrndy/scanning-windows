<?php

namespace App\Http\Controllers;

use App\Models\Installer;
use App\Services\InstallerLauncher;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InstallerDownloadController extends Controller
{
    public function __construct(private InstallerLauncher $launcher) {}

    /**
     * Launcher for one installer. Private installers are only for a logged-in admin.
     */
    public function launcher(Request $request, Installer $installer): Response
    {
        abort_unless($installer->is_public || Auth::check(), 404);

        return $this->launcherResponse($request, collect([$installer]), 'Install-'.$installer->slug.'.cmd');
    }

    /**
     * One launcher (one UAC prompt) for every installer picked on the page, in the order shown there.
     */
    public function bundle(Request $request): Response
    {
        $validated = $request->validate([
            'apps' => ['required', 'array', 'max:50'],
            'apps.*' => ['string', 'max:60'],
        ], [
            'apps.required' => 'Pilih minimal satu aplikasi.',
        ]);

        $installers = Installer::query()
            ->whereIn('slug', $validated['apps'])
            ->when(! Auth::check(), fn ($query) => $query->public())
            ->orderBy('name')
            ->get();

        abort_if($installers->isEmpty(), 404);

        return $this->launcherResponse($request, $installers, 'Install-'.$installers->count().'-aplikasi.cmd');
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
     * @param  Collection<int, Installer>  $installers
     */
    private function launcherResponse(Request $request, Collection $installers, string $fileName): Response
    {
        $baseUrl = rtrim(config('scanner.public_url') ?: $request->root(), '/');

        // Pasted into a batch file, so only allow characters that are inert in cmd.exe and PowerShell.
        abort_unless(preg_match('#^https?://[A-Za-z0-9.\-:\[\]]+(/[A-Za-z0-9._~/-]*)?$#', $baseUrl) === 1, 400, 'Alamat server tidak valid.');

        return response($this->launcher->build($installers, $baseUrl), 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.$fileName.'"',
            'Cache-Control' => 'no-store',
        ]);
    }
}
