<?php

namespace Tests\Feature\Controller\Compendium;

use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogNpcEventType;
use App\Models\Dungeon;
use App\Models\Enemy;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MapObjectFaction;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcSpell;
use App\Models\Season;
use App\Models\Spell\KnownSpell;
use App\Models\Spell\Spell;
use App\Models\Translation\Translation;
use App\Models\User;
use App\Models\UserReport;
use App\Service\View\RequestViewContextInterface;
use App\Service\View\ViewServiceInterface;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\Feature\Traits\ReadsDungeonSelect;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\Fixtures\Traits\CreatesNpc;
use Tests\Fixtures\Traits\GeneratesRetailCompendiumUrls;
use Tests\TestCases\PublicTestCase;

#[Group('Controller')]
#[Group('Compendium')]
final class NpcCompendiumControllerTest extends PublicTestCase
{
    use GeneratesRetailCompendiumUrls;

    use CreatesDungeon;
    use CreatesNpc;
    use ProvidesDungeon;
    use ReadsDungeonSelect;

    /** A classification_id no npc_classifications row has; a few seeded NPCs carry one like it */
    private const int UNKNOWN_CLASSIFICATION_ID = 999999;

    /** @var array<string, mixed> */
    private array $datatableParams = [
        'draw'    => 1,
        'start'   => 0,
        'length'  => 25,
        'search'  => ['value' => ''],
        'columns' => [
            ['name' => 'name',       'search' => ['value' => ''], 'searchable' => 'true',  'orderable' => 'true'],
            ['name' => 'dungeon_id', 'search' => ['value' => ''], 'searchable' => 'true',  'orderable' => 'true'],
            ['name' => 'spells',     'search' => ['value' => ''], 'searchable' => 'false', 'orderable' => 'false'],
        ],
    ];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::findOrFail(1));
    }

    #[Test]
    public function index_givenNoAuth_returnsOk(): void
    {
        // Arrange
        $this->actingAsGuest();

        // Act
        $response = $this->get(route('npc.compendium.index.dungeon', ['dungeon' => Dungeon::active()->firstOrFail()]));

        // Assert
        $response->assertOk();
    }

    #[Test]
    public function index_givenAdmin_returnsOk(): void
    {
        // Act
        $response = $this->get(route('npc.compendium.index.dungeon', ['dungeon' => Dungeon::active()->firstOrFail()]));

        // Assert
        $response->assertOk();
    }

    #[Test]
    public function index_givenNoDungeonInUrl_redirectsToContextDungeon(): void
    {
        // Arrange
        $dungeon           = Dungeon::active()->firstOrFail();
        $user              = User::findOrFail(1);
        $originalDungeonId = $user->dungeon_id;
        $user->dungeon_id  = $dungeon->id;
        $user->save();

        try {
            // Act
            $response = $this->actingAs(self::freshModel($user))->get(route('npc.compendium.index'));

            // Assert - a 302, not a 301: the target depends on the visitor's own context dungeon
            $response->assertRedirect(route('npc.compendium.index.dungeon', ['dungeon' => $dungeon]));
            $response->assertStatus(302);
        } finally {
            $user->dungeon_id = $originalDungeonId;
            $user->save();
        }
    }

    #[Test]
    public function indexDungeon_givenDungeonOtherThanContextDungeon_rendersThatDungeonAndMakesItTheContext(): void
    {
        // Arrange - two different dungeons, so the URL is provably what decides what is rendered. Both must
        // be ones the filter actually offers, or no option renders as selected and there is nothing to read.
        $user             = User::findOrFail(1);
        $gameVersion      = GameVersion::getUserOrDefaultGameVersion($user);
        $contextDungeon   = $this->dungeonsOfferedByDungeonSelect($gameVersion)->orderBy('id')->firstOrFail();
        $requestedDungeon = $this->dungeonsOfferedByDungeonSelect($gameVersion)->where('id', '!=', $contextDungeon->id)->orderBy('id')->firstOrFail();

        $originalDungeonId = $user->dungeon_id;
        $user->dungeon_id  = $contextDungeon->id;
        $user->save();

        try {
            // Act
            $response = $this->actingAs(self::freshModel($user))->get(route('npc.compendium.index.dungeon', ['dungeon' => $requestedDungeon]));

            // Assert
            $response->assertOk();
            $this->assertSame($requestedDungeon->id, $this->getSelectedDungeonId($response->content()));
            $this->assertSame($requestedDungeon->id, User::findOrFail(1)->dungeon_id);
        } finally {
            $user->dungeon_id = $originalDungeonId;
            $user->save();
        }
    }

    #[Test]
    public function indexDungeon_givenDungeonNotOfferedByTheFilter_stillDrivesTheTableFromTheUrlDungeon(): void
    {
        // Arrange - the dungeon filter only lists dungeons mapped for the visitor's game version, so
        // a dungeon outside it is not among its options. The table must still show the URL's dungeon
        $otherGameVersion = GameVersion::query()
            ->where('id', '!=', GameVersion::getUserOrDefaultGameVersion(User::findOrFail(1))->id)
            ->firstOrFail();
        $dungeon = $this->createDungeon(
            ['active' => true],
            mappingVersionAttributes: ['game_version_id' => $otherGameVersion->id],
        );

        // Act
        $response = $this->get(route('npc.compendium.index.dungeon', ['dungeon' => $dungeon]));

        // Assert
        $response->assertOk();
        $this->assertNoDungeonSelected($response->content());
        $response->assertSee(sprintf('const contextDungeonId = %d;', $dungeon->id), false);
    }

    #[Test]
    public function indexDungeon_givenUnknownDungeonSlug_returnsNotFound(): void
    {
        // Act
        $response = $this->get('/compendium/retail/dungeon/not-a-dungeon/npc');

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    public function index_givenShowSeasons_returnsNoDuplicateDungeonsInSelect(): void
    {
        // Arrange - the duplicate this guards against can only arise for a dungeon that renders in a season
        // optgroup *and* in its expansion's, which `common/dungeon/select` prevents by rejecting the season
        // dungeons from the expansion groups. That branch is skipped whole when the visitor's game version
        // has no seasons, so without these two preconditions "unique" would hold for a reason unrelated to
        // the scenario in the name
        $this->assertTrue(
            (bool)GameVersion::getUserOrDefaultGameVersion(User::findOrFail(1))->has_seasons,
            'The visitor game version has no seasons, so the select never builds the season optgroups this test is about',
        );

        // Sourced exactly as DungeonSelectComposer feeds the blade, next season included: a season seeded
        // ahead of its start date is normal here, and reading only the current one would let the
        // intersection below go empty while the scenario is live through the next
        $region      = app(RequestViewContextInterface::class)->getUserOrDefaultRegion();
        $viewService = app(ViewServiceInterface::class);

        $seasonDungeonIds = collect([
            $viewService->getNextSeasonForRegion($region),
            $viewService->getCurrentSeasonForRegion($region),
        ])->filter()
            ->flatMap(static fn(Season $season) => $season->dungeons->pluck('id'))
            ->unique()
            ->all();

        // Act
        $response = $this->get(route('npc.compendium.index.dungeon', ['dungeon' => Dungeon::active()->firstOrFail()]));

        // Assert
        $response->assertOk();
        $dungeonIds = $this->getOfferedDungeonIds($response->content());

        $this->assertNotEmpty(
            array_intersect($seasonDungeonIds, $dungeonIds),
            'The select rendered no season dungeon, so no dungeon could have landed in two optgroups',
        );
        $this->assertSame(count($dungeonIds), count(array_unique($dungeonIds)), 'Dungeon select contains duplicate dungeon IDs');
    }

    #[Test]
    public function get_givenNoDungeonId_returnsUnprocessableContent(): void
    {
        // Act
        $response = $this->call('GET', route('ajax.npc.compendium.search'), $this->datatableParams, [], [], [
            'HTTP_X-Requested-With' => 'XMLHttpRequest',
        ]);

        // Assert
        $response->assertUnprocessable();
    }

    #[Test]
    public function get_givenDungeonFilter_returnsOnlyNpcsForDungeon(): void
    {
        // Arrange - the endpoint joins npcs through enemies, so a dungeon whose mapping version carries no
        // enemy with an npc returns an empty set and the loop below then asserts nothing at all. Require the
        // property rather than hoping the pick happens to have it
        [$dungeon, $mappingVersion] = $this->findDungeon(
            dungeonActive: true,
            minEnemies:    1,
            resolve:       static fn(Dungeon $dungeon, MappingVersion $mappingVersion) => $mappingVersion->enemies()->whereNotNull('npc_id')->exists() ?: null,
        );

        // Act
        $response = $this->call('GET', route('ajax.npc.compendium.search'), array_merge($this->datatableParams, [
            'dungeon_id' => $dungeon->id,
        ]), [], [], ['HTTP_X-Requested-With' => 'XMLHttpRequest']);

        // Assert
        $response->assertOk();
        $data = $response->json();
        $this->assertArrayHasKey('data', $data);
        $this->assertNotEmpty($data['data'], 'The dungeon filter returned no NPCs, so the check below proves nothing');
        foreach ($data['data'] as $npc) {
            $this->assertTrue(
                Enemy::where('npc_id', $npc['id'])
                    ->where('mapping_version_id', $mappingVersion->id)
                    ->exists(),
            );
        }
    }

    #[Test]
    public function get_givenDungeonFilter_returnsTooltipDataPerNpc(): void
    {
        // Arrange - the datatable builds each NPC link's hover tooltip off this payload (#4096); it
        // is not an appended attribute, so the endpoint has to ask for it explicitly
        [$dungeon, $mappingVersion] = $this->findDungeon(
            dungeonActive: true,
            minEnemies:    1,
            resolve:       static fn(Dungeon $dungeon, MappingVersion $mappingVersion) => $mappingVersion->enemies()->whereNotNull('npc_id')->exists() ?: null,
        );

        // Act
        $response = $this->call('GET', route('ajax.npc.compendium.search'), array_merge($this->datatableParams, [
            'dungeon_id' => $dungeon->id,
        ]), [], [], ['HTTP_X-Requested-With' => 'XMLHttpRequest']);

        // Assert
        $response->assertOk();
        $data = $response->json();
        $this->assertNotEmpty($data['data'], 'The dungeon filter returned no NPCs, so the check below proves nothing');
        foreach ($data['data'] as $npc) {
            $this->assertArrayHasKey('tooltip_data', $npc);
            // The name is the one row every NPC has; everything else is left out when it says nothing
            $this->assertArrayHasKey('name', $npc['tooltip_data']);
        }
    }

    #[Test]
    public function get_givenDungeonWithAClassificationlessNpc_returnsOk(): void
    {
        // Arrange - an NPC of our own whose classification_id matches no npc_classifications row, mapped as an
        // enemy on an active dungeon's current mapping version. Building its tooltip reads that relation, so this
        // is what proves the payload survives a null one.
        [$dungeon, $mappingVersion] = $this->findDungeon(dungeonActive: true, minEnemies: 1);
        $npc                        = $this->createNpcInDatabase(['classification_id' => self::UNKNOWN_CLASSIFICATION_ID]);
        $enemy                      = null;

        try {
            $enemy = $this->createEnemyOfNpcOnMappingVersion($npc, $mappingVersion);

            // Act - a page long enough to reach it: the endpoint orders by classification_id descending,
            // so an NPC whose classification does not resolve sorts to the very end of the dungeon
            $response = $this->call('GET', route('ajax.npc.compendium.search'), array_merge($this->datatableParams, [
                'dungeon_id' => $dungeon->id,
                'length'     => 500,
            ]), [], [], ['HTTP_X-Requested-With' => 'XMLHttpRequest']);

            // Assert
            $response->assertOk();

            $rowsById = array_column($response->json()['data'], null, 'id');

            $this->assertArrayHasKey($npc->id, $rowsById, 'The response did not carry the classificationless NPC, so it proves nothing');
            $this->assertArrayNotHasKey('classification', $rowsById[$npc->id]['tooltip_data']);
        } finally {
            $enemy?->delete();
        }
    }

    /**
     * Enemy is mapping-versioned data, so the row is cloned off an existing enemy of the same version to satisfy
     * every column the map expects, and only the npc is ours.
     */
    private function createEnemyOfNpcOnMappingVersion(Npc $npc, MappingVersion $mappingVersion): Enemy
    {
        /** @var Enemy $templateEnemy */
        $templateEnemy = $mappingVersion->enemies()->firstOrFail();

        return Enemy::query()->create([
            'mapping_version_id' => $mappingVersion->id,
            'floor_id'           => $templateEnemy->floor_id,
            'npc_id'             => $npc->id,
            'faction'            => $templateEnemy->faction,
            'required'           => false,
            'skippable'          => false,
            'hyper_respawn'      => false,
            'lat'                => $templateEnemy->lat,
            'lng'                => $templateEnemy->lng,
        ]);
    }

    #[Test]
    public function get_givenNonExistentDungeonId_returnsUnprocessableContent(): void
    {
        // Arrange — dungeon_id = -1 does not exist in the dungeons table
        $params = array_merge($this->datatableParams, ['dungeon_id' => -1]);

        // Act
        $response = $this->call('GET', route('ajax.npc.compendium.search'), $params, [], [], [
            'HTTP_X-Requested-With' => 'XMLHttpRequest',
        ]);

        // Assert
        $response->assertUnprocessable();
    }

    #[Test]
    public function show_givenValidNpc_returnsOk(): void
    {
        // Arrange
        $npc = Npc::with('classification')->first();
        $this->assertNotNull($npc);

        // Act
        $response = $this->get(route('npc.compendium.show', $npc));

        // Assert
        $response->assertOk();
        $response->assertSeeText(__($npc->name));
    }

    #[Test]
    public function show_givenNpcAssignedABlockedSpell_leavesTheBlockedSpellOut(): void
    {
        // Arrange
        $npc            = Npc::with('classification')->firstOrFail();
        $blockedSpellId = KnownSpell::MeerahsJukebox->value;
        $otherSpell     = Spell::query()
            ->where('hidden_on_map', false)
            ->where('id', '!=', $blockedSpellId)
            ->whereNotIn('id', NpcSpell::query()->where('npc_id', $npc->id)->select('spell_id'))
            ->firstOrFail();

        DB::beginTransaction();
        DB::connection('combatlog')->beginTransaction();

        try {
            foreach ([$blockedSpellId, $otherSpell->id] as $spellId) {
                NpcSpell::create(['npc_id' => $npc->id, 'spell_id' => $spellId]);
                CombatLogNpcEvent::create([
                    'npc_id'          => $npc->id,
                    'event_type'      => CombatLogNpcEventType::SpellAssigned,
                    'model_class'     => Spell::class,
                    'model_id'        => $spellId,
                    'combat_log_path' => '/tmp/test.log',
                ]);
            }

            // Act
            $response = $this->get(route('npc.compendium.show', $npc));

            // Assert
            $response->assertOk();
            $response->assertViewHas('npc', static fn(Npc $viewNpc) => $viewNpc->spells->contains('id', $otherSpell->id) &&
                !$viewNpc->spells->contains('id', $blockedSpellId));
            $response->assertViewHas('eventFeed', static fn($eventFeed) => $eventFeed->contains('model_id', $otherSpell->id) &&
                !$eventFeed->contains('model_id', $blockedSpellId));
        } finally {
            DB::rollBack();
            DB::connection('combatlog')->rollBack();
        }
    }

    #[Test]
    public function show_givenValidNpc_seesWowheadLink(): void
    {
        // Arrange
        $npc = Npc::with('classification')->first();
        $this->assertNotNull($npc);

        // Act
        $response = $this->get(route('npc.compendium.show', $npc));

        // Assert
        $response->assertOk();
        $response->assertSee($npc->wowhead_url, false);
    }

    #[Test]
    public function show_givenAdmin_countsOpenUserReportsOnce(): void
    {
        $userReport = null;

        try {
            // Arrange - an open report, so the admin nav renders its badge
            $npc        = Npc::with('classification')->firstOrFail();
            $userReport = UserReport::create([
                'model_id'    => $npc->id,
                'model_class' => Npc::class,
                'user_id'     => 1,
                'username'    => 'admin',
                'category'    => 'other',
                'message'     => 'Test report',
                'contact_ok'  => false,
                'status'      => 0,
            ]);
            $numOpenUserReports = UserReport::query()->where('status', 0)->count();

            /** @var array<int, string> $userReportQueries */
            $userReportQueries = [];
            DB::listen(static function (QueryExecuted $query) use (&$userReportQueries): void {
                if (str_contains($query->sql, 'from `user_reports`')) {
                    $userReportQueries[] = $query->sql;
                }
            });

            // Act
            $response = $this->get(route('npc.compendium.show', $npc));

            // Assert
            $response->assertOk();
            $this->assertCount(1, $userReportQueries, 'The open user report count must be queried once per request, not once per rendered view');
            $response->assertSee(sprintf('<span class="badge text-bg-warning rounded-pill">%d</span>', $numOpenUserReports), false);
        } finally {
            $userReport?->delete();
        }
    }

    #[Test]
    public function show_givenCorrectSlug_returnsOk(): void
    {
        // Arrange
        $npc = Npc::with('classification')->first();
        $this->assertNotNull($npc);

        // Act
        $response = $this->get(route('npc.compendium.show', $npc));

        // Assert
        $response->assertOk();
    }

    #[Test]
    public function show_givenClassificationlessNpc_returnsOk(): void
    {
        // Arrange - an NPC of our own whose classification_id matches no npc_classifications row; the header
        // partial reads that relation directly, unlike the ajax endpoint's tooltip_data, so this is what proves
        // the page survives a null one.
        $npc = $this->createNpcInDatabase(['classification_id' => self::UNKNOWN_CLASSIFICATION_ID]);

        // Act
        $response = $this->get(route('npc.compendium.show', $npc));

        // Assert
        $response->assertOk();
    }

    #[Test]
    public function show_givenIdOnly_redirectsToCanonicalUrl(): void
    {
        // Arrange
        $npc = Npc::first();
        $this->assertNotNull($npc);

        // Act
        $response = $this->get(sprintf('/compendium/retail/npc/%d', $npc->id));

        // Assert
        $response->assertRedirect(route('npc.compendium.show', $npc));
        $response->assertStatus(301);
    }

    #[Test]
    public function show_givenWrongSlug_redirectsToCanonicalUrl(): void
    {
        // Arrange
        $npc = Npc::first();
        $this->assertNotNull($npc);

        // Act
        $response = $this->get(sprintf('/compendium/retail/npc/%d-wrong-slug', $npc->id));

        // Assert
        $response->assertRedirect(route('npc.compendium.show', $npc));
        $response->assertStatus(301);
    }

    #[Test]
    public function show_givenInvalidNpc_returnsNotFound(): void
    {
        // Act
        $response = $this->get(route('npc.compendium.show', ['npc' => 0]));

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    public function get_givenNameSearch_returnsValidResponse(): void
    {
        // Arrange
        $dungeon = Dungeon::active()->first();
        self::assertNotNull($dungeon);
        $params                    = array_merge($this->datatableParams, ['dungeon_id' => $dungeon->id]);
        $params['search']['value'] = 'a';

        // Act
        $response = $this->call('GET', route('ajax.npc.compendium.search'), $params, [], [], [
            'HTTP_X-Requested-With' => 'XMLHttpRequest',
        ]);

        // Assert
        $response->assertOk();
        $data = $response->json();
        $this->assertArrayHasKey('data', $data);
        $this->assertArrayHasKey('recordsTotal', $data);
    }

    #[Test]
    #[DataProvider('localizedNpcNameProvider')]
    public function get_givenNonEnglishLocale_returnsNpcNameInThatLocaleOrEnglish(string $localizedName, string $expectedName): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(dungeonActive: true, minEnemies: 1);
        $nameKey                    = sprintf('npcs.test_%d', random_int(100_000_000, 999_999_999));
        $npc                        = $this->createNpcInDatabase(['name' => $nameKey]);
        $enemy                      = null;
        $translations               = collect();

        try {
            $translations->push(Translation::create(['locale' => 'en_US', 'key' => $nameKey, 'translation' => 'English Npc Name']));
            $translations->push(Translation::create(['locale' => 'de_DE_ai', 'key' => $nameKey, 'translation' => $localizedName]));
            $enemy = $this->createEnemyOfNpcOnMappingVersion($npc, $mappingVersion);

            // Act
            $response = $this->call('GET', route('ajax.npc.compendium.search'), array_merge($this->datatableParams, [
                'dungeon_id' => $dungeon->id,
                'length'     => 500,
                'lang'       => 'de_DE_ai',
            ]), [], [], ['HTTP_X-Requested-With' => 'XMLHttpRequest']);

            // Assert
            $response->assertOk();
            /** @var list<array<string, mixed>> $rows */
            $rows  = $response->json('data');
            $names = array_column($rows, 'name', 'id');
            $this->assertArrayHasKey($npc->id, $names);
            $this->assertSame($expectedName, $names[$npc->id]);
        } finally {
            $enemy?->delete();
            Translation::query()->whereIn('id', $translations->pluck('id'))->delete();
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function localizedNpcNameProvider(): array
    {
        return [
            'translated'   => ['Deutscher Npc-Name', 'Deutscher Npc-Name'],
            'untranslated' => ['', 'English Npc Name'],
        ];
    }

    #[Test]
    public function get_givenNonEnglishLocaleAndEnglishNameSearch_findsNpc(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(dungeonActive: true, minEnemies: 1);
        $nameKey                    = sprintf('npcs.test_%d', random_int(100_000_000, 999_999_999));
        $npc                        = $this->createNpcInDatabase(['name' => $nameKey]);
        $enemy                      = null;
        $translations               = collect();

        try {
            $translations->push(Translation::create(['locale' => 'en_US', 'key' => $nameKey, 'translation' => 'Xyzzy English Npc Name']));
            $translations->push(Translation::create(['locale' => 'de_DE_ai', 'key' => $nameKey, 'translation' => 'Deutscher Npc-Name']));
            $enemy = $this->createEnemyOfNpcOnMappingVersion($npc, $mappingVersion);

            $params                    = array_merge($this->datatableParams, ['dungeon_id' => $dungeon->id, 'lang' => 'de_DE_ai']);
            $params['search']['value'] = 'Xyzzy English';

            // Act
            $response = $this->call('GET', route('ajax.npc.compendium.search'), $params, [], [], ['HTTP_X-Requested-With' => 'XMLHttpRequest']);

            // Assert
            $response->assertOk();
            $this->assertSame([$npc->id], array_column($response->json('data'), 'id'));
            $this->assertSame('Deutscher Npc-Name', $response->json('data.0.name'));
        } finally {
            $enemy?->delete();
            Translation::query()->whereIn('id', $translations->pluck('id'))->delete();
        }
    }

    #[Test]
    public function get_givenNonEnglishLocaleAndDungeonWithoutTranslation_showsAndFindsEnglishDungeonName(): void
    {
        // Arrange
        $dungeonNameKey = sprintf('dungeons.test_%d', random_int(100_000_000, 999_999_999));
        $dungeon        = $this->createDungeon(['active' => true, 'name' => $dungeonNameKey]);
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion);
        $npc          = $this->createNpcInDatabase();
        $enemy        = null;
        $translations = collect();

        try {
            $translations->push(Translation::create(['locale' => 'en_US', 'key' => $dungeonNameKey, 'translation' => 'Xyzzy English Dungeon']));
            $translations->push(Translation::create(['locale' => 'de_DE_ai', 'key' => $dungeonNameKey, 'translation' => '']));
            $enemy = Enemy::query()->create([
                'mapping_version_id' => $mappingVersion->id,
                'floor_id'           => $dungeon->floors()->firstOrFail()->id,
                'npc_id'             => $npc->id,
                'faction'            => MapObjectFaction::Any,
                'required'           => false,
                'skippable'          => false,
                'hyper_respawn'      => false,
                'lat'                => -100,
                'lng'                => 100,
            ]);

            $params                    = array_merge($this->datatableParams, ['dungeon_id' => $dungeon->id, 'lang' => 'de_DE_ai']);
            $params['search']['value'] = 'Xyzzy English Dungeon';

            // Act
            $response = $this->call('GET', route('ajax.npc.compendium.search'), $params, [], [], ['HTTP_X-Requested-With' => 'XMLHttpRequest']);

            // Assert
            $response->assertOk();
            $this->assertSame([$npc->id], array_column($response->json('data'), 'id'));
            $this->assertSame('Xyzzy English Dungeon', $response->json('data.0.dungeon_names'));
        } finally {
            $enemy?->delete();
            Translation::query()->whereIn('id', $translations->pluck('id'))->delete();
        }
    }

    #[Test]
    #[DataProvider('localizedNpcNameProvider')]
    public function show_givenNonEnglishLocale_rendersNpcNameInThatLocaleOrEnglish(string $localizedName, string $expectedName): void
    {
        // Arrange
        $nameKey = sprintf('npcs.%d', random_int(100_000_000, 999_999_999));
        app('translator')->addLines([$nameKey => 'English Npc Name'], 'en_US');
        app('translator')->addLines([$nameKey => $localizedName], 'de_DE_ai');
        $npc = $this->createNpcInDatabase(['name' => $nameKey]);
        // The canonical slug is the name in the visitor's locale, so the URL is built in that locale too
        app()->setLocale('de_DE_ai');
        $url = route('npc.compendium.show', ['npc' => $npc, 'lang' => 'de_DE_ai']);

        // Act
        $response = $this->get($url);

        // Assert
        $response->assertOk();
        $response->assertSee(sprintf('<h1 class="h2 compendium_identity_title">%s</h1>', $expectedName), false);
    }
}
