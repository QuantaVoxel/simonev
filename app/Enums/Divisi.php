<?php

declare(strict_types=1);

namespace App\Enums;

use App\Core\Config;

enum Divisi: string
{
    case Admin = 'admin';
    case Pkp = 'pkp';
    case Kepesertaan = 'kepesertaan';
    case Yanfaskes = 'yanfaskes';

    public function label(): string
    {
        $configured = Config::get('divisions.' . $this->value . '.label');
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        return match ($this) {
            self::Admin => 'Administrator',
            self::Pkp => 'PKP (SiBlast)',
            self::Kepesertaan => 'Kepesertaan (PDTT)',
            self::Yanfaskes => 'Yanfaskes (Rekredensialing)',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::Pkp => 'PKP',
            self::Kepesertaan => 'Kepesertaan',
            self::Yanfaskes => 'Yanfaskes',
        };
    }

    public function homeUrl(): string
    {
        $configured = Config::get('divisions.' . $this->value . '.home');
        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        return match ($this) {
            self::Admin => '/admin/portal',
            self::Pkp => '/pkp',
            self::Kepesertaan => '/kepesertaan',
            self::Yanfaskes => '/yanfaskes',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Admin => 'Kelola pengguna, pengaturan & backup database',
            self::Pkp => 'SiBlast: pesan & penagihan peserta',
            self::Kepesertaan => 'Rekonsiliasi PDTT & master badan usaha',
            self::Yanfaskes => 'Rekredensialing FKTP, FKRTL & Penunjang',
        };
    }

    public static function tryFromInput(?string $value): ?self
    {
        if ($value === null) {
            return null;
        }

        return self::tryFrom(strtolower(trim($value)));
    }
}
