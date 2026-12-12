<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tag\APITagFormRequest;
use App\Http\Requests\Tag\APITagUpdateFormRequest;
use App\Models\Tags\Tag;
use App\Repositories\Interfaces\Tags\TagRepositoryInterface;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AjaxTagController extends Controller
{
    public function store(APITagFormRequest $request, TagRepositoryInterface $tagRepository): Tag
    {
        $context     = $request->getContext();
        $tagCategory = $request->getTagCategory();
        $model       = $request->getModel();
        $tagName     = $request->get('name');

        // Get the first tag that has the same name, under the same context, with the same category
        /** @var Tag|null $similarTag */
        $similarTag = $tagRepository->findFirstWithNameInContext($tagName, $context->getKey(), $context::class, $tagCategory->id);

        return Tag::create([
            'context_id'      => $context->getKey(),
            'context_class'   => $context::class,
            'tag_category_id' => $tagCategory->id,
            'model_id'        => $model->getKey(),
            'model_class'     => $tagCategory->model_class,
            'name'            => $tagName,
            'color'           => $similarTag?->color,
        ]);
    }

    public function updateAll(APITagUpdateFormRequest $request, Tag $tag, TagRepositoryInterface $tagRepository): Response
    {
        // Update all tags with the same name to the new name and color
        $tagRepository->updateAllLikeTag($tag, $request->get('name'), $request->get('color'));

        return response()->noContent();
    }

    /**
     * @throws Exception
     */
    public function deleteAll(Request $request, Tag $tag, TagRepositoryInterface $tagRepository): Response
    {
        $tagRepository->deleteAllLikeTag($tag);

        return response()->noContent();
    }

    /**
     * @throws Exception
     */
    public function delete(Request $request, Tag $tag): Response
    {
        $tag->delete();

        return response()->noContent();
    }
}
