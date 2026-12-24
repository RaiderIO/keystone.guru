<?php

namespace Tests\Feature\Controller;

use App\Models\Dungeon;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MappingVersion;
use Illuminate\Support\Facades\Cache;
use Override;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group(Tier::FULL)]
final class JavascriptControllerTest extends PublicTestCase
{
    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        // RemembersToFile writes to the `tmp_file` file store, which survives between test runs.
        Cache::store('tmp_file')->flush();
    }

    #[Test]
    public function mapContextStaticData_givenAllowedLocale_returnsOk(): void
    {
        // Act
        $response = $this->get(route('js.mapcontext.static', ['locale' => 'en_US']));

        // Assert
        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/javascript; charset=UTF-8');
        $this->assertStringStartsWith('let mapContextStaticData = {', (string)$response->getContent());
    }

    #[Test]
    public function mapContextStaticData_givenDisallowedLocale_returnsNotFound(): void
    {
        // Act - the {locale} route parameter is not otherwise validated, so an arbitrary string
        // must not be allowed to mint its own cache entry (or reach the raw locale SQL comparison
        // in MapContextStaticData::toArray()).
        $response = $this->get(route('js.mapcontext.static', ['locale' => 'not_a_real_locale']));

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    public function mapContextDungeonData_givenDungeon_returnsThatDungeonsNpcs(): void
    {
        // Arrange
        $dungeon = Dungeon::query()->whereHas('npcs')->orderBy('id')->firstOrFail();
        $npcIds  = $dungeon->npcs()->pluck('npcs.id')->sort()->values()->all();

        // Act
        $response = $this->get(route('js.mapcontext.dungeon_data', [
            'dungeon' => $dungeon,
            'locale'  => 'en_US',
        ]));

        // Assert
        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/javascript; charset=UTF-8');
        $data = $this->decodeJavascriptAssignment('mapContextDungeonData', (string)$response->getContent());
        $this->assertEqualsCanonicalizing($npcIds, array_column($data['dungeonNpcs'], 'id'));
    }

    #[Test]
    public function mapContextMappingVersionData_givenMappingVersion_returnsThatMappingVersionsEnemies(): void
    {
        // Arrange
        $mappingVersion = MappingVersion::query()->whereHas('enemies')->orderByDesc('id')->firstOrFail();
        $dungeon        = $mappingVersion->dungeon;
        $enemyIds       = $mappingVersion->enemies()->pluck('id')->all();

        // Act
        $response = $this->get(route('js.mapcontext.mapping_version_data', [
            'dungeon'        => $dungeon,
            'mappingVersion' => $mappingVersion,
            'mapFacadeStyle' => MapFacadeStyle::SplitFloors->value,
        ]));

        // Assert
        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/javascript; charset=UTF-8');
        $data = $this->decodeJavascriptAssignment('mapContextMappingVersionData', (string)$response->getContent());
        $this->assertNotEmpty($enemyIds);
        $this->assertEqualsCanonicalizing($enemyIds, array_column($data['dungeon']['enemies'], 'id'));
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJavascriptAssignment(string $variable, string $content): array
    {
        $prefix = sprintf('let %s = ', $variable);
        $this->assertStringStartsWith($prefix, $content);

        return json_decode(rtrim(substr($content, strlen($prefix)), ';'), true, flags: JSON_THROW_ON_ERROR);
    }
}
