<?php

namespace Tests\Feature\App\Service\CombatLog\FactSet;

use App\Service\CombatLog\Exceptions\CombatLogParseException;
use App\Service\CombatLog\FactSet\FactSetFileExtractor;
use App\Service\CombatLog\FactSet\FactSetReference;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('CombatLog')]
#[Group('FactSet')]
final class FactSetFileExtractorTest extends PublicTestCase
{
    private const string REFERENCE = 'rust/ingest/tests/fixtures/reference.json';

    #[Test]
    public function extract_givenALineWithInvalidUtf8ThatFails_throwsAParseExceptionWithTheLossyLine(): void
    {
        // Arrange - challenge mode 9999 is not in the reference; the invalid bytes sit in the dungeon name
        $reference = FactSetReference::fromJson((string)file_get_contents(base_path(self::REFERENCE)));
        $filePath  = sprintf('%s/keystone_test_combatlog_%d.txt', sys_get_temp_dir(), random_int(1, PHP_INT_MAX));
        file_put_contents($filePath, implode("\n", [
            '11/21/2026 18:00:00.0002  COMBAT_LOG_VERSION,22,ADVANCED_LOG_ENABLED,1,BUILD_VERSION,12.0.5,PROJECT_ID,1',
            "11/21/2026 18:00:00.1002  CHALLENGE_MODE_START,\"Synthetic\xC3Hold\",9101,9999,12,[9,10]",
        ]) . "\n");

        try {
            // Act
            new FactSetFileExtractor($reference)->extract($filePath);
            $this->fail('A challenge mode the reference does not know should throw');
        } catch (CombatLogParseException $exception) {
            // Assert
            $this->assertSame(2, $exception->lineNumber);
            $this->assertSame("11/21/2026 18:00:00.1002  CHALLENGE_MODE_START,\"Synthetic\u{FFFD}Hold\",9101,9999,12,[9,10]", $exception->rawLine);
        } finally {
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }
    }
}
