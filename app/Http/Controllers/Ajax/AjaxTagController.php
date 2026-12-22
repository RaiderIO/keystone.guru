<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tag\APITagDeleteFormRequest;
use App\Http\Requests\Tag\APITagFormRequest;
use App\Http\Requests\Tag\APITagUpdateFormRequest;
use App\Models\Tags\Tag;
use App\Repositories\Interfaces\Tags\TagRepositoryInterface;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AjaxTagController extends Controller
{
    public function store(APITagFormRequest $request): Tag
    {
        $context     = $request->getContext();
        $tagCategory = $request->getTagCategory();
        $model       = $request->getModel();
        $existingTag = $request->getExistingTag();

        return Tag::create([
            'context_id'      => $context->getKey(),
            'context_class'   => $context::class,
            'tag_category_id' => $tagCategory->id,
            'model_id'        => $model->getKey(),
            'model_class'     => $tagCategory->model_class,
            'name'            => $existingTag->name ?? $request->validated('name'),
            'color'           => $existingTag?->color,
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
    public function delete(APITagDeleteFormRequest $request, Tag $tag, TagRepositoryInterface $tagRepository): Response
    {
        if ($request->mayDeleteAll()) {
            $tag->delete();
        } else {
            $tagRepository->removeFromModel($tag);
        }

        return response()->noContent();
    }
}
