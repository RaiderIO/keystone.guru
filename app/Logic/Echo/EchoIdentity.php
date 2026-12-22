<?php

namespace App\Logic\Echo;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\LiveSession\LiveSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * How a user appears to the others on a presence channel. Both the presence list and every event broadcast on the
 * channel use it, so one person has one name and one color there.
 */
final readonly class EchoIdentity
{
    private function __construct(
        public string $name,
        public string $initials,
        public string $color,
        public bool   $anonymous,
    ) {
    }

    /**
     * @param Model $context What the channel is about: a route, a live session or a dungeon's mapping version.
     */
    public static function forUser(User $user, Model $context): self
    {
        if (self::isAnonymous($user, $context)) {
            return self::anonymous($user, $context);
        }

        return new self(
            name: $user->name,
            initials: $user->initials,
            color: $user->getEchoColorForBroadcast(),
            anonymous: false,
        );
    }

    /**
     * A user who chose to be anonymous still shows their name on their own route and to their own team.
     */
    private static function isAnonymous(User $user, Model $context): bool
    {
        // The mapping version channel admits admins only, who always see each other's names
        if (!$user->echo_anonymous || $context instanceof Dungeon) {
            return false;
        }

        $dungeonRoute = $context instanceof LiveSession ? $context->loadMissing('dungeonRoute')->dungeonRoute : $context;

        // The route of a live session may have been deleted since
        if (!($dungeonRoute instanceof DungeonRoute)) {
            return true;
        }

        return $dungeonRoute->author_id !== $user->id &&
            !($dungeonRoute->loadMissing('team')->team?->isUserMember($user) ?? false);
    }

    /**
     * The same name and color every time for this user on this route and its live sessions.
     */
    private static function anonymous(User $user, Model $context): self
    {
        $dungeonRouteId = $context instanceof LiveSession ? $context->dungeon_route_id : $context->getKey();
        $hash           = hash_hmac('sha256', sprintf('echo-identity|%d|%d', $user->id, $dungeonRouteId), (string)config('app.key'));

        /** @var array<int, string> $suffixes */
        $suffixes = config('keystoneguru.reverb.randomsuffixes');
        $suffix   = $suffixes[hexdec(substr($hash, 0, 8)) % count($suffixes)];

        return new self(
            name: sprintf('Anonymous %s', $suffix),
            initials: initials($suffix),
            color: sprintf('#%s', substr($hash, 8, 6)),
            anonymous: true,
        );
    }
}
