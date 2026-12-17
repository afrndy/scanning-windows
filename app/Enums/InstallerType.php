<?php

namespace App\Enums;

enum InstallerType: string
{
    case Msi = 'msi';
    case Exe = 'exe';
    case Zip = 'zip';

    public static function fromFileName(string $fileName): self
    {
        return self::from(strtolower(pathinfo($fileName, PATHINFO_EXTENSION)));
    }

    public function label(): string
    {
        return strtoupper($this->value);
    }
}
