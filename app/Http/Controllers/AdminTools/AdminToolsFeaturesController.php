<?php

namespace App\Http\Controllers\AdminTools;

use App\Http\Controllers\Controller;
use App\Http\Requests\AdminToolsFeatureAudienceRequest;
use App\Models\Feature\Feature;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Laravel\Pennant\Feature as PennantFeature;
use Session;

class AdminToolsFeaturesController extends Controller
{
    public function listFeatures(): View
    {
        return view('admin.tools.features.list', [
            'featureAudiences' => collect(Feature::getFeatureClasses())
                ->mapWithKeys(static fn(string $feature): array => [$feature => Feature::getAudience($feature)]),
        ]);
    }

    public function updateFeatureAudience(AdminToolsFeatureAudienceRequest $request): RedirectResponse
    {
        Feature::setAudience($request->getFeature(), $request->getAudience());

        Session::flash('status', __('controller.admintools.flash.feature_audience_updated', [
            'feature'  => class_basename($request->getFeature()),
            'audience' => __(sprintf('view_admin.tools.features.list.audience.%s', $request->getAudience()->value)),
        ]));

        return redirect()->route('admin.tools.features.list');
    }

    public function forgetFeature(Request $request): RedirectResponse
    {
        $feature = (string)$request->get('feature');

        PennantFeature::forget($feature);
        PennantFeature::for(null)->forget($feature);

        Session::flash('status', __('controller.admintools.flash.feature_forgotten', ['feature' => $feature]));

        return redirect()->route('admin.tools.features.list');
    }
}
