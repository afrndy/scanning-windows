<?php

namespace Database\Factories;

use App\Enums\InstallerType;
use App\Models\Installer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Installer>
 */
class InstallerFactory extends Factory
{
    public function definition(): array
    {
        $name = 'App '.strtoupper(fake()->unique()->bothify('??##'));

        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'version' => '1.0',
            'description' => null,
            'type' => InstallerType::Msi,
            'file_path' => 'installers/'.Str::uuid().'.msi',
            'file_name' => 'setup.msi',
            'file_size' => 1024,
            'sha256' => hash('sha256', $name),
            'entry_file' => null,
            'arguments' => null,
            'is_public' => false,
        ];
    }

    public function public(): static
    {
        return $this->state(['is_public' => true]);
    }

    public function exe(string $arguments = '/S'): static
    {
        return $this->state([
            'type' => InstallerType::Exe,
            'file_path' => 'installers/'.Str::uuid().'.exe',
            'file_name' => 'setup.exe',
            'arguments' => $arguments,
        ]);
    }

    public function zip(string $entryFile = 'setup.exe', ?string $arguments = '/configure configuration.xml'): static
    {
        return $this->state([
            'type' => InstallerType::Zip,
            'file_path' => 'installers/'.Str::uuid().'.zip',
            'file_name' => 'office.zip',
            'entry_file' => $entryFile,
            'arguments' => $arguments,
        ]);
    }
}
