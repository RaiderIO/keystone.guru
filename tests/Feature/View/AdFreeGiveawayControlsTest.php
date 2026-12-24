<?php

namespace Tests\Feature\View;

use App\Models\Laratrust\Role;
use App\Models\Patreon\PatreonAdFreeGiveaway;
use App\Models\Patreon\PatreonBenefit;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\User;
use Illuminate\Support\Str;
use Override;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\GrantsPatreonBenefits;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * The pages a patron hands giveaways out on offer a member whose giveaway is paused, and not one whose giveaway counts.
 */
#[Group('Patreon')]
#[Group('Team')]
#[Group('Profile')]
#[Group(Tier::FULL)]
final class AdFreeGiveawayControlsTest extends PublicTestCase
{
    use GrantsPatreonBenefits;

    private Team $team;

    private User $viewer;

    private User $activeGiver;

    private User $pausedGiver;

    private User $activeReceiver;

    private User $pausedReceiver;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::create([
            'public_key'  => Team::generateRandomPublicKey(),
            'name'        => sprintf('test-team-%s', fake()->uuid()),
            'description' => '',
            'invite_code' => Team::generateRandomPublicKey(12, 'invite_code'),
        ]);
        $this->viewer         = $this->createUser();
        $this->activeGiver    = $this->createUser();
        $this->pausedGiver    = $this->createUser();
        $this->activeReceiver = $this->createUser();
        $this->pausedReceiver = $this->createUser();

        $this->team->addMember($this->viewer, TeamUserRole::Admin);
        $this->team->addMember($this->activeReceiver, TeamUserRole::Member);
        $this->team->addMember($this->pausedReceiver, TeamUserRole::Member);
        $this->grantPatreonBenefit($this->viewer, PatreonBenefit::AD_FREE_TEAM_MEMBERS);
        $this->grantPatreonBenefit($this->activeGiver, PatreonBenefit::AD_FREE_TEAM_MEMBERS);
        PatreonAdFreeGiveaway::create(['giver_user_id' => $this->activeGiver->id, 'receiver_user_id' => $this->activeReceiver->id]);
        PatreonAdFreeGiveaway::create(['giver_user_id' => $this->pausedGiver->id, 'receiver_user_id' => $this->pausedReceiver->id]);
    }

    #[Override]
    protected function tearDown(): void
    {
        try {
            PatreonAdFreeGiveaway::query()
                ->whereIn('receiver_user_id', [$this->activeReceiver->id, $this->pausedReceiver->id])
                ->delete();
            $this->team->delete();
            $this->pausedReceiver->delete();
            $this->activeReceiver->delete();
            $this->pausedGiver->delete();
            $this->activeGiver->delete();
            $this->viewer->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function teamEdit_givenActiveAndPausedGiveaways_marksOnlyTheActiveOne(): void
    {
        // Act
        $response = $this->actingAs($this->viewer)->get(route('team.edit', $this->team));

        // Assert
        $response->assertOk();
        $content = (string)$response->getContent();
        $this->assertSame('true', $this->teamGiveawayFlag($content, $this->activeReceiver));
        $this->assertSame('false', $this->teamGiveawayFlag($content, $this->pausedReceiver));
    }

    #[Test]
    public function profileEdit_givenActiveAndPausedGiveaways_offersOnlyThePausedOne(): void
    {
        // Act
        $response = $this->actingAs($this->viewer)->get(route('profile.edit'));

        // Assert
        $response->assertOk();
        $content = (string)$response->getContent();
        $this->assertSame(['disabled', 'checked'], $this->profileCheckboxState($content, $this->activeReceiver));
        $this->assertSame([], $this->profileCheckboxState($content, $this->pausedReceiver));
    }

    #[Test]
    public function teamEdit_givenViewerWhoCanGiveAdFree_saysThatAGiveawayPauses(): void
    {
        // Act
        $giverResponse    = $this->actingAs($this->viewer)->get(route('team.edit', $this->team));
        $receiverResponse = $this->actingAs($this->activeReceiver)->get(route('team.edit', $this->team));

        // Assert
        $giverResponse->assertOk()->assertSeeText(__('view_team.edittabs.members.ad_free_giveaway_pauses'));
        $receiverResponse->assertOk()->assertDontSeeText(__('view_team.edittabs.members.ad_free_giveaway_pauses'));
    }

    #[Test]
    public function profileEdit_givenGiver_saysThatAGiveawayPauses(): void
    {
        // Act
        $response = $this->actingAs($this->viewer)->get(route('profile.edit'));

        // Assert
        $response->assertOk()
            ->assertSeeText(__('view_profile.edit.ad_free_giveaway.pauses'))
            ->assertDontSeeText(__('view_profile.edit.ad_free_giveaway.received_active'))
            ->assertDontSeeText(__('view_profile.edit.ad_free_giveaway.received_paused'));
    }

    #[Test]
    public function profileEdit_givenReceiverOfAnActiveGiveaway_saysThatItPauses(): void
    {
        // Act
        $response = $this->actingAs($this->activeReceiver)->get(route('profile.edit'));

        // Assert
        $response->assertOk()
            ->assertSeeText(__('view_profile.edit.ad_free_giveaway.received_active'))
            ->assertDontSeeText(__('view_profile.edit.ad_free_giveaway.received_paused'))
            ->assertDontSeeText($this->activeGiver->name);
    }

    #[Test]
    public function profileEdit_givenReceiverOfAPausedGiveaway_saysThatItHasPaused(): void
    {
        // Act
        $response = $this->actingAs($this->pausedReceiver)->get(route('profile.edit'));

        // Assert
        $response->assertOk()
            ->assertSeeText(__('view_profile.edit.ad_free_giveaway.received_paused'))
            ->assertDontSeeText(__('view_profile.edit.ad_free_giveaway.received_active'))
            ->assertDontSeeText($this->pausedGiver->name);
    }

    private function teamGiveawayFlag(string $content, User $member): ?string
    {
        preg_match(sprintf('/"user_id":%d,[^}]*"has_ad_free_giveaway":(true|false)/', $member->id), $content, $matches);

        return $matches[1] ?? null;
    }

    /**
     * @return list<string>|null Null when the member has no checkbox at all.
     */
    private function profileCheckboxState(string $content, User $member): ?array
    {
        if (preg_match(sprintf('/data-publickey="%s"([^>]*)>/', preg_quote($member->public_key, '/')), $content, $matches) !== 1) {
            return null;
        }

        return preg_split('/\s+/', $matches[1], -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    private function createUser(): User
    {
        // A faker name may hold an apostrophe, which @json writes escaped
        $user = User::factory()->create([
            'name'       => sprintf('Giveaway test %s', Str::random(8)),
            'public_key' => User::generateRandomPublicKey(),
        ]);
        $user->addRole(Role::ROLE_USER);
        $user->legal_agreed = true;
        $user->save();

        return $user;
    }
}
