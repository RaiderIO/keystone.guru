<?php

namespace App\Http\Requests\Team;

use App\Models\GameServerRegion;
use App\Models\Season;
use App\Models\Team;
use App\Service\Season\SeasonServiceInterface;
use App\Service\Team\Dtos\TeamOverviewChoice;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * The edit page of a team, for its members and site admins.
 *
 * The address may name a lineup, dungeon and key level for the overview. Those are not validated: a link outlives the
 * lineup or season it was made for, and then opens on the nearest thing there is.
 */
class TeamEditFormRequest extends FormRequest
{
    private const int REMEMBER_MINUTES = 60 * 24 * 90;

    public function authorize(): Response
    {
        return Gate::forUser($this->user())->inspect('edit', $this->getTeam());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function getOverviewChoice(): TeamOverviewChoice
    {
        return TeamOverviewChoice::fromArray($this->query());
    }

    /**
     * What the user last chose on this team's overview.
     */
    public function getRememberedOverviewChoice(): TeamOverviewChoice
    {
        $cookie = $this->cookie(self::getOverviewCookieName($this->getTeam()));
        $values = is_string($cookie) ? json_decode($cookie, true) : null;

        return TeamOverviewChoice::fromArray(is_array($values) ? $values : []);
    }

    /**
     * Remembers this choice for getRememberedOverviewChoice().
     */
    public function makeOverviewCookie(TeamOverviewChoice $choice): Cookie
    {
        return cookie(self::getOverviewCookieName($this->getTeam()), (string)json_encode($choice->toArray()), self::REMEMBER_MINUTES);
    }

    public function getSeason(): ?Season
    {
        return app(SeasonServiceInterface::class)->getCurrentSeason(GameServerRegion::getUserOrDefaultRegion($this->user()));
    }

    /**
     * @return non-empty-string
     */
    public static function getOverviewCookieName(Team $team): string
    {
        return sprintf('team_overview_%d', $team->id);
    }

    public function getTeam(): Team
    {
        /** @var Team */
        return $this->route('team');
    }
}
