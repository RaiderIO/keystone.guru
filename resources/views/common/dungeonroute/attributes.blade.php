<?php
/**
 * @var DungeonRoute                    $dungeonroute
 * @var Collection<int, RouteAttribute> $allRouteAttributes
 */

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\RouteAttribute;
use Illuminate\Support\Collection;

$showNoAttributes ??= false;
$id               ??= 'attributes';
$inputName        ??= $id;
?>
<div class="mb-3">
    @if($showNoAttributes)
        <label for="{{ $id }}" data-bs-toggle="tooltip"
               title="{{ __('view_common.dungeonroute.attributes.no_attributes_title') }}">
            {{ __('view_common.dungeonroute.attributes.attributes') }}
        </label>
    @else
        <label for="{{ $id }}">{{ __('view_common.dungeonroute.attributes.attributes') }}</label>
        <i class="fas fa-info-circle" data-bs-toggle="tooltip" title="{{
        __('view_common.dungeonroute.attributes.select_attributes_title')
         }}"></i>
    @endif
    <?php
    $allRouteAttributeCount = $allRouteAttributes->count();
    /** @var Collection<string, Collection<int, RouteAttribute>> $routeAttributes */
    $routeAttributes = $allRouteAttributes->groupBy('category');

    if ($showNoAttributes) {
        $routeAttributes['meta'] = collect([
            // Create a dummy attribute which users can tick on/off to include routes with no attributes.
            new RouteAttribute([
                'id'   => -1,
                'key'  => 'no_attributes',
                'name' => 'routeattributes.no_attributes',
            ]),
        ]);
    }

    /** @var Collection<string, Collection<int, RouteAttribute>> $routeAttributes */
    $selectedIds ??= !isset($dungeonroute) ? [] : $dungeonroute->routeAttributes->pluck('id')->toArray();
    ?>
    <select multiple name="{{ sprintf('%s[]', $inputName) }}"
            id="{{$id}}" class="form-control selectpicker"
            size="{{ $allRouteAttributeCount + $routeAttributes->count() }}"
            data-selected-text-format="count > 1"
            data-none-selected-text="{{__('view_common.dungeonroute.attributes.select_attributes')}}"
            data-count-selected-text="{{__('view_common.dungeonroute.attributes.attributes_selected')}}">
        @foreach ($routeAttributes as $category => $categoryAttributes)
            <optgroup label="{{ __(sprintf('routeattributes.category.%s', $category)) }}">
                @foreach ($categoryAttributes as $attribute)
                    <option value="{{ $attribute->id }}"
                        {{ in_array($attribute->id, $selectedIds) ? 'selected' : '' }}>
                        {{ __($attribute->name) }}
                    </option>
                @endforeach
            </optgroup>
        @endforeach
    </select>
</div>
