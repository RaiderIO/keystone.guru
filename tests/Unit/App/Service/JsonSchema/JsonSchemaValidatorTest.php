<?php

namespace Tests\Unit\App\Service\JsonSchema;

use App\Service\JsonSchema\Exceptions\JsonSchemaUnavailableException;
use App\Service\JsonSchema\JsonSchemaValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('JsonSchema')]
final class JsonSchemaValidatorTest extends PublicTestCase
{
    private const string SCHEMA = '{"type":"object","properties":{"runs":{"type":"array","items":{"type":"object","required":["level"],"properties":{"level":{"type":"integer"}}}}}}';

    private string $schemaPath;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->schemaPath = (string)tempnam(sys_get_temp_dir(), 'json_schema_');
        file_put_contents($this->schemaPath, self::SCHEMA);
    }

    #[\Override]
    protected function tearDown(): void
    {
        unlink($this->schemaPath);

        parent::tearDown();
    }

    #[Test]
    #[DataProvider('findMismatch_givenData_dataProvider')]
    public function findMismatch_givenData_returnsWhereTheFirstMismatchIsWithoutItsValue(string $json, string $dataPath, ?string $expectedMismatch): void
    {
        // Act
        $mismatch = JsonSchemaValidator::findMismatch(json_decode($json), $this->schemaPath, $dataPath);

        // Assert
        $this->assertSame($expectedMismatch, $mismatch);
    }

    /**
     * @return array<string, array{string, string, string|null}>
     */
    public static function findMismatch_givenData_dataProvider(): array
    {
        return [
            'match'                => ['{"runs":[{"level":12}]}', '', null],
            'unknown field'        => ['{"runs":[{"level":12,"extra":"secret"}],"other":"secret"}', '', null],
            'root'                 => ['"secret"', '', 'at / (type): The data (string) must match the type: object'],
            'nested'               => ['{"runs":[{"level":12},{"level":"secret"}]}', '', 'at /runs/1/level (type): The data (string) must match the type: integer'],
            'missing'              => ['{"runs":[{"name":"secret"}]}', '', 'at /runs/0 (required): The required properties (level) are missing'],
            'part of a larger one' => ['{"runs":["secret"]}', '/seasons/3', 'at /seasons/3/runs/0 (type): The data (string) must match the type: object'],
        ];
    }

    #[Test]
    public function findMismatch_givenSchemaUsedBefore_doesNotReadItsFileAgain(): void
    {
        // Arrange
        $data = json_decode('{"runs":[]}');
        JsonSchemaValidator::findMismatch($data, $this->schemaPath);
        file_put_contents($this->schemaPath, '{"type":"string"}');

        // Act
        $mismatch = JsonSchemaValidator::findMismatch($data, $this->schemaPath);

        // Assert
        $this->assertNull($mismatch);
    }

    #[Test]
    #[DataProvider('findMismatch_givenUnusableSchema_dataProvider')]
    public function findMismatch_givenUnusableSchema_throws(?string $schema): void
    {
        // Arrange
        $path = sprintf('%s_unusable', $this->schemaPath);
        if ($schema !== null) {
            file_put_contents($path, $schema);
        }

        try {
            // Assert
            $this->expectException(JsonSchemaUnavailableException::class);
            $this->expectExceptionMessage(sprintf('JSON Schema %s is missing, unreadable or invalid', $path));

            // Act
            JsonSchemaValidator::findMismatch(json_decode('{}'), $path);
        } finally {
            if ($schema !== null) {
                unlink($path);
            }
        }
    }

    /**
     * @return array<string, array{string|null}>
     */
    public static function findMismatch_givenUnusableSchema_dataProvider(): array
    {
        return [
            'missing'  => [null],
            'not JSON' => ['{"type":'],
        ];
    }
}
