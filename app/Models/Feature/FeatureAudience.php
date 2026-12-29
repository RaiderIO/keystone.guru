<?php

namespace App\Models\Feature;

use App\Models\Laratrust\Role;
use App\Models\User;

/**
 * Who a feature in App\Features is available to. An admin picks it per feature on the feature management page.
 */
enum FeatureAudience: string
{
    case Off = 'off';

    /** {@see Role::ROLES_EARLY_ACCESS} */
    case EarlyAccess = 'early_access';

    /** Guests included. */
    case Everyone = 'everyone';

    public function includes(?User $user): bool
    {
        return match ($this) {
            self::Off         => false,
            self::EarlyAccess => $user?->hasRole(Role::ROLES_EARLY_ACCESS) ?? false,
            self::Everyone    => true,
        };
    }
}
