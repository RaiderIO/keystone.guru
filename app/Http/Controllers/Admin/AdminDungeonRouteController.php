<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminDungeonRouteFormRequest;
use App\Http\Requests\AdminDungeonRouteIndexRequest;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\PublishedState;
use App\Models\User;
use App\Service\Notification\FavoriteRoute\FavoriteRouteUnavailableNotificationServiceInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Session;

class AdminDungeonRouteController extends Controller
{
    private const int MAX_RESULTS = 500;

    public function index(AdminDungeonRouteIndexRequest $request): View
    {
        $dungeonId        = $request->integer('dungeon_id') > 0 ? $request->integer('dungeon_id') : null;
        $publishedStateId = $request->integer('published_state_id') ?: null;
        $author           = $request->string('author')->toString();
        $publicKey        = $request->string('public_key')->toString();

        $query = DungeonRoute::with(['author', 'dungeon', 'publishedState', 'mdtImport'])
            ->when($dungeonId, fn($q) => $q->where('dungeon_id', $dungeonId))
            ->when($publishedStateId, fn($q) => $q->where('published_state_id', $publishedStateId))
            ->when($author !== '', fn($q) => $q->whereHas(
                'author',
                fn($q) => $q->where('name', 'like', sprintf('%%%s%%', $author)),
            ))
            ->when($publicKey !== '', fn($q) => $q->where('public_key', $publicKey))
            ->orderByDesc('created_at');

        $total   = $query->count();
        $limited = $total > self::MAX_RESULTS;

        return view('admin.dungeonroute.list', [
            'models'          => $query->limit(self::MAX_RESULTS)->get(),
            'publishedStates' => PublishedState::all()->pluck('key', 'id'),
            'filters'         => [
                'dungeon_id'         => $dungeonId,
                'published_state_id' => $publishedStateId,
                'author'             => $author,
                'public_key'         => $publicKey,
            ],
            'limited' => $limited,
        ]);
    }

    public function edit(DungeonRoute $dungeonRoute): View
    {
        return view('admin.dungeonroute.edit', [
            'dungeonRoute'    => $dungeonRoute->load(['author', 'dungeon', 'publishedState']),
            'publishedStates' => PublishedState::all()->pluck('key', 'id'),
        ]);
    }

    public function update(AdminDungeonRouteFormRequest $request, DungeonRoute $dungeonRoute): RedirectResponse
    {
        $dungeonRoute->update($request->validated());

        Session::flash('status', __('controller.admin.dungeonroute.flash.updated'));

        return redirect()->route('admin.dungeonroute.edit', ['dungeonRoute' => $dungeonRoute->id]);
    }

    public function destroy(
        Request                                              $request,
        FavoriteRouteUnavailableNotificationServiceInterface $favoriteRouteUnavailableNotificationService,
        DungeonRoute                                         $dungeonRoute,
    ): RedirectResponse {
        Gate::authorize('delete', $dungeonRoute);

        /** @var User $user */
        $user = $request->user();

        // The favorites the notification is addressed to are gone after the delete
        DB::transaction(static function () use ($favoriteRouteUnavailableNotificationService, $dungeonRoute, $user): void {
            $favoriteRouteUnavailableNotificationService->notifyDeleted($dungeonRoute, $user);

            $dungeonRoute->delete();
        });

        Session::flash('status', __('controller.admin.dungeonroute.flash.deleted'));

        return redirect()->route('admin.dungeonroutes');
    }

    public function claim(DungeonRoute $dungeonRoute): RedirectResponse
    {
        $dungeonRoute->author_id = (int)Auth::id();
        $dungeonRoute->save();

        Session::flash('status', __('controller.admin.dungeonroute.flash.claimed'));

        return redirect()->route('admin.dungeonroute.edit', ['dungeonRoute' => $dungeonRoute->id]);
    }
}
