<?php

namespace Tests\Feature\Console\Commands\Localization\Npc;

use App\Models\Npc\Npc;
use App\Models\Npc\NpcClassification;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('Localization')]
#[Group(Tier::FULL)]
final class ImportNpcNamesTest extends PublicTestCase
{
    private const int NPC_IN_LANG_FILE     = 961440111;
    private const int NPC_NOT_IN_LANG_FILE = 961440112;

    #[Test]
    public function handle_givenNpcNamedInLangFile_returnsSuccessAfterReplacingOnlyThatNameWithItsKey(): void
    {
        // Arrange
        $this->createNpc(self::NPC_IN_LANG_FILE, 'Translated npc');
        $this->createNpc(self::NPC_NOT_IN_LANG_FILE, 'Untranslated npc');

        try {
            app('translator')->setLoaded(['*' => ['npcs' => ['en_US' => [self::NPC_IN_LANG_FILE => 'Translated npc']]]]);

            // Act
            $this->artisan('localization:importnpcnames')
                ->assertExitCode(0);

            // Assert
            $this->assertSame(sprintf('npcs.%d', self::NPC_IN_LANG_FILE), Npc::query()->findOrFail(self::NPC_IN_LANG_FILE)->name);
            $this->assertSame('Untranslated npc', Npc::query()->findOrFail(self::NPC_NOT_IN_LANG_FILE)->name);
        } finally {
            Npc::query()->whereKey([self::NPC_IN_LANG_FILE, self::NPC_NOT_IN_LANG_FILE])->delete();
        }
    }

    #[Test]
    public function handle_givenEmptyLangFile_returnsErrorWithoutRenamingNpcs(): void
    {
        // Arrange
        $this->createNpc(self::NPC_IN_LANG_FILE, 'Translated npc');

        try {
            app('translator')->setLoaded(['*' => ['npcs' => ['en_US' => []]]]);

            // Act
            $this->artisan('localization:importnpcnames')
                ->expectsOutput('No NPC names found in en_US/npcs.php')
                ->assertExitCode(1);

            // Assert
            $this->assertSame('Translated npc', Npc::query()->findOrFail(self::NPC_IN_LANG_FILE)->name);
        } finally {
            Npc::query()->whereKey([self::NPC_IN_LANG_FILE])->delete();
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
