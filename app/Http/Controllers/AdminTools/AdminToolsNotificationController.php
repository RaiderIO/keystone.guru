<?php

namespace App\Http\Controllers\AdminTools;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminToolsNotificationPreviewRequest;
use App\Http\Requests\AdminToolsNotificationStoreRequest;
use App\Models\GameVersion\GameVersion;
use App\Models\Laratrust\Role;
use App\Models\Notification\NotificationMessage;
use App\Models\Patreon\PatreonBenefit;
use App\Models\User;
use App\Repositories\Interfaces\Notification\NotificationMessageRepositoryInterface;
use App\Service\Notification\NotificationServiceInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Session;

class AdminToolsNotificationController extends Controller
{
    private const int RECENT_LIMIT = 50;

    public function index(NotificationMessageRepositoryInterface $notificationMessageRepository): View
    {
        return view('admin.tools.notifications.list', [
            'notificationMessages' => $notificationMessageRepository->getRecentWithDeliveryCounts(self::RECENT_LIMIT),
            'roles'                => Role::all(),
            'patreonBenefits'      => PatreonBenefit::query()->orderBy('id')->get(),
            'gameVersions'         => GameVersion::query()->orderBy('id')->get(),
        ]);
    }

    public function preview(
        AdminToolsNotificationPreviewRequest $request,
        NotificationServiceInterface         $notificationService,
    ): JsonResponse {
        return response()->json([
            'count' => $notificationService->countTargetedUsers($request->getTarget()),
        ]);
    }

    public function store(
        AdminToolsNotificationStoreRequest $request,
        NotificationServiceInterface       $notificationService,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        $notificationService->sendCustom(
            $request->getBody(),
            $request->getTarget(),
            $user->id,
            $request->getUrl(),
            $request->getExpiresAt(),
        );

        Session::flash('status', __('controller.admintools.flash.notification_sent'));

        return redirect()->route('admin.tools.notifications.view');
    }

    public function destroy(
        NotificationMessage          $notificationMessage,
        NotificationServiceInterface $notificationService,
    ): RedirectResponse {
        $notificationService->retract($notificationMessage);

        Session::flash('status', __('controller.admintools.flash.notification_retracted'));

        return redirect()->route('admin.tools.notifications.view');
    }
}
