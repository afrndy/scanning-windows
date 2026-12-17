<?php

namespace App\Http\Requests;

use App\Enums\InstallerType;
use App\Models\Installer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Name, entry file and arguments end up inside a .cmd batch file, so they are
 * limited to characters that cmd.exe treats as plain text (no & | < > ^ % !).
 */
class InstallerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'slug' => Str::slug((string) $this->input('name')),
            'entry_file' => $this->filled('entry_file') ? str_replace('/', '\\', trim((string) $this->input('entry_file'))) : null,
            'arguments' => $this->filled('arguments') ? trim((string) $this->input('arguments')) : null,
            'is_public' => $this->boolean('is_public'),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $installer = $this->installer();

        return [
            'name' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9 ._()+-]+$/', Rule::unique('installers')->ignore($installer)],
            'slug' => ['required', 'string', Rule::unique('installers')->ignore($installer)],
            'version' => ['nullable', 'string', 'max:40'],
            'description' => ['nullable', 'string', 'max:255'],
            'file' => [
                $installer ? 'nullable' : 'required',
                'file',
                'extensions:msi,exe,zip',
                'max:'.(config('scanner.installers.max_upload_mb') * 1024),
            ],
            'entry_file' => [
                Rule::requiredIf(fn () => $this->incomingType() === InstallerType::Zip),
                'nullable',
                'string',
                'max:200',
                'regex:/^[A-Za-z0-9 ._()\\\\-]+\.(exe|msi)$/i',
                'not_regex:/\.\./',
            ],
            'arguments' => [
                'nullable',
                'string',
                'max:500',
                'regex:/^[A-Za-z0-9 ._:\/\\\\=+,@{}()\'"-]+$/',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (substr_count((string) $value, '"') % 2 !== 0) {
                        $fail('Tanda kutip ganda (") pada argumen harus berpasangan.');
                    }
                },
            ],
            'is_public' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.regex' => 'Nama hanya boleh berisi huruf, angka, spasi, dan . _ ( ) + -',
            'slug.unique' => 'Nama ini terlalu mirip dengan aplikasi lain.',
            'file.extensions' => 'File harus berformat .msi, .exe, atau .zip.',
            'file.uploaded' => 'File gagal diterima server. Biasanya karena melebihi batas upload PHP (upload_max_filesize = '.ini_get('upload_max_filesize').').',
            'file.max' => 'File melebihi batas INSTALLER_MAX_UPLOAD_MB ('.config('scanner.installers.max_upload_mb').' MB).',
            'entry_file.required' => 'File .zip butuh nama file yang dijalankan, misalnya setup.exe.',
            'entry_file.regex' => 'File yang dijalankan harus .exe atau .msi, tanpa karakter khusus.',
            'entry_file.not_regex' => 'File yang dijalankan tidak boleh keluar dari folder zip.',
            'arguments.regex' => 'Argumen tidak boleh berisi & | < > ^ % ! atau baris baru.',
        ];
    }

    public function installer(): ?Installer
    {
        $installer = $this->route('installer');

        return $installer instanceof Installer ? $installer : null;
    }

    public function incomingType(): ?InstallerType
    {
        $file = $this->file('file');

        if ($file !== null) {
            return InstallerType::tryFrom(strtolower($file->getClientOriginalExtension()));
        }

        return $this->installer()?->type;
    }
}
