<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\CharacterClassSpecialization;
use App\Models\GameServerRegion;
use App\Models\PublishedState;
use App\Models\Team;
use App\Models\Team\TeamAssignedRoute;
use App\Models\Team\TeamLineup;
use App\Models\Team\TeamLineupSlot;
use App\Models\Team\TeamUserRole;
use App\Models\User;
use App\Service\Season\SeasonServiceInterface;
use Dom\HTMLDocument;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Fixtures\Traits\CreatesTeam;
use Tests\TestCases\AjaxPublicTestCase;

#[Group('Controller')]
#[Group('Team')]
#[Group('TeamLineup')]
final class AjaxTeamLineupControllerTest extends AjaxPublicTestCase
{
    use CreatesTeam;

    private const string GUEST = 'guest';

    private const string OUTSIDER = 'outsider';

    private const string SITE_ADMIN = 'site admin';

    private Team $team;

    private CharacterClassSpecialization $tank;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->team = $this->createTeam();
        $this->tank = CharacterClassSpecialization::query()
            ->whereIn('specialization_id', CharacterClassSpecialization::TANK_SPECIALIZATION_IDS)
            ->firstOrFail();
    }

    #[Test]
    #[DataProvider('manageProvider')]
    public function store_givenActor_returnsExpectedStatus(string $actor, bool $allowed, int $deniedStatus): void
    {
        // Arrange
        $this->actAs($actor);

        // Act
        $response = $this->postJson($this->url(), $this->body());

        // Assert
        $response->assertStatus($allowed ? 201 : $deniedStatus);
        $this->assertSame($allowed ? ['New name'] : [], $this->team->lineups()->pluck('name')->all());
    }

    #[Test]
    #[DataProvider('manageProvider')]
    public function update_givenActor_returnsExpectedStatus(string $actor, bool $allowed, int $deniedStatus): void
    {
        // Arrange
        $lineup = $this->lineup($this->team);
        $this->actAs($actor);

        // Act
        $response = $this->putJson($this->url($lineup), $this->body());

        // Assert
        $response->assertStatus($allowed ? 200 : $deniedStatus);
        $this->assertSame($allowed ? 'New name' : 'Old name', $lineup->fresh()?->name);
    }

    #[Test]
    #[TestWith(['nothing', 200])]
    #[TestWith(['name', 409])]
    #[TestWith(['slot', 409])]
    public function update_givenWhatAnotherModeratorChangedSinceTheDialogOpened_returnsConflictWhenAnythingDid(string $changed, int $status): void
    {
        // Arrange
        $member = $this->createTeamUser($this->team, TeamUserRole::Member);
        $lineup = $this->lineup($this->team);
        $this->actAs(TeamUserRole::Moderator->value);
        $version = $this->putJson($this->url($lineup), $this->body())->assertOk()->json('data.version');
        $theirs  = match ($changed) {
            'name'  => array_merge($this->body(), ['name' => 'Their name']),
            'slot'  => $this->body(['user_id' => $member->id]),
            default => $this->body(),
        };
        $this->putJson($this->url($lineup), $theirs)->assertOk();

        // Act
        $response = $this->putJson($this->url($lineup), array_merge($this->body(), ['name' => 'My name', 'version' => $version]));

        // Assert
        $response->assertStatus($status);
        $lineup->refresh();
        $this->assertSame($status === 200 ? 'My name' : $theirs['name'], $lineup->name);
        $this->assertSame($changed === 'slot' ? $member->id : null, $lineup->slots->firstOrFail()->user_id);
        if ($status === 409) {
            $response->assertJsonPath('message', __('services.team.lineup.outdated'));
        }
    }

    #[Test]
    #[DataProvider('manageProvider')]
    public function delete_givenActor_returnsExpectedStatus(string $actor, bool $allowed, int $deniedStatus): void
    {
        // Arrange
        $lineup = $this->lineup($this->team);
        $this->actAs($actor);

        // Act
        $response = $this->deleteJson($this->url($lineup));

        // Assert
        $response->assertStatus($allowed ? 204 : $deniedStatus);
        $this->assertSame($allowed ? 0 : 1, $this->team->lineups()->count());
    }

    #[Test]
    #[DataProvider('manageProvider')]
    public function reorder_givenActor_returnsExpectedStatus(string $actor, bool $allowed, int $deniedStatus): void
    {
        // Arrange
        $first  = $this->lineup($this->team);
        $second = $this->lineup($this->team);
        $this->actAs($actor);

        // Act
        $response = $this->putJson($this->orderUrl(), ['lineups' => [$second->id, $first->id]]);

        // Assert
        $response->assertStatus($allowed ? 204 : $deniedStatus);
        $this->assertSame($allowed ? [2, 1] : [0, 0], [$first->fresh()?->position, $second->fresh()?->position]);
    }

    #[Test]
    #[DataProvider('manageProvider')]
    public function index_givenActor_returnsTheLineupsOrExpectedStatus(string $actor, bool $allowed, int $deniedStatus): void
    {
        // Arrange
        $lineup = $this->lineup($this->team);
        $lineup->update(['name' => '<b>Bold</b>']);
        $this->lineup($this->createTeam());
        $this->actAs($actor);

        // Act
        $response = $this->getJson($this->url());

        // Assert
        $response->assertStatus($allowed ? 200 : $deniedStatus);
        $this->assertSame($allowed ? 1 : 0, substr_count((string)$response->getContent(), 'data-lineup='));
        $this->assertSame($allowed, str_contains((string)$response->getContent(), '&lt;b&gt;Bold&lt;/b&gt;</h3>'));
    }

    #[Test]
    public function index_givenAMemberWhoJustJoined_returnsThemNextToTheLineups(): void
    {
        // Arrange
        $this->actAs(TeamUserRole::Moderator->value);
        $this->getJson($this->url())->assertOk();
        $member = $this->createTeamUser($this->team, TeamUserRole::Member);

        // Act
        $response = $this->getJson($this->url());

        // Assert
        $content = HTMLDocument::createFromString((string)$response->getContent(), LIBXML_NOERROR)->querySelector('.team_lineups_content');
        $members = json_decode((string)$content?->getAttribute('data-members'), true);
        $this->assertCount(2, $members);
        $this->assertContains(['userId' => $member->id, 'name' => $member->name], $members);
    }

    /**
     * @return array<string, array{0: string, 1: bool, 2: int}>
     */
    public static function manageProvider(): array
    {
        return [
            'guest'        => [self::GUEST, false, 401],
            'not in team'  => [self::OUTSIDER, false, 403],
            'member'       => [TeamUserRole::Member->value, false, 403],
            'collaborator' => [TeamUserRole::Collaborator->value, false, 403],
            'moderator'    => [TeamUserRole::Moderator->value, true, 403],
            'admin'        => [TeamUserRole::Admin->value, true, 403],
            'site admin'   => [self::SITE_ADMIN, true, 403],
        ];
    }

    #[Test]
    public function store_givenAMemberInTheTanksSlot_returnsTheLineup(): void
    {
        // Arrange
        $member = $this->createTeamUser($this->team, TeamUserRole::Member);
        $this->actAs(TeamUserRole::Moderator->value);

        // Act
        $response = $this->postJson($this->url(), $this->body(['user_id' => $member->id]));

        // Assert
        $response->assertCreated()->assertJsonPath('data.slots', [[
            'position'                          => TeamLineupSlot::POSITION_TANK,
            'character_class_id'                => $this->tank->character_class_id,
            'character_class_specialization_id' => $this->tank->id,
            'user_id'                           => $member->id,
        ]]);
    }

    #[Test]
    public function store_givenALineupToStartWith_returnsHowManyOfItsRoutesTheNewOneGot(): void
    {
        // Arrange
        $this->actAs(TeamUserRole::Moderator->value);
        $source = $this->lineupWithAssignedRoute($this->team);
        TeamAssignedRoute::factory()
            ->forDungeonRoute($this->createTeamDungeonRoute($this->team, $this->dungeonId(1), ['published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED]]))
            ->create(['team_lineup_id' => $source->id, 'level_min' => 5, 'level_max' => 10]);
        $list = $this->getJson($this->url())->assertOk();

        // Act
        $response = $this->postJson($this->url(), array_merge($this->body(), ['routes_from_lineup_id' => $source->id]));

        // Assert
        $response->assertCreated()->assertJsonPath('copied_routes', ['copied' => 1, 'left_out' => 1]);
        $this->assertSame(1, TeamAssignedRoute::query()->where('team_lineup_id', $response->json('data.id'))->count());
        $item = HTMLDocument::createFromString((string)$list->getContent(), LIBXML_NOERROR)->querySelector('.team_lineups_item');
        $this->assertSame(['2', '1'], [$item?->getAttribute('data-assigned-routes'), $item?->getAttribute('data-copyable-routes')]);
    }

    #[Test]
    public function store_givenALineupOfAnotherTeamToStartWith_returnsUnprocessable(): void
    {
        $this->assertStoreRefused('routes_from_lineup_id', array_merge($this->body(), [
            'routes_from_lineup_id' => $this->lineupWithAssignedRoute($this->createTeam())->id,
        ]));
    }

    #[Test]
    public function store_givenATeamWithAsManyLineupsAsItCanHave_returnsUnprocessableUntilOneIsDeleted(): void
    {
        // Arrange
        $lineups = TeamLineup::factory()->count(TeamLineup::MAX_PER_TEAM)->create(['team_id' => $this->team->id]);
        $this->actAs(TeamUserRole::Moderator->value);

        // Act
        $refused = $this->postJson($this->url(), $this->body());
        $count   = $this->team->lineups()->count();
        $lineups->firstOrFail()->delete();
        $accepted = $this->postJson($this->url(), $this->body());

        // Assert
        $refused->assertUnprocessable()
            ->assertJsonPath('message', __('services.team.lineup.limit_reached', ['max' => TeamLineup::MAX_PER_TEAM]));
        $this->assertSame(TeamLineup::MAX_PER_TEAM, $count);
        $accepted->assertCreated();
    }

    #[Test]
    public function reorder_givenMoreLineupsThanATeamCanHave_returnsUnprocessableWithoutLookingThemUp(): void
    {
        // Arrange
        $this->actAs(TeamUserRole::Moderator->value);
        DB::enableQueryLog();

        // Act
        $response = $this->putJson($this->orderUrl(), ['lineups' => range(1, TeamLineup::MAX_PER_TEAM + 1)]);

        // Assert
        $queries = array_column(DB::getQueryLog(), 'query');
        DB::disableQueryLog();
        $this->assertSame(['lineups'], array_keys($response->assertUnprocessable()->json('errors')));
        $this->assertNotEmpty($queries);
        $this->assertSame([], preg_grep('/`team_lineups`/', $queries));
    }

    #[Test]
    public function store_givenAUserWhoIsNotInTheTeam_returnsUnprocessable(): void
    {
        // Arrange
        $outsider = $this->createTeamUser($this->team, null);

        // Act & Assert
        $this->assertStoreRefused('slots.0', $this->body(['user_id' => $outsider->id]));
    }

    #[Test]
    public function store_givenNoTank_returnsUnprocessable(): void
    {
        $this->assertStoreRefused('slots', $this->body(['position' => 2]));
    }

    #[Test]
    public function store_givenAPositionThatDoesNotExist_returnsUnprocessable(): void
    {
        $this->assertStoreRefused('slots.0.position', $this->body(['position' => 6]));
    }

    #[Test]
    public function store_givenTheSamePositionTwice_returnsUnprocessable(): void
    {
        // Arrange
        $body            = $this->body();
        $body['slots'][] = $body['slots'][0];

        // Act & Assert
        $this->assertStoreRefused('slots.1.position', $body, ['slots.0.position']);
    }

    #[Test]
    #[DataProvider('scopedMethodProvider')]
    public function change_givenLineupOfAnotherTeam_returnsNotFound(string $method): void
    {
        // Arrange
        $otherLineup = $this->lineup($this->createTeam());
        $this->actAs(TeamUserRole::Admin->value);

        // Act
        $response = $this->json($method, $this->url($otherLineup), $this->body());

        // Assert
        $response->assertNotFound();
        $this->assertSame('Old name', $otherLineup->fresh()?->name);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function scopedMethodProvider(): array
    {
        return [
            'update' => ['PUT'],
            'delete' => ['DELETE'],
        ];
    }

    #[Test]
    public function reorder_givenALineupThatWasAddedInTheMeantime_returnsConflict(): void
    {
        // Arrange
        $known = $this->lineup($this->team);
        $this->lineup($this->team);
        $this->actAs(TeamUserRole::Moderator->value);

        // Act
        $response = $this->putJson($this->orderUrl(), ['lineups' => [$known->id]]);

        // Assert
        $response->assertConflict()->assertJsonPath('message', __('services.team.lineup.order_outdated'));
    }

    #[Test]
    public function reorder_givenALineupOfAnotherTeam_returnsUnprocessable(): void
    {
        // Arrange
        $lineup      = $this->lineup($this->team);
        $otherLineup = $this->lineup($this->createTeam());
        $this->actAs(TeamUserRole::Moderator->value);

        // Act
        $response = $this->putJson($this->orderUrl(), ['lineups' => [$lineup->id, $otherLineup->id]]);

        // Assert
        $response->assertUnprocessable()->assertExactJson([
            'message' => __('services.team.lineup.order_outdated'),
            'errors'  => ['lineups.1' => [__('services.team.lineup.order_outdated')]],
        ]);
    }

    /**
     * @param array<string, mixed> $body
     * @param array<int, string>   $otherFields
     */
    private function assertStoreRefused(string $field, array $body, array $otherFields = []): void
    {
        $this->actAs(TeamUserRole::Moderator->value);

        $response = $this->postJson($this->url(), $body);

        $response->assertUnprocessable();
        $this->assertEqualsCanonicalizing([$field, ...$otherFields], array_keys($response->json('errors')));
        $this->assertSame(0, $this->team->lineups()->count());
    }

    private function orderUrl(): string
    {
        return route('ajax.team.lineup.reorder', ['team' => $this->team->public_key]);
    }

    private function lineup(Team $team): TeamLineup
    {
        return TeamLineup::factory()->create(['team_id' => $team->id, 'name' => 'Old name']);
    }

    private function lineupWithAssignedRoute(Team $team): TeamLineup
    {
        $lineup = $this->lineup($team);
        TeamAssignedRoute::factory()
            ->forDungeonRoute($this->createTeamDungeonRoute($team, $this->dungeonId(0)))
            ->create(['team_lineup_id' => $lineup->id, 'level_min' => 5, 'level_max' => 10]);

        return $lineup;
    }

    private function dungeonId(int $index): int
    {
        return app(SeasonServiceInterface::class)->getCurrentSeason(GameServerRegion::getDefaultRegion())
            ?->dungeons()->where('active', true)->get()->values()->get($index)->id ?? 0;
    }

    /**
     * @param  array<string, mixed> $slotAttributes
     * @return array<string, mixed>
     */
    private function body(array $slotAttributes = []): array
    {
        return [
            'name'  => 'New name',
            'slots' => [
                array_merge([
                    'position'                          => TeamLineupSlot::POSITION_TANK,
                    'character_class_id'                => $this->tank->character_class_id,
                    'character_class_specialization_id' => $this->tank->id,
                ], $slotAttributes),
            ],
        ];
    }

    private function actAs(string $actor): void
    {
        if ($actor === self::GUEST) {
            Auth::logout();

            return;
        }

        $this->actingAs($actor === self::SITE_ADMIN
            ? User::findOrFail(1)
            : $this->createTeamUser($this->team, TeamUserRole::tryFrom($actor)));
    }

    private function url(?TeamLineup $lineup = null): string
    {
        return sprintf('/ajax/team/%s/lineup%s', $this->team->getRouteKey(), $lineup === null ? '' : sprintf('/%d', $lineup->id));
    }
}
