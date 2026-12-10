<?php

namespace App\Models\Notification\Enums;

/**
 * Why a favorited route stopped being available to the recipient of a
 * {@see NotificationType::FavoriteRouteUnavailable} notification.
 */
enum FavoriteRouteUnavailableReason: string
{
    case Deleted = 'deleted';

    case Unpublished = 'unpublished';
}
