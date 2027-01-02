<?php

namespace Tests\Feature\App\Service\CombatLog\DataExtractors;

use App\Models\Dungeon;
use App\Repositories\Database\CombatLog\CombatLogNpcWorthObservationRepository;
use App\Repositories\Database\CombatLog\CombatLogPullObservationRepository;
use App\Repositories\Interfaces\CombatLog\ParsedCombatLogRepositoryInterface;
use App\Service\CombatLog\CombatLogAffixGroupResolver;
use App\Service\CombatLog\CombatLogDataExtractionService;
use App\Service\CombatLog\CombatLogGameVersionResolver;
use App\Service\CombatLog\CombatLogServiceInterface;
use App\Service\CombatLog\DataExtractors\DataExtractorInterface;
use App\Service\CombatLog\DataExtractors\FixedDataExtractorFactory;
use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthFacts;
use App\Service\CombatLog\DataExtractors\NpcWorthDataExtractor;
use App\Service\CombatLog\FactSet\FactSet;
use App\Service\CombatLog\FactSet\FactSetReference;
use App\Service\CombatLog\FactSet\NpcWorthFactsPersister;
use App\Service\CombatLog\Logging\CombatLogDataExtractionServiceLoggingInterface;
use ArrayObject;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

/**
 * The committed fixture facts are produced by combatlog:dumpfacts and the Rust binary, which detect the dungeon by
 * reference id. This holds the production path - CombatLogDataExtractionService detecting it by model, then
 * NpcWorthDataExtractor - to the same facts.
 */
#[Group('CombatLog')]
#[Group('NpcWorth')]
final class NpcWorthProductionConformanceTest extends PublicTestCase
{
    private const string FIXTURES = 'rust/ingest/tests/fixtures';

    #[Test]
    public function extractData_givenTheChallengeModeFixture_persistsTheCommittedFacts(): void
    {
        // Arrange - the fixture's synthetic dungeons 1 and 2 become two seeded dungeons with their own ids
        $dungeons = Dungeon::query()
            ->where('challenge_mode_id', '>', 0)
            ->whereNotNull('map_id')
            ->whereNotIn('map_id', Dungeon::query()->select('map_id')->whereNotNull('map_id')->groupBy('map_id')->havingRaw('COUNT(*) > 1'))
            ->whereNotIn('challenge_mode_id', Dungeon::query()->select('challenge_mode_id')->whereNotNull('challenge_mode_id')->groupBy('challenge_mode_id')->havingRaw('COUNT(*) > 1'))
            ->orderBy('id')
            ->limit(2)
            ->get();
        $this->assertCount(2, $dungeons);
        [$first, $second] = [$dungeons[0], $dungeons[1]];

        $log = (string)file_get_contents(base_path(sprintf('%s/npcworth_challenge_mode.txt', self::FIXTURES)));
        $log = strtr($log, [
            ',9101,9001,'       => sprintf(',%d,%d,', $first->map_id, $first->challenge_mode_id),
            ',9101,9002,'       => sprintf(',%d,%d,', $second->map_id, $second->challenge_mode_id),
            'ZONE_CHANGE,9101,' => sprintf('ZONE_CHANGE,%d,', $first->map_id),
        ]);
        $logPath = tempnam(sys_get_temp_dir(), 'npcworth-conformance-');
        $this->assertIsString($logPath);
        file_put_contents($logPath, $log);

        /** @var ArrayObject<int, NpcWorthFacts> $captured */
        $captured  = new ArrayObject();
        $persister = new class($captured) extends NpcWorthFactsPersister {
            /**
             * @param ArrayObject<int, NpcWorthFacts> $captured
             */
            public function __construct(private readonly ArrayObject $captured)
            {
                parent::__construct(new CombatLogNpcWorthObservationRepository(), new CombatLogPullObservationRepository());
            }

            #[\Override]
            public function persist(NpcWorthFacts $facts, string $combatLogFilePath, callable $resolveAffixGroupId, ?int $seasonId = null, array $runAtByRunIndex = []): void
            {
                $this->captured->append($facts);
            }
        };

        $reference = FactSetReference::fromJson((string)file_get_contents(base_path(sprintf('%s/reference.json', self::FIXTURES))));
        /** @var Collection<int, DataExtractorInterface> $extractors */
        $extractors = collect([new NpcWorthDataExtractor($persister, $reference)]);
        $service    = new CombatLogDataExtractionService(
            app(CombatLogServiceInterface::class),
            app(CombatLogAffixGroupResolver::class),
            app(ParsedCombatLogRepositoryInterface::class),
            $this->createStubPublic(CombatLogDataExtractionServiceLoggingInterface::class),
            new FixedDataExtractorFactory($extractors),
            app(CombatLogGameVersionResolver::class),
        );

        try {
            // Act
            $service->extractData($logPath, true);
        } finally {
            unlink($logPath);
        }

        // Assert
        $this->assertCount(1, $captured);
        $syntheticDungeonIds = [$first->id => 1, $second->id => 2];
        $facts               = $captured->getArrayCopy()[0];
        // The rows carry the test's dungeons where the fixture has its synthetic ones
        $syntheticFacts = json_decode(json_encode($facts->toArray(), FactSet::JSON_FLAGS), true, 512, JSON_THROW_ON_ERROR);
        array_walk_recursive($syntheticFacts, static function (mixed &$value, int|string $key) use ($syntheticDungeonIds): void {
            if ($key === 'dungeon_id') {
                $value = $syntheticDungeonIds[$value] ?? -1;
            }
        });
        $this->assertSame(
            json_encode(FactSet::fromJson((string)file_get_contents(base_path(sprintf('%s/npcworth_challenge_mode.facts.json', self::FIXTURES))))->npcWorth->toArray(), FactSet::JSON_FLAGS),
            json_encode(NpcWorthFacts::fromArray($syntheticFacts)->toArray(), FactSet::JSON_FLAGS),
        );
    }
}
