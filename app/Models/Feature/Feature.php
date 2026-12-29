<?php

namespace App\Models\Feature;

use App\Models\User;
use Eloquent;
use HaydenPierce\ClassFinder\ClassFinder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature as PennantFeature;

/**
 * @property int    $id
 * @property string $name
 * @property string $scope
 * @property string $value
 *
 * @property Carbon $created_at
 * @property Carbon $updated_at
 *
 * @mixin Eloquent
 */
class Feature extends Model
{
    /**
     * The user whose stored values double as the audience of each feature - see getAudience().
     */
    public const int ADMIN_USER_ID = 1;

    /**
     * What the admin user's row holds while everyone has the feature. Pennant takes any value but false as active, so
     * the row still answers for the admin user themselves.
     */
    private const string STORED_VALUE_EVERYONE = 'everyone';

    protected function casts(): array
    {
        return [
            'id'         => 'int',
            'name'       => 'string',
            'scope'      => 'string',
            'value'      => 'string',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /**
     * @return array<string>
     */
    public static function getFeatureClasses(): array
    {
        return ClassFinder::getClassesInNamespace('App\\Features');
    }

    public static function getAudience(string $name): FeatureAudience
    {
        /** @var Feature|null $feature */
        $feature = Feature::where('name', $name)
            ->where('scope', sprintf('%s|%d', User::class, self::ADMIN_USER_ID))
            ->first();

        return match ($feature === null ? false : json_decode($feature->value, true)) {
            true                        => FeatureAudience::EarlyAccess,
            self::STORED_VALUE_EVERYONE => FeatureAudience::Everyone,
            default                     => FeatureAudience::Off,
        };
    }

    public static function setAudience(string $name, FeatureAudience $audience): void
    {
        // One transaction: a request that resolves the feature between the purge and the new value would find no
        // audience and store a 'false' for its user, which Pennant then keeps serving
        DB::transaction(static function () use ($name, $audience): void {
            PennantFeature::purge($name);

            PennantFeature::for(User::query()->findOrFail(self::ADMIN_USER_ID))->activate($name, match ($audience) {
                FeatureAudience::Off         => false,
                FeatureAudience::EarlyAccess => true,
                FeatureAudience::Everyone    => self::STORED_VALUE_EVERYONE,
            });
        });
    }

    /**
     * Drop every stored feature value of the given user, so that they are resolved anew the next time the user
     * requests them. Necessary whenever the user's roles change - every feature in App\Features resolves off the
     * user's roles, but Pennant stores the value it resolved once and keeps serving it forever after.
     */
    public static function forgetAllForUser(User $user): void
    {
        // The admin user's stored values are the audience of each feature (see getAudience), so dropping them would
        // disable every feature site-wide until an admin sets them all again by hand
        if ($user->id === self::ADMIN_USER_ID) {
            return;
        }

        PennantFeature::for($user)->forget(PennantFeature::stored());
    }
}
