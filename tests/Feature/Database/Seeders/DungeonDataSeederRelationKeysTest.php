<?php

namespace Tests\Feature\Database\Seeders;

use App\SeederHelpers\RelationImport\Mapping\RelationMapping;
use App\SeederHelpers\RelationImport\Parsers\Relation\RelationParserInterface;
use Database\Seeders\DungeonDataSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use Symfony\Component\Finder\SplFileInfo;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * DungeonDataSeeder drops an array value whose key is neither a column nor claimed by a relation parser without
 * a word, so a relation exported by mapping:save under a key no parser reads is silently lost on the next seed.
 */
#[Group('DungeonDataSeeder')]
#[Group(Tier::FULL)]
final class DungeonDataSeederRelationKeysTest extends PublicTestCase
{
    #[Test]
    public function loadModelsFromFile_givenCommittedSeederJson_claimsEveryRelationKey(): void
    {
        // Arrange
        /** @var array<int, RelationMapping> $relationMappings */
        $relationMappings = (new ReflectionProperty(DungeonDataSeeder::class, 'relationMapping'))
            ->getValue(new DungeonDataSeeder());
        $seederFiles = collect(File::allFiles(database_path('seeders/dungeondata')));

        // Act
        $checkedKeys   = [];
        $unclaimedKeys = [];
        foreach ($relationMappings as $relationMapping) {
            $class   = $relationMapping->getClass();
            $columns = Schema::getColumnListing((new $class())->getTable());
            $parsers = $relationMapping->getPreSaveRelationParsers()
                ->merge($relationMapping->getPostSaveRelationParsers())
                ->filter(static fn(RelationParserInterface $parser) => $parser->canParseModel($class));

            $files = $seederFiles->filter(
                static fn(SplFileInfo $file) => $file->getFilename() === $relationMapping->getFileName(),
            );
            foreach ($files as $file) {
                foreach (json_decode($file->getContents(), true, 512, JSON_THROW_ON_ERROR) as $modelData) {
                    foreach ($modelData as $key => $value) {
                        if (!is_array($value) || in_array($key, $columns, true)) {
                            continue;
                        }

                        $checkedKeys[$key] = true;
                        $claimed           = $parsers->contains(
                            static fn(RelationParserInterface $parser) => $parser->canParseRelation((string)$key, $value),
                        );
                        if (!$claimed) {
                            $unclaimedKeys[sprintf('%s.%s', $relationMapping->getFileName(), $key)] = true;
                        }
                    }
                }
            }
        }

        // Assert
        $this->assertArrayHasKey('npc_bolstering_whitelists', $checkedKeys);
        $this->assertArrayHasKey('map_icons', $checkedKeys);
        $this->assertSame([], array_keys($unclaimedKeys));
    }
}
