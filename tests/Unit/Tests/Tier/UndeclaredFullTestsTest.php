<?php

namespace Tests\Unit\Tests\Tier;

use PHPUnit\Event\Facade as EventFacade;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Metadata\Group as GroupMetadata;
use PHPUnit\Metadata\Metadata;
use PHPUnit\Metadata\Parser\AttributeParser;
use PHPUnit\Metadata\Parser\Registry;
use Tests\TestCase;
use Tests\Tier\Tier;
use Tests\Tier\UndeclaredFullTests;
use Tests\Tier\UndeclaredFullTestsParser;

#[Group('TestTier')]
final class UndeclaredFullTestsTest extends TestCase
{
    private const string LIST_PATH = 'tests/Tier/undeclared-full-tests.txt';

    /** Declares a tier on each of its methods, none on the class. */
    private const string DECLARED_ON_METHODS = 'tests/Unit/Tests/Tier/TierSwitchingTest.php';

    private const string UNDECLARED = 'tests/Unit/Tests/Tier/UndeclaredFullTestsTest.php';

    private const string NOT_MERGED_YET = 'tests/Unit/Tests/Tier/DoesNotExistTest.php';

    #[Test]
    public function declaredPaths_givenTheList_returnsNothing(): void
    {
        // Act
        $declaredPaths = UndeclaredFullTests::fromFile()->declaredPaths();

        // Assert
        $this->assertSame([], $declaredPaths, sprintf('These classes declare their tier: remove them from %s.', self::LIST_PATH));
    }

    #[Test]
    public function declaredPaths_givenDeclaredUndeclaredAndMissingClasses_returnsTheDeclaredOne(): void
    {
        // Arrange
        $undeclaredFullTests = new UndeclaredFullTests([self::DECLARED_ON_METHODS, self::UNDECLARED, self::NOT_MERGED_YET]);

        // Act
        $declaredPaths = $undeclaredFullTests->declaredPaths();

        // Assert
        $this->assertSame([self::DECLARED_ON_METHODS], $declaredPaths);
    }

    #[Test]
    public function paths_givenTheList_returnsSortedPathsOfTestFiles(): void
    {
        // Arrange
        $lines = file(base_path(self::LIST_PATH), FILE_IGNORE_NEW_LINES) ?: [];

        // Act
        $paths = UndeclaredFullTests::fromFile()->paths();

        // Assert
        $sorted = $lines;
        sort($sorted);
        $this->assertSame($sorted, $lines, 'Keep the list sorted.');
        $this->assertSame($lines, $paths, 'A path is listed twice, or a line is empty.');
        $this->assertSame([], preg_grep('#^tests/(Feature|Unit)/.+Test\.php$#', $paths, PREG_GREP_INVERT));
    }

    /**
     * @param class-string       $class
     * @param non-empty-string   $method
     * @param array<int, string> $expected
     */
    #[Test]
    #[DataProvider('groupsProvider')]
    public function forClassAndMethod_givenTestAndList_returnsFullOnlyForAnUndeclaredListedTest(string $path, string $class, string $method, array $expected): void
    {
        // Arrange
        $parser = new UndeclaredFullTestsParser(new AttributeParser(EventFacade::emitter()), new UndeclaredFullTests([$path]));

        // Act
        $metadata = $parser->forClassAndMethod($class, $method);

        // Assert
        $groups = array_map(
            static fn(Metadata $group): string => $group instanceof GroupMetadata ? $group->groupName() : '',
            $metadata->isGroup()->asArray(),
        );
        sort($groups);
        $this->assertSame($expected, $groups);
    }

    /**
     * @return array<string, array{string, class-string, non-empty-string, array<int, string>}>
     */
    public static function groupsProvider(): array
    {
        $undeclaredMethod = 'declaredPaths_givenTheList_returnsNothing';
        $lightMethod      = 'lightTest_givenAnyTestBeforeIt_runsOnACleanLightApplication';

        return [
            'listed and undeclared'     => [self::UNDECLARED, self::class, $undeclaredMethod, ['TestTier', Tier::FULL]],
            'listed and declared light' => [self::DECLARED_ON_METHODS, TierSwitchingTest::class, $lightMethod, ['TestTier', Tier::LIGHT]],
            'not listed'                => [self::NOT_MERGED_YET, self::class, $undeclaredMethod, ['TestTier']],
        ];
    }

    #[Test]
    public function bootstrap_givenThePhpunitConfiguration_makesPhpunitReadTheList(): void
    {
        // Assert
        $this->assertInstanceOf(UndeclaredFullTestsParser::class, Registry::parser());
    }
}
