<?php

namespace App\Http\Controllers\Admin;

use App\Enums\InstallerType;
use App\Http\Controllers\Controller;
use App\Http\Requests\InstallerRequest;
use App\Models\Installer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\View\View;

class InstallerController extends Controller
{
    public function index(): View
    {
        return view('admin.installers.index', [
            'installers' => Installer::orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.installers.form', ['installer' => new Installer(['is_public' => false])]);
    }

    public function store(InstallerRequest $request): JsonResponse|RedirectResponse
    {
        $installer = new Installer($this->attributes($request));
        $installer->fill($this->storeFile($request->file('file')));
        $installer->entry_file = $installer->type === InstallerType::Zip ? $installer->entry_file : null;
        $installer->save();

        return $this->saved($request, "Installer {$installer->name} ditambahkan.");
    }

    public function edit(Installer $installer): View
    {
        return view('admin.installers.form', ['installer' => $installer]);
    }

    public function update(InstallerRequest $request, Installer $installer): JsonResponse|RedirectResponse
    {
        $oldPath = null;

        $installer->fill($this->attributes($request));

        if ($request->hasFile('file')) {
            $oldPath = $installer->file_path;
            $installer->fill($this->storeFile($request->file('file')));
        }

        $installer->entry_file = $installer->type === InstallerType::Zip ? $installer->entry_file : null;
        $installer->save();

        if ($oldPath !== null && $oldPath !== $installer->file_path) {
            Installer::disk()->delete($oldPath);
        }

        return $this->saved($request, "Installer {$installer->name} diperbarui.");
    }

    public function destroy(Installer $installer): RedirectResponse
    {
        $installer->delete();
        Installer::disk()->delete($installer->file_path);

        return redirect()->route('admin.installers.index')->with('status', "Installer {$installer->name} dihapus.");
    }

    /**
     * The form is sent with XMLHttpRequest (to show upload progress and error pop-ups), which wants JSON back.
     */
    private function saved(InstallerRequest $request, string $message): JsonResponse|RedirectResponse
    {
        $request->session()->flash('status', $message);

        if ($request->wantsJson()) {
            return response()->json(['message' => $message, 'redirect' => route('admin.installers.index')]);
        }

        return redirect()->route('admin.installers.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(InstallerRequest $request): array
    {
        return $request->safe()->only(['name', 'slug', 'version', 'description', 'entry_file', 'arguments', 'is_public']);
    }

    /**
     * @return array{type: InstallerType, file_path: string, file_name: string, file_size: int, sha256: string}
     */
    private function storeFile(UploadedFile $file): array
    {
        $type = InstallerType::fromFileName($file->getClientOriginalName());
        $baseName = Str::slug(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'setup';

        return [
            'type' => $type,
            'file_path' => Installer::disk()->putFileAs('installers', $file, Str::uuid().'.'.$type->value),
            'file_name' => Str::limit($baseName, 80, '').'.'.$type->value,
            'file_size' => $file->getSize(),
            'sha256' => hash_file('sha256', $file->getRealPath()),
        ];
    }
}
