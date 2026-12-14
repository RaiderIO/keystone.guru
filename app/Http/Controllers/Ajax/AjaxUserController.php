<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\UserFormRequest;
use App\Http\Requests\User\UserUpdateRoleFormRequest;
use App\Logic\Datatables\ColumnHandler\Users\EmailColumnHandler;
use App\Logic\Datatables\ColumnHandler\Users\IdColumnHandler;
use App\Logic\Datatables\ColumnHandler\Users\NameColumnHandler;
use App\Logic\Datatables\UsersDatatablesHandler;
use App\Models\Laratrust\Role;
use App\Models\User;
use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AjaxUserController extends Controller
{
    /**
     * @return array|mixed
     *
     * @throws Exception
     */
    public function get(Request $request)
    {
        $users = User::with([
            'patreonUserLink',
            // The link's manually_granted attribute reads this relation, so without it every row on
            // the page would fire its own query for it
            'patreonUserLink.activeManualGrant',
            'roles',
            'ipAddresses',
        ])
            ->selectRaw('users.*')
            // The Raider.IO API account authors every auto-generated route (~50k); loading them to
            // count them exhausts the worker
            ->withCount('dungeonRoutes');

        $datatablesHandler = (new UsersDatatablesHandler($request));

        $datatablesResult = $datatablesHandler
            ->addColumnHandler([
                new IdColumnHandler($datatablesHandler),
                new EmailColumnHandler($datatablesHandler),
                new NameColumnHandler($datatablesHandler),
            ])
            ->setBuilder($users)
            ->applyRequestToBuilder()
            ->getResult();

        foreach ($datatablesResult['data'] as $user) {
            /** @var $user User */
            $user->makeVisible([
                'id',
                'name',
                'email',
                'created_at',
                'patreonUserLink',
                'roles_string',
                'role_names',
                'routes',
                'ip_addresses_string',
            ]);
            $user->roles_string        = $user->roles->pluck(['display_name'])->join(', ');
            $user->role_names          = $user->roles->pluck('name')->values();
            $user->routes              = $user->dungeon_routes_count;
            $user->ip_addresses_string = $user->ipAddresses->pluck('ip_address')->join(',');
            $user->unsetRelation('roles');
        }

        return $datatablesResult;
    }

    public function store(UserFormRequest $request, string $publicKey): User
    {
        $user = $request->getTargetUser();

        $user->update($request->validated());

        return $user->makeVisible(['map_facade_style', 'kill_zone_path_weight', 'kill_zone_path_walked']);
    }

    /**
     * Grants or revokes the role as the request asks; a request for the state the user is already in
     * changes nothing. The plain user role is the exception: it resets the user to having only that
     * role, since every account keeps it.
     */
    public function updateRole(UserUpdateRoleFormRequest $request, User $user): JsonResponse
    {
        $role  = $request->role();
        $grant = $request->grant();

        if ($role->name === Role::ROLE_USER) {
            $user->syncRoles([$role]);
            $hasRole = true;
        } else {
            $hasRole = $user->hasRole($role->name);

            if ($grant && !$hasRole) {
                $user->addRole($role);
            } elseif (!$grant && $hasRole) {
                $user->removeRole($role);
            }

            $hasRole = $grant;
        }

        return response()->json([
            'role'     => $role->name,
            'has_role' => $hasRole,
        ]);
    }
}
