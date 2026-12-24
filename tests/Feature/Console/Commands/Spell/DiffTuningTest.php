<?php

namespace Tests\Feature\Console\Commands\Spell;

use App\Models\GameVersion\GameVersion;
use App\Models\Spell\SpellTuningBuild;
use App\Models\Spell\SpellTuningChange;
use App\Models\Spell\SpellTuningChangeType;
use App\Repositories\Interfaces\Spell\SpellTuningBuildRepositoryInterface;
use App\Service\WagoTools\WagoToolsServiceInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use RuntimeException;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Runs `spell:difftuning` against two spells.json files, so no git and no live import state is involved.
 */
#[Group('SpellTuning')]
#[AllowMockObjectsWithoutExpectations]
#[Group(Tier::FULL)]
final class DiffTuningTest extends PublicTestCase
{
    private const string FROM_BUILD = '0.0.0.00001';

    private const string TO_BUILD = '0.0.0.00002';

    private const int SPELL_ID_CHANGED = 999999811;

    private const int SPELL_ID_UNCHANGED = 999999812;

    private const int SPELL_ID_REWRITTEN = 999999813;

    private const string TO_BUILD_RELEASED_AT = '2026-08-20 19:18:02';

    private int $gameVersionId;

    private string $fromPath;

    private string $toPath;

    /** @var WagoToolsServiceInterface&MockObject */
    private WagoToolsServiceInterface $wagoToolsService;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->gameVersionId = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail()->id;

        // Never ask the real wago.tools when a build went live
        $this->wagoToolsService = $this->createMockPublic(WagoToolsServiceInterface::class);
        $this->wagoToolsService->method('getBuildReleasedAt')->willReturn(Carbon::createFromFormat('Y-m-d H:i:s', self::TO_BUILD_RELEASED_AT, 'UTC'));
        app()->instance(WagoToolsServiceInterface::class, $this->wagoToolsService);

