<?php

namespace Tests\Feature\Console\Commands\Localization\Npc;

use App\Models\Npc\Npc;
use App\Models\Npc\NpcClassification;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('Localization')]
#[Group(Tier::FULL)]
final class ExportNpcNamesTest extends PublicTestCase
{
    private const int NPC_WITH_PLAIN_NAME     = 961440101;
    private const int NPC_WITH_TRANSLATED_KEY = 961440102;
    private const int NPC_ONLY_IN_LANG_FILE   = 961440103;

    #[Test]
    public function handle_givenNpcsWithPlainAndTranslatedNames_returnsSuccessAfterExportingOnlyPlainNames(): void
    {
        // Arrange
        $langPath = sprintf('%s/export-npc-names-test-%s', sys_get_temp_dir(), uniqid());
        File::ensureDirectoryExists(sprintf('%s/en_US', $langPath));

        $this->createNpc(self::NPC_WITH_PLAIN_NAME, 'Plain npc name');
        $this->createNpc(self::NPC_WITH_TRANSLATED_KEY, sprintf('npcs.%d', self::NPC_WITH_TRANSLATED_KEY));

        try {
            app('translator')->setLoaded(['*' => ['npcs' => ['en_US' => [self::NPC_ONLY_IN_LANG_FILE => 'Already exported']]]]);
            $this->app->useLangPath($langPath);

            // Act
            $this->artisan('localization:exportnpcnames')
                ->expectsOutput('Translations exported successfully to en_US/npcs.php')
                ->assertExitCode(0);

            // Assert
            $exported = include sprintf('%s/en_US/npcs.php', $langPath);
            $this->assertSame('Plain npc name', $exported[self::NPC_WITH_PLAIN_NAME] ?? null);
            $this->assertSame('Already exported', $exported[self::NPC_ONLY_IN_LANG_FILE] ?? null);
            $this->assertArrayNotHasKey(self::NPC_WITH_TRANSLATED_KEY, $exported);
        } finally {
            Npc::query()->whereKey([self::NPC_WITH_PLAIN_NAME, self::NPC_WITH_TRANSLATED_KEY])->delete();
            File::deleteDirectory($langPath);
        }
    }

    private function createNpc(int $id, string $name): void
    {
        Npc::create([
            'id'                => $id,
            'classification_id' => NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_NORMAL],
            'name'              => $name,
            'dangerous'         => false,
            'truesight'         => false,
        ]);
    }
}
