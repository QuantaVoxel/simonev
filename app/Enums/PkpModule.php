<?php

declare(strict_types=1);

namespace App\Enums;

enum PkpModule: string
{
    case Siblast = 'siblast';
    case Autodebit = 'autodebit';
    case Rehab = 'rehab';

    public function label(): string
    {
        return match ($this) {
            self::Siblast => 'SiBlast-WE',
            self::Autodebit => 'AutoDebit',
            self::Rehab => 'REHAB',
        };
    }

    public function fullLabel(): string
    {
        return match ($this) {
            self::Siblast => 'SiBlast-WE (Alihsegment)',
            self::Autodebit => 'SiBlast-AutoDebit',
            self::Rehab => 'SiBlast-REHAB',
        };
    }

    public function emailSubjectPrefix(): string
    {
        return match ($this) {
            self::Siblast => 'Pemberitahuan Tunggakan Iuran PBPU - ',
            self::Autodebit => 'Informasi Layanan Auto Debit Iuran BPJS Kesehatan - ',
            self::Rehab => 'Informasi Keringanan Cicilan Program REHAB BPJS Kesehatan - ',
        };
    }

    public static function tryFromInput(?string $value): ?self
    {
        if ($value === null) {
            return null;
        }

        return self::tryFrom(strtolower(trim($value)));
    }

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(
            static fn (self $case): string => $case->value,
            self::cases()
        );
    }
}