        $this->fromPath = $this->writeSpellsFile('from', [
            $this->spellEntry(self::SPELL_ID_CHANGED, 'Deals %1$s damage over %2$s.', [$this->damage('29,095', 3), $this->duration('10 sec')]),
            $this->spellEntry(self::SPELL_ID_UNCHANGED, 'Deals %1$s damage.', [$this->damage('29,095', 3)]),
            $this->spellEntry(self::SPELL_ID_REWRITTEN, 'Stuns for %1$s.', [$this->duration('3 sec')]),
        ]);
        $this->toPath = $this->writeSpellsFile('to', [
            $this->spellEntry(self::SPELL_ID_CHANGED, 'Deals %1$s damage over %2$s.', [$this->damage('38,793', 4), $this->duration('25 sec')]),
            $this->spellEntry(self::SPELL_ID_UNCHANGED, 'Deals %1$s damage.', [$this->damage('29,095', 3)]),
            $this->spellEntry(self::SPELL_ID_REWRITTEN, 'Stuns for %1$s and deals %2$s damage.', [$this->duration('3 sec'), $this->damage('9,698', 1)]),
        ]);
    }

    #[\Override]
    protected function tearDown(): void
    {
        File::delete([$this->fromPath, $this->toPath]);
        SpellTuningChange::query()->where('to_build', self::TO_BUILD)->delete();
        SpellTuningBuild::query()->where('to_build', self::TO_BUILD)->delete();

        parent::tearDown();
    }

    #[Test]
    public function handle_givenTwoFiles_storesTheChangesOfTheTargetBuild(): void
    {
        // Act
        $this->artisan('spell:difftuning', [
            '--from'       => $this->fromPath,
            '--to'         => $this->toPath,
            '--from-build' => self::FROM_BUILD,
            '--to-build'   => self::TO_BUILD,
        ])
            ->expectsOutputToContain('2 of 3 compared spells changed')
            ->assertExitCode(0);

        // Assert
        $changes = SpellTuningChange::query()->where('to_build', self::TO_BUILD)->orderBy('spell_id')->orderBy('value_index')->get();
        $this->assertCount(3, $changes);

        $this->assertSame(self::SPELL_ID_CHANGED, self::itemAt($changes, 0)->spell_id);
        $this->assertSame(SpellTuningChangeType::ValueChanged, self::itemAt($changes, 0)->change_type);
        $this->assertSame(self::FROM_BUILD, self::itemAt($changes, 0)->from_build);
        $this->assertSame(2, self::itemAt($changes, 0)->to_build_number);
        $this->assertSame(3.0, self::itemAt($changes, 0)->old_coefficient);
        $this->assertSame(4.0, self::itemAt($changes, 0)->new_coefficient);
        $this->assertEqualsWithDelta(1 / 3, self::itemAt($changes, 0)->delta, 1e-9);

        $this->assertSame(self::SPELL_ID_CHANGED, self::itemAt($changes, 1)->spell_id);
        $this->assertSame('10 sec', self::itemAt($changes, 1)->old_text);
        $this->assertSame('25 sec', self::itemAt($changes, 1)->new_text);
        $this->assertNull(self::itemAt($changes, 1)->delta);

        $this->assertSame(self::SPELL_ID_REWRITTEN, self::itemAt($changes, 2)->spell_id);
        $this->assertSame(SpellTuningChangeType::DescriptionRewritten, self::itemAt($changes, 2)->change_type);
        $this->assertSame('Stuns for 3 sec.', self::itemAt($changes, 2)->old_text);
        $this->assertSame('Stuns for 3 sec and deals 9,698 damage.', self::itemAt($changes, 2)->new_text);
    }

    #[Test]
    public function handle_givenTwoFiles_recordsTheComparedBuild(): void
    {
        // Act
        $this->runDiff();

        // Assert
        $build = SpellTuningBuild::query()->where('game_version_id', $this->gameVersionId)->where('to_build', self::TO_BUILD)->sole();
        $this->assertSame(self::FROM_BUILD, $build->from_build);
        $this->assertSame(2, $build->to_build_number);
        $this->assertSame(self::TO_BUILD_RELEASED_AT, $build->to_build_released_at?->toDateTimeString());
    }

    #[Test]
    public function handle_givenBuildsWithoutChanges_recordsTheBuildAndStoresNoChanges(): void
    {
        // Act
        $this->artisan('spell:difftuning', [
            '--from'       => $this->fromPath,
            '--to'         => $this->fromPath,
            '--from-build' => self::FROM_BUILD,
            '--to-build'   => self::TO_BUILD,
        ])
            ->expectsOutputToContain('0 of 3 compared spells changed')
            ->assertExitCode(0);

        // Assert
        $this->assertSame(0, SpellTuningChange::query()->where('to_build', self::TO_BUILD)->count());
        $build = SpellTuningBuild::query()->where('game_version_id', $this->gameVersionId)->where('to_build', self::TO_BUILD)->sole();
        $this->assertSame(self::FROM_BUILD, $build->from_build);
        $this->assertSame(self::TO_BUILD_RELEASED_AT, $build->to_build_released_at?->toDateTimeString());
    }

    #[Test]
    public function handle_givenRecordingTheBuildFails_keepsThePreviousChanges(): void
    {
        // Arrange - the first run stored three changes; the second would replace them with none
        $this->runDiff();

        $spellTuningBuildRepository = $this->createStubPublic(SpellTuningBuildRepositoryInterface::class);
        $spellTuningBuildRepository->method('record')->willThrowException(new RuntimeException('record failed'));
        app()->instance(SpellTuningBuildRepositoryInterface::class, $spellTuningBuildRepository);

        // Act
        $thrown = null;

        try {
            $this->artisan('spell:difftuning', [
                '--from'       => $this->fromPath,
                '--to'         => $this->fromPath,
                '--from-build' => self::FROM_BUILD,
                '--to-build'   => self::TO_BUILD,
            ])->run();
        } catch (RuntimeException $exception) {
            $thrown = $exception;
        }

        // Assert
        $this->assertSame('record failed', $thrown?->getMessage());
        $this->assertSame(3, SpellTuningChange::query()->where('to_build', self::TO_BUILD)->count());
    }

    #[Test]
    public function handle_givenBuildKnownToWagoTools_storesTheDateItWentLive(): void
    {
        // Arrange
        $this->wagoToolsService->expects($this->once())
            ->method('getBuildReleasedAt')
            ->with('wowt', self::TO_BUILD);

        // Act
        $this->artisan('spell:difftuning', [
            '--from'       => $this->fromPath,
            '--to'         => $this->toPath,
            '--from-build' => self::FROM_BUILD,
            '--to-build'   => self::TO_BUILD,
            '--product'    => 'wowt',
        ])->assertExitCode(0);

        // Assert
        $releasedAts = SpellTuningChange::query()->where('to_build', self::TO_BUILD)->get()->pluck('to_build_released_at');
        $this->assertCount(3, $releasedAts);
        foreach ($releasedAts as $releasedAt) {
            $this->assertSame(self::TO_BUILD_RELEASED_AT, $releasedAt?->toDateTimeString());
        }
    }

    #[Test]
    public function handle_givenBuildUnknownToWagoTools_warnsAndStoresTheChangesWithoutADate(): void
    {
        // Arrange
        $wagoToolsService = $this->createMockPublic(WagoToolsServiceInterface::class);
        $wagoToolsService->expects($this->once())->method('getBuildReleasedAt')->with('wow', self::TO_BUILD)->willReturn(null);
        app()->instance(WagoToolsServiceInterface::class, $wagoToolsService);

        // Act
        $this->artisan('spell:difftuning', [
            '--from'       => $this->fromPath,
            '--to'         => $this->toPath,
            '--from-build' => self::FROM_BUILD,
            '--to-build'   => self::TO_BUILD,
        ])
            ->expectsOutputToContain(sprintf('Could not find when build %s went live', self::TO_BUILD))
            ->assertExitCode(0);

        // Assert
        $changes = SpellTuningChange::query()->where('to_build', self::TO_BUILD)->get();
        $this->assertCount(3, $changes);
        $this->assertTrue($changes->every(static fn(SpellTuningChange $change): bool => $change->to_build_released_at === null));
    }

    #[Test]
    public function handle_givenRerunWhileWagoToolsIsUnreachable_keepsTheRecordedDate(): void
    {
        // Arrange - the first run recorded the date
        $this->runDiff();

        $wagoToolsService = $this->createMockPublic(WagoToolsServiceInterface::class);
        $wagoToolsService->expects($this->once())->method('getBuildReleasedAt')->willReturn(null);
        app()->instance(WagoToolsServiceInterface::class, $wagoToolsService);

        // Act
        $this->runDiff();

        // Assert
        $releasedAts = SpellTuningChange::query()->where('to_build', self::TO_BUILD)->get()->pluck('to_build_released_at');
        $this->assertCount(3, $releasedAts);
        foreach ($releasedAts as $releasedAt) {
            $this->assertSame(self::TO_BUILD_RELEASED_AT, $releasedAt?->toDateTimeString());
        }
    }

    #[Test]
    public function handle_givenSecondRunForSameBuilds_keepsTheSameRows(): void
    {
        // Arrange
        $this->runDiff();
        $firstRunIds = SpellTuningChange::query()->where('to_build', self::TO_BUILD)->pluck('id');

        // Act
        $this->runDiff();

        // Assert - rows were replaced, not appended
        $this->assertSame(3, SpellTuningChange::query()->where('to_build', self::TO_BUILD)->count());
        $this->assertCount(3, $firstRunIds);
    }

    #[Test]
    public function handle_givenEqualBuilds_returnsFailureAndStoresNothing(): void
    {
        // Act
        $this->artisan('spell:difftuning', [
            '--from'       => $this->fromPath,
            '--to'         => $this->toPath,
            '--from-build' => self::TO_BUILD,
            '--to-build'   => self::TO_BUILD,
        ])->assertExitCode(1);

        // Assert
        $this->assertSame(0, SpellTuningChange::query()->where('to_build', self::TO_BUILD)->count());
        $this->assertSame(0, SpellTuningBuild::query()->where('to_build', self::TO_BUILD)->count());
    }

    #[Test]
    public function handle_givenDryRun_storesNothing(): void
    {
        // Arrange
        $this->wagoToolsService->expects($this->never())->method('getBuildReleasedAt');

        // Act
        $this->artisan('spell:difftuning', [
            '--from'       => $this->fromPath,
            '--to'         => $this->toPath,
            '--from-build' => self::FROM_BUILD,
            '--to-build'   => self::TO_BUILD,
            '--dry-run'    => true,
        ])
            ->expectsOutputToContain('2 of 3 compared spells changed')
            ->assertExitCode(0);

        // Assert
        $this->assertSame(0, SpellTuningChange::query()->where('to_build', self::TO_BUILD)->count());
        $this->assertSame(0, SpellTuningBuild::query()->where('to_build', self::TO_BUILD)->count());
    }

    #[Test]
    public function handle_givenFileWithoutBuild_returnsFailure(): void
    {
        // Act + Assert
        $this->artisan('spell:difftuning', [
            '--from'     => $this->fromPath,
            '--to'       => $this->toPath,
            '--to-build' => self::TO_BUILD,
        ])
            ->expectsOutputToContain('carries no build of its own')
            ->assertExitCode(1);

        $this->assertSame(0, SpellTuningBuild::query()->where('to_build', self::TO_BUILD)->count());
    }

    #[Test]
    public function handle_givenUnknownGameVersion_returnsFailureAndStoresNothing(): void
    {
        // Act
        $this->artisan('spell:difftuning', [
            '--from'        => $this->fromPath,
            '--to'          => $this->toPath,
            '--from-build'  => self::FROM_BUILD,
            '--to-build'    => self::TO_BUILD,
            '--gameVersion' => 'not-a-game-version',
        ])
            ->expectsOutputToContain('Unknown game version not-a-game-version')
            ->assertExitCode(1);

        // Assert
        $this->assertSame(0, SpellTuningChange::query()->where('to_build', self::TO_BUILD)->count());
    }

    private function runDiff(): void
    {
        $this->artisan('spell:difftuning', [
            '--from'       => $this->fromPath,
            '--to'         => $this->toPath,
            '--from-build' => self::FROM_BUILD,
            '--to-build'   => self::TO_BUILD,
        ])->assertExitCode(0);
    }

    /**
     * @param array<int, array<string, mixed>> $spells
     */
    private function writeSpellsFile(string $name, array $spells): string
    {
        $path = storage_path(sprintf('app/spell_tuning_difftuning_%s_%s.json', $name, uniqid()));
        File::put($path, json_encode($spells, JSON_THROW_ON_ERROR));

        return $path;
    }

    /**
     * @param  array<int, array<string, mixed>> $values
     * @return array<string, mixed>
     */
    private function spellEntry(int $id, string $format, array $values): array
    {
        return [
            'id'                 => $id,
            'game_version_id'    => $this->gameVersionId,
            'description_format' => $format,
            'description_values' => $values,
        ];
    }

    /** @return array<string, mixed> */
    private function damage(string $text, float $coefficient): array
    {
        return ['kind' => 'damage', 'text' => $text, 'coefficient' => $coefficient, 'effectIndex' => 0];
    }

    /** @return array<string, mixed> */
    private function duration(string $text): array
    {
        return ['kind' => 'duration', 'text' => $text];
    }
}
