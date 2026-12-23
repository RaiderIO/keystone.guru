<?php

namespace Tests\Feature\View\Common\Group;

use App\Features\BattleNetCharacters;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Laratrust\Role;
use App\Models\User;
use App\Models\UserBattleNetAccount;
use App\Models\UserCharacter;
use App\Models\UserIpAddress;
use Illuminate\Testing\TestResponse;
use Laravel\Pennant\Feature;
use Override;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;

#[Group('BattleNet')]
#[Group('View')]
final class CompositionCharacterPickerTest extends PublicTestCase
{
    use ProvidesDungeon;

    /** @var list<User> */
    private array $users = [];

    private ?DungeonRoute $dungeonRoute = null;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Feature::define(BattleNetCharacters::class, true);
    }

    #[Override]
    protected function tearDown(): void
    {
        $this->dungeonRoute?->delete();

        foreach ($this->users as $user) {
            UserIpAddress::query()->where('user_id', $user->id)->delete();
            $user->delete();
        }

        parent::tearDown();
    }

    #[Test]
    public function createRouteForm_givenListedCharacters_offersThemForEveryPartyMember(): void
    {
        // Arrange
        $user     = $this->createUser();
        $account  = $this->createAccount($user);
        $lower    = $this->createCharacter($account, ['name' => 'Aggramar', 'level' => 84]);
        $highest  = $this->createCharacter($account, ['name' => 'Zuljin', 'level' => 90]);
        $lowLevel = $this->createCharacter($account, ['name' => 'Bankalt', 'level' => 12]);
        $stranger = $this->createCharacter($this->createAccount($this->createUser()), ['name' => 'Garrosh', 'level' => 90]);

        // Act
        $response = $this->getCreateRouteForm($user);

        // Assert
        $this->assertPickerShown($response);
        $this->assertSame([
            $this->toPartyCharacter($highest),
            $this->toPartyCharacter($lower),
        ], $this->getOfferedCharacters($response));
        $response->assertDontSee($lowLevel->name);
        $response->assertDontSee($stranger->name);
    }

    #[Test]
    public function editRoute_givenARouteOfSomeoneElse_offersTheCharactersOfTheViewer(): void
    {
        // Arrange
        $author          = $this->createUser();
        $authorCharacter = $this->createCharacter($this->createAccount($author), ['name' => 'Garrosh']);
        $viewer          = $this->createUser();
        $viewerCharacter = $this->createCharacter($this->createAccount($viewer), ['name' => 'Zuljin']);
        $dungeonRoute    = $this->createSandboxRoute($author);

        // Act
        $response = $this->actingAs($viewer)->followingRedirects()->get($this->getEditUrl($dungeonRoute));

        // Assert
        $this->assertPickerShown($response);
        $this->assertSame([$this->toPartyCharacter($viewerCharacter)], $this->getOfferedCharacters($response));
        $response->assertDontSee($authorCharacter->name);
    }

    #[Test]
    public function editRoute_givenAGuest_showsNoPicker(): void
    {
        // Arrange
        $author          = $this->createUser();
        $authorCharacter = $this->createCharacter($this->createAccount($author), ['name' => 'Garrosh']);
        $dungeonRoute    = $this->createSandboxRoute($author);

        // Act
        $response = $this->followingRedirects()->get($this->getEditUrl($dungeonRoute));

        // Assert
        $this->assertNoPickerShown($response);
        $response->assertDontSee($authorCharacter->name);
    }

    #[Test]
    public function createRouteForm_givenNoListedCharacters_showsNoPicker(): void
    {
        // Arrange
        $user = $this->createUser();
        $this->createCharacter($this->createAccount($user), ['level' => 12]);

        // Act
        $response = $this->getCreateRouteForm($user);

        // Assert
        $this->assertNoPickerShown($response);
    }

    #[Test]
    public function createRouteForm_givenTheFeatureOff_showsNoPicker(): void
    {
        // Arrange
        Feature::define(BattleNetCharacters::class, false);
        $user = $this->createUser();
        $this->createCharacter($this->createAccount($user));

        // Act
        $response = $this->getCreateRouteForm($user);

        // Assert
        $this->assertNoPickerShown($response);
    }

    #[Test]
    public function createRouteForm_givenANameWithHtml_escapesItInTheScript(): void
    {
        // Arrange
        $user = $this->createUser();
        $this->createCharacter($this->createAccount($user), ['name' => '</script><b>x']);

        // Act
        $response = $this->getCreateRouteForm($user);

        // Assert
        $this->assertSame('</script><b>x', $this->getOfferedCharacters($response)[0]['name']);
        $response->assertDontSee('</script><b>x', false);
    }

    /** @param TestResponse<Response> $response */
    private function assertPickerShown(TestResponse $response): void
    {
        $response->assertOk();
        $this->assertSame(config('keystoneguru.party_size'), $this->countPickers($response));
        $response->assertSee(__('view_common.group.composition.character_help'));
    }

    /** @param TestResponse<Response> $response */
    private function assertNoPickerShown(TestResponse $response): void
    {
        $response->assertOk();
        $this->assertSame([], $this->getOfferedCharacters($response));
        $this->assertSame(0, $this->countPickers($response));
        $response->assertDontSee(__('view_common.group.composition.character_help'));
    }

    /** @param TestResponse<Response> $response */
    private function countPickers(TestResponse $response): int
    {
        return substr_count((string)$response->getContent(), 'selectpicker characterselect"');
    }

    /**
     * @param TestResponse<Response> $response
     *
     * @return list<array<string, mixed>> The characters in the options of the composition's inline code.
     */
    private function getOfferedCharacters(TestResponse $response): array
    {
        $found = preg_match("/'common\\/group\\/composition', (\\{.*\\})\\);/", (string)$response->getContent(), $matches);
        $this->assertSame(1, $found, 'The party composition is not on the page');

        return json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR)['characters'];
    }

    /**
     * @return array<string, mixed>
     */
    private function toPartyCharacter(UserCharacter $userCharacter): array
    {
        return [
            'id'                 => $userCharacter->id,
            'name'               => $userCharacter->name,
            'level'              => $userCharacter->level,
            'realm'              => $userCharacter->realm_name,
            'region'             => 'gameserverregions.eu',
            'character_class_id' => $userCharacter->character_class_id,
            'character_race_id'  => $userCharacter->character_race_id,
        ];
    }

    private function createUser(): User
    {
        $user          = User::factory()->create(['legal_agreed' => true]);
        $this->users[] = $user;
        $user->addRole(Role::ROLE_USER);

        return $user;
    }

    private function createAccount(User $user): UserBattleNetAccount
    {
        return UserBattleNetAccount::factory()->create(['user_id' => $user->id]);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createCharacter(UserBattleNetAccount $account, array $attributes = []): UserCharacter
    {
        return UserCharacter::factory()->forAccount($account)->create($attributes);
    }

    /** A sandbox route, which anyone may edit. */
    private function createSandboxRoute(User $author): DungeonRoute
    {
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: false, dungeonActive: true, requireDefaultFloor: true);

        return $this->dungeonRoute = DungeonRoute::factory()->create([
            'author_id'          => $author->id,
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'expires_at'         => now()->addDay(),
        ]);
    }

    /** @return TestResponse<Response> */
    private function getCreateRouteForm(User $user): TestResponse
    {
        return $this->actingAs($user)->get(
            route('ajax.view', ['view' => 'common.modal.createroute']),
            ['X-Requested-With' => 'XMLHttpRequest'],
        );
    }

    private function getEditUrl(DungeonRoute $dungeonRoute): string
    {
        return route('dungeonroute.edit', [
            'dungeon'      => $dungeonRoute->dungeon,
            'dungeonroute' => $dungeonRoute,
            'title'        => $dungeonRoute->getTitleSlug(),
        ]);
    }
}
