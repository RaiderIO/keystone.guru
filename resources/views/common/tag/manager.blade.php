<?php

/**
 * @var Model&HasTagsInterface $context
 * @var string                 $category
 * @var string                 $theme
 */

use App\Models\Interfaces\HasTagsInterface;
use App\Models\Tags\Tag;
use App\Models\Tags\TagCategory;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

$tagCategoryNameMapping = [
    1 => __('view_common.tag.manager.route_personal'),
    2 => __('view_common.tag.manager.route_team')
];

$tags        = $context->tags(TagCategory::ALL[$category])->unique()->get()->groupBy(['tag_category_id']);
$isDarkTheme = User::isThemeDark($theme);
?>
@include('common.general.inline', ['path' => 'common/tag/tagmanager'])

@foreach($tags as $categoryId => $categoryTags)
    <div class="mb-3">
        <h5>
            {{ $tagCategoryNameMapping[$categoryId] }}
        </h5>
        <div class="row">
            <div class="col-5 col-lg-3 fw-bold">
                {{ __('view_common.tag.manager.name') }}
            </div>
            <div class="col-3 col-lg-3 fw-bold">
                {{ __('view_common.tag.manager.color') }}
            </div>
            <div class="col-lg-4 d-none d-lg-block fw-bold">
                {{ __('view_common.tag.manager.usage') }}
            </div>
            <div class="col-4 col-lg-2 fw-bold">
                {{ __('view_common.tag.manager.actions') }}
            </div>
        </div>
        @foreach($categoryTags as $categoryTag)
                <?php /** @var Tag $categoryTag */ ?>
            <div id="tag_row_{{ $categoryTag->id }}" class="row mt-1">
                <div class="col-5 col-lg-3">
                    {{ html()->text('tag_name', $categoryTag->name)->id(sprintf('tag_name_%d', $categoryTag->id))->class('form-control') }}
                </div>
                <div class="col-3 col-lg-3 ">
                    {{ html()->input('color', 'tag_color', $categoryTag->color ?? ($isDarkTheme ? '#375a7f' : '#ebebeb'))->id(sprintf('tag_color_%d', $categoryTag->id))->class('form-control') }}
                </div>
                <div class="col-lg-3 d-none d-lg-block">
                    {{ sprintf('%s %s(s)', $context->getUsageCountByName($categoryTag->name), strtolower($tagCategoryNameMapping[$categoryId])) }}
                </div>
                <div class="col-4 col-lg-3">
                    <button type="button" class="btn btn-primary tag_save" data-id="{{ $categoryTag->id }}"
                            aria-label="{{ __('view_common.tag.manager.save') }}">
                        <i class="fas fa-save"></i>
                        <span class="d-none d-xl-inline"> {{ __('view_common.tag.manager.save') }} </span>
                    </button>
                    <button type="button" class="btn btn-danger tag_delete" data-id="{{ $categoryTag->id }}"
                            aria-label="{{ __('view_common.tag.manager.delete_all') }}">
                        <i class="fas fa-trash"></i>
                        <span class="d-none d-xl-inline"> {{ __('view_common.tag.manager.delete_all') }} </span>
                    </button>
                </div>
            </div>
        @endforeach
    </div>
@endforeach


@if($context instanceof Team)
    {{ html()
        ->modelForm($context, 'POST',
            route('team.tag.create', [
                'team' => $context
            ]))
            ->open()
    }}
@elseif($context instanceof User)
    {{ html()
        ->modelForm($context, 'POST',
            route('profile.tag.create', [
                'user' => $context
            ]))
        ->open()
    }}
@endif


<div class="mb-3{{ $errors->has('tag_name_new') ? ' has-error' : '' }}">
    {{ html()->label(__('view_common.tag.manager.create_tag'), 'tag_name_new') }}
    {{ html()->text('tag_name_new')->class('form-control') }}
    @include('common.forms.form-error', ['key' => 'tag_name_new'])
</div>
{{ html()->input('submit')->value(__('view_common.tag.manager.create_new_tag'))->class('btn btn-info') }}
{{ html()->closeModelForm() }}
