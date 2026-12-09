<?php

namespace App\Logic\CombatLog;

class CombatLogVersion
{
    public const int CLASSIC            = 9;
    public const int CLASSIC_TBC_2_5_5  = 9_002_005_005;
    public const int CLASSIC_SOD_1_15_5 = 9_001_015_005; // Same version - yet there's changes compared to classic, zzzzzzzz
    public const int CLASSIC_SOD_1_15_6 = 9_001_015_006;
    public const int CLASSIC_SOD_1_15_7 = 9_001_015_007;
    public const int RETAIL_10_1_0      = 20_010_001_000;
    public const int RETAIL_11_0_2      = 21_011_000_002;
    public const int RETAIL_11_0_5      = 22_011_000_005;
    public const int RETAIL_11_0_7      = 22_011_000_007;
    public const int RETAIL_11_1_0      = 22_011_001_000;
    public const int RETAIL_11_1_7      = 22_011_001_007;
    public const int RETAIL_11_2_0      = 22_011_002_000;
    public const int RETAIL_12_0_1      = 22_012_000_001;
    public const int RETAIL_12_0_5      = 22_012_000_005;
    public const int RETAIL_12_0_7      = 22_012_000_007;
    public const int RETAIL_12_1_0      = 22_012_001_000;
    public const int RETAIL_12_1_5      = 22_012_001_005;
    public const int RETAIL_12_1_7      = 22_012_001_007;
    public const int RETAIL_12_2_0      = 22_012_002_000;

    public const array RETAIL_ALL = [
        self::RETAIL_10_1_0 => 2,
        self::RETAIL_11_0_2 => 3,
        self::RETAIL_11_0_5 => 4,
        self::RETAIL_11_0_7 => 7,
        self::RETAIL_11_1_0 => 8,
        self::RETAIL_11_1_7 => 10,
        self::RETAIL_11_2_0 => 11,
        self::RETAIL_12_0_1 => 12,
        self::RETAIL_12_0_5 => 14,
        self::RETAIL_12_0_7 => 15,
        self::RETAIL_12_1_0 => 16,
        self::RETAIL_12_1_5 => 17,
        self::RETAIL_12_1_7 => 18,
        self::RETAIL_12_2_0 => 19,
    ];

    public const array ALL = [
        self::CLASSIC            => 1,
        self::RETAIL_10_1_0      => 2,
        self::RETAIL_11_0_2      => 3,
        self::RETAIL_11_0_5      => 4,
        self::CLASSIC_SOD_1_15_5 => 5,
        self::CLASSIC_SOD_1_15_6 => 6,
        self::RETAIL_11_0_7      => 7,
        self::RETAIL_11_1_0      => 8,
        self::CLASSIC_SOD_1_15_7 => 9,
        self::RETAIL_11_1_7      => 10,
        self::RETAIL_11_2_0      => 11,
        self::RETAIL_12_0_1      => 12,
        self::CLASSIC_TBC_2_5_5  => 13,
        self::RETAIL_12_0_5      => 14,
        self::RETAIL_12_0_7      => 15,
        self::RETAIL_12_1_0      => 16,
        self::RETAIL_12_1_5      => 17,
        self::RETAIL_12_1_7      => 18,
        self::RETAIL_12_2_0      => 19,
    ];

    public static function getLatestRetail(): int
    {
        return array_key_last(self::RETAIL_ALL);
    }

    /**
     * A registered version has been verified against real logs.
     */
    public static function isRegistered(int $combatLogVersion): bool
    {
        return isset(self::ALL[$combatLogVersion]);
    }

    /**
     * A supported version resolves to a format in every builder: it is at or above the oldest version
     * its lineage can parse, registered or not.
     */
    public static function isSupported(int $combatLogVersion): bool
    {
        return $combatLogVersion >= CombatLogLineage::fromCombatLogVersion($combatLogVersion)->getOldestSupportedCombatLogVersion();
    }
}
