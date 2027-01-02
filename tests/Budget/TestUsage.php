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
     * @param int          $runs  How many runs these numbers are the lowest of
     */
    public function __construct(
        public string $class,
        public string $method,
        public string $name,
        public string $file,
        public string $tier,
        public int    $queries,
        public float  $seconds,
        public bool   $hasPassed,
        public int    $runs = 1,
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
     * The usages, each at the lowest of what it used here and in the rerun. A test that did not pass there may have
     * stopped halfway, so its numbers say nothing.
     *
     * @param  array<int, self> $usages
     * @param  array<int, self> $rerun
     * @return array<int, self>
     */
    public static function lowest(array $usages, array $rerun): array
    {
        $rerunByName = array_column(array_filter($rerun, static fn(self $usage): bool => $usage->hasPassed), null, 'name');

        return array_map(static function (self $usage) use ($rerunByName): self {
            $rerun = $rerunByName[$usage->name] ?? null;

            return $rerun === null ? $usage : new self(...[
                ...get_object_vars($usage),
                'queries' => min($usage->queries, $rerun->queries),
                'seconds' => min($usage->seconds, $rerun->seconds),
                'runs'    => $usage->runs + 1,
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
