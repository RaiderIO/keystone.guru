<?php

namespace App\Http\Controllers;

use App\Models\Notification\NotificationMessage;
use App\Models\User;
use App\Rules\RelativeUrlRule;
use App\Service\Notification\NotificationServiceInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Session;

class NotificationController extends Controller
{
    private const int FEED_PAGE_SIZE = 20;

    private const int POPOVER_SIZE = 5;

    public function index(Request $request, NotificationServiceInterface $notificationService): View
    {
        /** @var User $user */
        $user            = $request->user();
        $beforeMessageId = $request->integer('before') === 0 ? null : $request->integer('before');

        $notifications = $notificationService->getFeed($user, self::FEED_PAGE_SIZE, $beforeMessageId);

        return view('notification.index', [
            'notifications' => $notifications,
            // Only offer an older page when this one filled up; the feed merges two sources, so
            // there is no total to count against
            'olderBeforeId' => $notifications->count() === self::FEED_PAGE_SIZE
                ? $notifications->last()?->notificationMessageId
                : null,
        ]);
    }

    /**
     * The newest few notifications, rendered for the header bell's pop-out.
     */
    public function popover(Request $request, NotificationServiceInterface $notificationService): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('notification.popover', [
            'notifications' => $notificationService->getFeed($user, self::POPOVER_SIZE),
            'unreadCount'   => $notificationService->getUnreadCount($user),
        ]);
    }

    public function read(
        Request                      $request,
        NotificationMessage          $notificationMessage,
        NotificationServiceInterface $notificationService,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $notificationService->markRead($user, $notificationMessage->id);

        return redirect()->route('notifications.index');
    }

    public function readAll(Request $request, NotificationServiceInterface $notificationService): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $notificationService->markAllRead($user);

        Session::flash('status', __('controller.notification.flash.all_marked_read'));

        return redirect()->route('notifications.index');
    }

    /**
     * Follows a notification's link, marking it read on the way.
     */
    public function go(
        Request                      $request,
        NotificationMessage          $notificationMessage,
        NotificationServiceInterface $notificationService,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $notificationService->markRead($user, $notificationMessage->id);

        // Stored urls are validated when a notification is created; re-checking here keeps a
        // tampered row from turning this into an open redirect
        if (!RelativeUrlRule::isRelativeUrl($notificationMessage->url)) {
            return redirect()->route('notifications.index');
        }

        return redirect()->to((string)$notificationMessage->url);
    }
}
