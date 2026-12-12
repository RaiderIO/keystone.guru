<?php

namespace App\Http\Controllers;

use App\Http\Requests\GrantPatreonBenefitsFormRequest;
use App\Http\Requests\User\UserPatreonBenefitsFormRequest;
use App\Models\Laratrust\Role;
use App\Models\Patreon\PatreonBenefit;
use App\Models\Patreon\PatreonUserBenefit;
use App\Models\User;
use App\Service\Patreon\PatreonServiceInterface;
use Exception;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Session;

class UserController extends Controller
{
    /**
     * Handles the viewing of a collection of items in a table.
     */
    public function get(): View
    {
        return view('admin.user.list', [
            'allPatreonBenefits' => PatreonBenefit::all()->map(fn(PatreonBenefit $benefit) => [
                'id'   => $benefit->id,
                'key'  => $benefit->key,
                'name' => __($benefit->name),
            ]),
            'allRoles' => Role::all(),
        ]);
    }

    public function delete(Request $request, User $user): RedirectResponse
    {
        try {
            $user->delete();
            Session::flash('status', __('controller.user.flash.account_deleted_successfully'));
        } catch (Exception) {
            Session::flash('warning', __('controller.user.flash.account_deletion_error'));
        }

        return redirect()->route('admin.users');
    }

    public function grantAllBenefits(
        GrantPatreonBenefitsFormRequest $request,
        User                            $user,
        PatreonServiceInterface         $patreonService,
    ): RedirectResponse {
        /** @var User $admin */
        $admin = $request->user();

        try {
            $patreonService->grantAllBenefits($user, $admin, $request->reason());

            Session::flash('status', __('controller.user.flash.all_benefits_granted_successfully'));
        } catch (Exception) {
            Session::flash('warning', __('controller.user.flash.error_granting_all_benefits'));
        }

        return redirect()->route('admin.users');
    }

    /**
     * @return Response
     */
    public function storePatreonBenefits(UserPatreonBenefitsFormRequest $request, User $user): Response
    {
        // Remove old patreon benefits
        $request->getPatreonUserLink()->patreonUserBenefits()->delete();

        foreach ($request->patreonBenefitIds() as $newPatreonBenefitId) {
            PatreonUserBenefit::create([
                'patreon_user_link_id' => $user->patreon_user_link_id,
                'patreon_benefit_id'   => $newPatreonBenefitId,
            ]);
        }

        return response()->noContent();
    }
}
