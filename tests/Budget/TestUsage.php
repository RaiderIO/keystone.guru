<?php

namespace Tests\Budget;

use Tests\Tier\Tier;

/**
 * What one test (one data set) used.
 */
final readonly class TestUsage
{
    /**
     * @param class-string $class
     */
    public function __construct(
        public string $class,
        public string $method,
        public string $name,
        public string $file,
        public string $tier,
        public int    $queries,
        public float  $seconds,
    ) {
    }

    public function isLight(): bool
    {
        return $this->tier === Tier::LIGHT;
    }

    public function toJson(): string
    {
        return json_encode(get_object_vars($this), JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);
    }

    public static function fromJson(string $json): self
    {
        return new self(...json_decode($json, true, flags: JSON_THROW_ON_ERROR));
    }

    /**
     * The usages, each at the lowest of what it used here and in the reruns.
     *
     * @param  array<int, self> $usages
     * @param  array<int, self> $reruns
     * @return array<int, self>
     */
    public static function lowest(array $usages, array $reruns): array
    {
        $rerunByName = array_column($reruns, null, 'name');

        return array_map(static function (self $usage) use ($rerunByName): self {
            $rerun = $rerunByName[$usage->name] ?? $usage;

            return new self(...[
                ...get_object_vars($usage),
                'queries' => min($usage->queries, $rerun->queries),
                'seconds' => min($usage->seconds, $rerun->seconds),
            ]);
        }, $usages);
    }

    /**
     * @return array<int, self>
     */
    public static function readFrom(string $directory): array
    {
        $usages = [];
        foreach (glob(sprintf('%s/*.jsonl', $directory)) ?: [] as $file) {
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
                $usages[] = self::fromJson($line);
            }
        }

        return $usages;
    }
}
