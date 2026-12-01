<?php

namespace App\Support;

final class BarangayPosition
{
    public const PUNONG_BARANGAY = 'punong_barangay';

    public const BARANGAY_SECRETARY = 'barangay_secretary';

    public const LUPON_MEMBER = 'lupon_member';

    public const BARANGAY_TANOD = 'barangay_tanod';

    public const KAGAWAD_PEACE_ORDER = 'kagawad_peace_order';

    /**
     * Ordered list of allowed barangay positions and their display titles.
     *
     * @var array<string, string>
     */
    public const LABELS = [
        self::PUNONG_BARANGAY => 'Punong Barangay',
        self::BARANGAY_SECRETARY => 'Barangay Secretary',
        self::LUPON_MEMBER => 'Lupon Member',
        self::BARANGAY_TANOD => 'Barangay Tanod',
        self::KAGAWAD_PEACE_ORDER => 'Kagawad (Peace & Order)',
    ];

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_keys(self::LABELS);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return self::LABELS;
    }

    public static function label(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return self::LABELS[$value] ?? ucwords(str_replace('_', ' ', $value));
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null && array_key_exists($value, self::LABELS);
    }
}
