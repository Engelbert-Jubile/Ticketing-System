<?php

namespace App\Support;

class UserUnitOptions
{
    /** @var array<int,string> */
    private const UNITS = [
        'UNIT AKUNTANSI & PAJAK',
        'UNIT SDM & UMUM',
        'UNIT PENJUALAN',
        'UNIT LOGISTIK',
        'UNIT MANAJEMEN RISIKO',
        'UNIT SEKRETARIS PERUSAHAAN',
        'UNIT STRATEGI BISNIS',
        'UNIT HUBUNGAN PRINSIPAL',
        'UNIT KEUANGAN',
        'UNIT QUALITY ASSURANCE & BPM',
        'UNIT TRADING & INSTITUSI',
        'UNIT NEW PRINCIPAL',
        'DIREKTORAT OPERASIONAL',
        'UNIT TEKNOLOGI INFORMASI',
        'UNIT SPI',
        'DIREKTORAT KEUANGAN, MAN.RIS & SDM',
        'DIREKTORAT PENGEMBANGAN BISNIS',
        'UNIT LEGAL',
    ];

    /** @var array<int,string> */
    private const PLANTS = [
        'KFTD Bandung',
        'KFTD Bogor',
        'KFTD Jakarta 1',
        'KFTD Jakarta 2',
        'KFTD Makassar',
        'KFTD Medan',
        'KFTD Semarang',
        'KFTD Sidoarjo',
        'KFTD Tangerang',
        'KFTD Aceh',
        'KFTD Lampung',
        'KFTD Banjarmasin',
        'KFTD Batam',
        'KFTD Bekasi',
        'KFTD Denpasar',
        'KFTD Jayapura',
        'KFTD Malang',
        'KFTD Manado',
        'KFTD Mataram',
        'KFTD Padang',
        'KFTD Palembang',
        'KFTD Palu',
        'KFTD Pekanbaru',
        'KFTD Purwokerto',
        'KFTD Samarinda',
        'KFTD Surakarta',
        'KFTD Yogyakarta',
        'KFTD Ambon',
        'KFTD Balikpapan',
        'KFTD Bengkulu',
        'KFTD Cirebon',
        'KFTD Jambi',
        'KFTD Jember',
        'KFTD Kendari',
        'KFTD Kupang',
        'KFTD Madiun',
        'KFTD Palangkaraya',
        'KFTD Pangkal Pinang',
        'KFTD Pematang Siantar',
        'KFTD Pontianak',
        'KFTD Serang',
        'KFTD Sorong',
        'KFTD Tasikmalaya',
        'KFTD Ternate',
    ];

    /** @return array<int,string> */
    public static function values(): array
    {
        return self::UNITS;
    }

    /** @return array{unit: array<int,string>, plant: array<int,string>} */
    public static function groups(): array
    {
        return ['unit' => self::UNITS, 'plant' => self::PLANTS];
    }

    /** @return array<int,string> */
    public static function assignableValues(): array
    {
        return [...self::UNITS, ...self::PLANTS];
    }

    /** @return array<int,array{value:string,label:string}> */
    public static function options(): array
    {
        return self::formatOptions(self::assignableValues());
    }

    public static function groupedOptions(): array
    {
        return array_map(self::formatOptions(...), self::groups());
    }

    private static function formatOptions(array $values): array
    {
        return array_map(fn (string $label) => [
            'value' => $label,
            'label' => $label,
        ], $values);
    }

    public static function isValid(?string $unit): bool
    {
        if ($unit === null || $unit === '') {
            return false;
        }

        return in_array($unit, self::assignableValues(), true);
    }

    public static function isPlant(?string $unit): bool
    {
        return in_array($unit, self::PLANTS, true);
    }
}
