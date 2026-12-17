<?php

namespace App\Models;

use App\Enums\InstallerType;
use Database\Factories\InstallerFactory;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

#[Fillable(['name', 'slug', 'version', 'description', 'type', 'file_path', 'file_name', 'file_size', 'sha256', 'entry_file', 'arguments', 'is_public'])]
class Installer extends Model
{
    /** @use HasFactory<InstallerFactory> */
    use HasFactory;

    public const DEFAULT_MSI_ARGUMENTS = '/qn /norestart';

    protected function casts(): array
    {
        return [
            'type' => InstallerType::class,
            'file_size' => 'integer',
            'is_public' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function scopePublic(Builder $query): void
    {
        $query->where('is_public', true);
    }

    /**
     * The file that is started after download: the upload itself, or a file inside the extracted zip.
     */
    public function runsMsi(): bool
    {
        return $this->type === InstallerType::Msi
            || ($this->type === InstallerType::Zip && str_ends_with(strtolower((string) $this->entry_file), '.msi'));
    }

    public function effectiveArguments(): string
    {
        return $this->arguments ?? ($this->runsMsi() ? self::DEFAULT_MSI_ARGUMENTS : '');
    }

    /**
     * Not Number::fileSize(): that needs the intl extension, which the Docker image does not have.
     */
    public function humanFileSize(): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $size = (float) $this->file_size;
        $unit = 0;

        while ($size >= 1024 && $unit < count($units) - 1) {
            $size /= 1024;
            $unit++;
        }

        return ($unit === 0 ? (string) (int) $size : number_format($size, 1)).' '.$units[$unit];
    }

    public static function disk(): Filesystem
    {
        return Storage::disk(config('scanner.installers.disk'));
    }
}
