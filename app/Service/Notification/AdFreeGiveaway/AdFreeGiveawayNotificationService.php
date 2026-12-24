<?php

namespace App\Service\Notification\AdFreeGiveaway;

use App\Models\Notification\Enums\NotificationType;
use App\Models\Patreon\PatreonAdFreeGiveaway;
use App\Models\Patreon\PatreonBenefit;
use App\Models\User;
use App\Repositories\Interfaces\Patreon\PatreonAdFreeGiveawayRepositoryInterface;
use App\Service\Notification\AdFreeGiveaway\Logging\AdFreeGiveawayNotificationServiceLoggingInterface;
use App\Service\Notification\NotificationServiceInterface;
use Illuminate\Support\Carbon;
use Throwable;

class AdFreeGiveawayNotificationService implements AdFreeGiveawayNotificationServiceInterface
{
    public function __construct(
        private readonly PatreonAdFreeGiveawayRepositoryInterface          $patreonAdFreeGiveawayRepository,
        private readonly NotificationServiceInterface                      $notificationService,
        private readonly AdFreeGiveawayNotificationServiceLoggingInterface $log,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function notifyChanges(Carbon $now): int
    {
        $giveaways     = $this->patreonAdFreeGiveawayRepository->getWithExistingUsers();
        $activeIds     = array_flip($this->patreonAdFreeGiveawayRepository->getActiveIds());
        $settledBefore = $now->copy()->subHours((int)config('keystoneguru.notifications.ad_free_giveaway_settle_hours'));

        $notifiedCount = 0;
        $firstFailure  = null;

        try {
            $this->log->notifyChangesStart(giveawayCount: $giveaways->count(), activeCount: count($activeIds));

            foreach ($giveaways as $giveaway) {
                try {
                    if ($this->processGiveaway($giveaway, isset($activeIds[$giveaway->id]), $now, $settledBefore)) {
                        $notifiedCount++;
                    }
                } catch (Throwable $throwable) {
                    $firstFailure ??= $throwable;

                    $this->log->notifyChangesGiveawayException(giveawayId: $giveaway->id, exception: $throwable);
                }
            }
        } finally {
            $this->log->notifyChangesEnd();
        }

        // Thrown only after every other giveaway had its turn; the next run retries the failed one
        if ($firstFailure !== null) {
            throw $firstFailure;
        }

        return $notifiedCount;
    }

    private function processGiveaway(PatreonAdFreeGiveaway $giveaway, bool $isActive, Carbon $now, Carbon $settledBefore): bool
    {
        if ($giveaway->settled_active === null || $giveaway->settled_active === $isActive) {
            if ($giveaway->settled_active === null || $giveaway->unsettled_since !== null) {
                $this->patreonAdFreeGiveawayRepository->update($giveaway, ['settled_active' => $isActive, 'unsettled_since' => null]);
            }

            return false;
        }

        $unsettledSince = $giveaway->unsettled_since;
        if ($unsettledSince === null) {
            $this->patreonAdFreeGiveawayRepository->update($giveaway, ['unsettled_since' => $now]);

            return false;
        }

        if ($unsettledSince->greaterThan($settledBefore)) {
            return false;
        }

        $giveaway->loadMissing('receiver');

        $receiver = $giveaway->receiver;
        // The account can be deleted after the giveaways were loaded
        if ($receiver === null) {
            return false;
        }

        $isNotifiable = !$this->isAdFreeAnotherWay($giveaway, $receiver, $isActive);

        if ($isNotifiable) {
            // Sent before the state is stored: a run that stops in between sends again under the same dedupe key,
            // which delivers nothing twice
            $this->notificationService->notifyUser(
                $receiver,
                NotificationType::AdFreeGiveawayChanged,
                ['active' => $isActive],
                sprintf('%s#patreon', route('profile.edit')),
                sprintf('%s:%d:%d:%d', NotificationType::AdFreeGiveawayChanged->value, $giveaway->id, (int)$isActive, $unsettledSince->getTimestamp()),
            );

            $this->log->notifyChangesNotified(giveawayId: $giveaway->id, receiverUserId: $receiver->id, active: $isActive);
        } else {
            $this->log->notifyChangesReceiverAdFreeAnotherWay(giveawayId: $giveaway->id, receiverUserId: $receiver->id, active: $isActive);
        }

        $this->patreonAdFreeGiveawayRepository->update($giveaway, ['settled_active' => $isActive, 'unsettled_since' => null]);

        return $isNotifiable;
    }

    /**
     * Whether the receiver is ad-free without $giveaway. Another giveaway counts while its state is settled as active,
     * also when it paused moments ago: the last one to settle is the one that notifies. On a pause, one that is active
     * but has not settled yet counts too; on a return it does not, since it is the same news.
     */
    private function isAdFreeAnotherWay(PatreonAdFreeGiveaway $giveaway, User $receiver, bool $isActive): bool
    {
        if ($receiver->hasPatreonBenefit(PatreonBenefit::AD_FREE)) {
            return true;
        }

        if ($isActive) {
            return $receiver->activePatreonAdFreeGiveaway()
                ->whereKeyNot($giveaway->id)
                ->where('settled_active', true)
                ->exists();
        }

        // Without its giver a giveaway is never compared again, so its settled state says nothing
        return $receiver->activePatreonAdFreeGiveaway()->whereKeyNot($giveaway->id)->exists()
            || $receiver->patreonAdFreeGiveaway()
                ->whereKeyNot($giveaway->id)
                ->whereHas('giver')
                ->where('settled_active', true)
                ->exists();
    }
}
