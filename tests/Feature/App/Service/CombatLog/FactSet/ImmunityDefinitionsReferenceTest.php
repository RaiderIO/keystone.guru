<?php

namespace Tests\Feature\App\Service\CombatLog\FactSet;

use App\Service\CombatLog\DataExtractors\ImmunityBypasses\ImmunityDefinitions;
use App\Service\CombatLog\FactSet\FactSetReference;
use App\Service\CombatLog\FactSet\FactSetReferenceFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;
use UnexpectedValueException;

/**
 * The Rust facts read the immunity definitions from the reference only, so the reference must carry exactly what
 * {@see ImmunityDefinitions} holds, and one without them must not be read at all.
 */
#[Group('CombatLog')]
#[Group('ImmunityBypassDataExtractor')]
final class ImmunityDefinitionsReferenceTest extends PublicTestCase
{
    private const string FIXTURE_REFERENCE = 'rust/ingest/tests/fixtures/reference.json';

    #[Test]
    #[Group(Tier::FULL)]
    public function create_givenTheCode_exportsEveryImmunityDefinition(): void
    {
        // Act
        $reference = app(FactSetReferenceFactory::class)->create();

        // Assert
        $this->assertCount(ImmunityDefinitions::all()->count(), $reference->immunityDefinitions);
        $this->assertEquals(ImmunityDefinitions::toReferences(), $reference->immunityDefinitions);
        $this->assertEquals(ImmunityDefinitions::toReferences(), FactSetReference::fromJson($reference->toJson())->immunityDefinitions);
    }

    #[Test]
    public function fromJson_givenTheCommittedFixtureReference_carriesTheCodesImmunityDefinitions(): void
    {
        // Arrange - the reference the Rust fixture test and combatlog:dumpfacts read the fixtures with
        $json = (string)file_get_contents(base_path(self::FIXTURE_REFERENCE));

        // Act
        $reference = FactSetReference::fromJson($json);

        // Assert
        $this->assertEquals(ImmunityDefinitions::toReferences(), $reference->immunityDefinitions);
    }

    /**
     * @param array<mixed>|null $definitions
     */
    #[Test]
    #[DataProvider('brokenDefinitionsProvider')]
    public function fromJson_givenMissingOrBrokenImmunityDefinitions_throws(?array $definitions, string $message): void
    {
        // Arrange
        $data = json_decode((string)file_get_contents(base_path(self::FIXTURE_REFERENCE)), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($data);
        if ($definitions === null) {
            unset($data['immunity_definitions']);
        } else {
            $data['immunity_definitions'] = $definitions;
        }

        // Assert
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage($message);

        // Act
        FactSetReference::fromJson(json_encode($data, JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, array{array<mixed>|null, string}>
     */
    public static function brokenDefinitionsProvider(): array
    {
        $valid = ['blocks_damage' => true, 'blocks_harmful_auras' => true, 'buff_spell_ids' => [642], 'max_duration_ms' => 8000, 'property' => 'bypass_divine_shield', 'protected_schools_mask' => 127];

        return [
            'missing'        => [null, 'The reference does not match reference.schema.json at / (required): The required properties (immunity_definitions) are missing'],
            'empty'          => [[], 'The reference does not match reference.schema.json at /immunity_definitions (minItems)'],
            'no buff spells' => [[$valid, ['buff_spell_ids' => []] + $valid], 'at /immunity_definitions/1/buff_spell_ids (minItems)'],
            'not a bypass'   => [[$valid, ['property' => 'debuff'] + $valid], 'Immunity definition 1 is malformed'],
            'string max ms'  => [[$valid, ['max_duration_ms' => '8000'] + $valid], 'at /immunity_definitions/1/max_duration_ms (type)'],
        ];
    }
}
