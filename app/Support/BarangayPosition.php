<?php

namespace App\Support;

use App\Models\Position;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;

final class BarangayPosition
{
    public const PUNONG_BARANGAY = 'punong_barangay';

    public const BARANGAY_SECRETARY = 'barangay_secretary';

    public const LUPON_MEMBER = 'lupon_member';

    public const BARANGAY_TANOD = 'barangay_tanod';

    public const KAGAWAD_PEACE_ORDER = 'kagawad_peace_order';

    /**
     * Ordered list of canonical system positions and their display titles.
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
    public static function values(bool $activeOnly = true): array
    {
        return array_keys(self::options($activeOnly));
    }

    /**
     * @return array<string, string>
     */
    public static function options(bool $activeOnly = true): array
    {
        try {
            if (Schema::hasTable('positions')) {
                $query = Position::query()->ordered();
                if ($activeOnly) {
                    $query->active();
                }
                $rows = $query->pluck('label', 'key')->all();
                if ($rows !== []) {
                    return $rows;
                }
            }
        } catch (\Throwable) {
        }

        return self::LABELS;
    }

    public static function label(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            if (Schema::hasTable('positions')) {
                $dbLabel = Position::query()->where('key', $value)->value('label');
                if (is_string($dbLabel) && $dbLabel !== '') {
                    return $dbLabel;
                }
            }
        } catch (\Throwable) {
        }

        return self::LABELS[$value] ?? ucwords(str_replace('_', ' ', $value));
    }

    public static function isValid(?string $value, bool $activeOnly = true): bool
    {
        return $value !== null && array_key_exists($value, self::options($activeOnly));
    }

    public static function validationRule(): mixed
    {
        try {
            if (Schema::hasTable('positions') && Position::query()->exists()) {
                return Rule::exists('positions', 'key')->where('is_active', true);
            }
        } catch (\Throwable) {
        }

        return Rule::in(self::values());
    }
}
