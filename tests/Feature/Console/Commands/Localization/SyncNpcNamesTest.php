<?php

namespace Tests\Feature\Console\Commands\Localization;

use App\Console\Commands\Localization\Npc\SyncNpcNames;
use App\Models\GameVersion\GameVersion;
use App\Service\Wowhead\WowheadTranslationServiceInterface;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('Localization')]
final class SyncNpcNamesTest extends PublicTestCase
{
    private const int NPC_AI_ONLY    = 961440121;
    private const int NPC_TRANSLATED = 961440122;

    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenNpcNamedOnlyInAiLocale_returnsLocaleFileWithoutTheAiName(): void
    {
        // Arrange
        $langPath = sprintf('%s/sync-npc-names-test-%s', sys_get_temp_dir(), uniqid());
        File::ensureDirectoryExists(sprintf('%s/de_DE', $langPath));
        File::ensureDirectoryExists(sprintf('%s/de_DE_ai', $langPath));

        try {
            $translationService = $this->createStubPublic(WowheadTranslationServiceInterface::class);
            $translationService->method('getNpcNames')->willReturn(collect([
                'de_DE' => collect([self::NPC_TRANSLATED => 'Nalorakk (de)']),
            ]));
            $this->app->instance(WowheadTranslationServiceInterface::class, $translationService);

            app('translator')->setLoaded(['*' => ['npcs' => [
                'en_US'    => [self::NPC_AI_ONLY => 'Toad', self::NPC_TRANSLATED => 'Nalorakk'],
                'de_DE'    => [self::NPC_TRANSLATED => 'Nalorakk (alt)'],
                'de_DE_ai' => [self::NPC_AI_ONLY => 'KI-Kröte'],
            ]]]);
            $this->app->useLangPath($langPath);

            // Act
            $this->artisan('localization:syncnpcnames', ['gameVersion' => GameVersion::GAME_VERSION_RETAIL])
                ->expectsOutput('Translations exported successfully to de_DE/npcs.php')
                ->assertExitCode(0);

            // Assert
            $this->assertSame(
                [self::NPC_TRANSLATED => 'Nalorakk (de)'],
                include sprintf('%s/de_DE/npcs.php', $langPath),
            );
        } finally {
            File::deleteDirectory($langPath);
        }
    }

    #[Test]
    public function mergeNpcNames_givenNpcMissingFromLocale_addsFetchedName(): void
    {
        // Arrange
        $command = new SyncNpcNames();

        // Act
        $result = $command->mergeNpcNames(
            [1 => 'Kröte'],
            [1 => 'Toad', 2 => 'Nalorakk'],
            [1 => 'Kröte', 2 => 'Nalorakk (de)'],
        );

        // Assert
        $this->assertSame([1 => 'Kröte', 2 => 'Nalorakk (de)'], $result);
    }

    #[Test]
    public function mergeNpcNames_givenFetchedNpcUnknownToEnglish_leavesItOut(): void
    {
        // Arrange
        $command = new SyncNpcNames();

        // Act
        $result = $command->mergeNpcNames(
            [1 => 'Kröte'],
            [1 => 'Toad'],
            [1 => 'Kröte', 99 => 'Unbekannt'],
        );

        // Assert
        $this->assertSame([1 => 'Kröte'], $result);
    }

    #[Test]
    public function mergeNpcNames_givenEmptyFetchedName_keepsExistingNameOrLeavesNpcAbsent(): void
    {
        // Arrange
        $command = new SyncNpcNames();

        // Act
        $result = $command->mergeNpcNames(
            [1 => 'Kröte'],
            [1 => 'Toad', 2 => 'Nalorakk'],
            [1 => '', 2 => ' '],
        );

        // Assert
        $this->assertSame([1 => 'Kröte'], $result);
    }

    #[Test]
    public function mergeNpcNames_givenExistingEmptyName_fillsItFromFetchedName(): void
    {
        // Arrange
        $command = new SyncNpcNames();

        // Act
        $result = $command->mergeNpcNames(
            [2 => '', 1 => 'Kröte'],
            [1 => 'Toad', 2 => 'Nalorakk'],
            [2 => 'Nalorakk'],
        );

        // Assert
        $this->assertSame([1 => 'Kröte', 2 => 'Nalorakk'], $result);
    }
}
