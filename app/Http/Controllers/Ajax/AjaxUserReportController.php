<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\UserReportDungeonRouteFormRequest;
use App\Http\Requests\UserReportFormRequest;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemy;
use App\Models\User;
use App\Models\UserReport;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class AjaxUserReportController extends Controller
{
    public function status(Request $request, UserReport $userreport): UserReport
    {
        $userreport->status = (string)$request->integer('status');
        $userreport->save();

        return $userreport;
    }

    public function dungeonrouteStore(UserReportDungeonRouteFormRequest $request, DungeonRoute $dungeonroute): Response
    {
        $this->store($request, $dungeonroute);

        return response()->noContent();
    }

    public function enemyStore(UserReportFormRequest $request, Enemy $enemy): Response
    {
        $this->store($request, $enemy);

        return response()->noContent();
    }

    private function store(UserReportFormRequest $request, Model $model): void
    {
        /** @var User $user */
        $user = $request->user();

        $userReport              = new UserReport();
        $userReport->model_id    = $model->getKey();
        $userReport->model_class = $model::class;
        $userReport->user_id     = $user->id;
        $userReport->category    = $request->get('category');
        $userReport->message     = $request->get('message', '');
        $userReport->contact_ok  = $request->get('contact_ok', false);
        $userReport->status      = '0';
        $userReport->save();

        Log::info('New user report', [
            'category'    => $userReport->category,
            'message'     => $userReport->message,
            'model'       => $userReport->model_id,
            'model_class' => $userReport->model_class,
        ]);
    }
}
