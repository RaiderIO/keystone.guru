<?php

namespace App\Http\Requests\Tag;

use App\Models\Interfaces\HasTagsInterface;
use App\Models\Interfaces\TaggableInterface;
use App\Models\Laratrust\Role;
use App\Models\Tags\Tag;
use App\Models\Tags\TagCategory;
use App\Models\Team;
use App\Models\User;
use App\Repositories\Interfaces\Tags\TagCategoryRepositoryInterface;
use App\Repositories\Interfaces\Tags\TagRepositoryInterface;
use App\Rules\ValidUtf8Rule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Teapot\StatusCode;

class APITagFormRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()?->hasRole(Role::ROLE_ALL) ?? false;
    }

    /**
     * @return array<string, array<int, string|Rule|ValidUtf8Rule>|string|Rule>
     */
    public function rules(): array
    {
        return [
            'context'       => 'required|string',
            'context_class' => 'required|in:team,user',
            'category'      => [Rule::in(TagCategory::all()->pluck(['key']))],
            'model_id'      => 'required|string',
            'name'          => ['required', 'string', new ValidUtf8Rule(), 'max:255'],
        ];
    }

    /**
     * @return Model&HasTagsInterface
     */
    public function getContext(): Model
    {
        return once(function (): Model {
            $contextPublicKey = $this->validated('context');

            /** @var Model&HasTagsInterface $context */
            $context = match ($this->validated('context_class')) {
                'user'  => User::where('public_key', $contextPublicKey)->firstOrFail(),
                'team'  => Team::where('public_key', $contextPublicKey)->firstOrFail(),
                default => abort(StatusCode::BAD_REQUEST, 'Invalid context class'),
            };

            return $context;
        });
    }

    public function getTagCategory(): TagCategory
    {
        return once(fn(): TagCategory => app(TagCategoryRepositoryInterface::class)->findByKeyOrFail($this->validated('category')));
    }

    /**
     * @return Model&TaggableInterface The model the tag goes on
     */
    public function getModel(): Model
    {
        return once(function (): Model {
            /** @var Model&TaggableInterface $model */
            $model = app(TagRepositoryInterface::class)->findTaggableModelOrFail($this->getTagCategory(), $this->validated('model_id'));

            return $model;
        });
    }

    /**
     * @return Tag|null The tag the context already has under this name
     */
    public function getExistingTag(): ?Tag
    {
        return once(fn(): ?Tag => app(TagRepositoryInterface::class)->findFirstWithNameInContext(
            $this->validated('name'),
            $this->getContext()->getKey(),
            $this->getContext()::class,
            $this->getTagCategory()->id,
        ));
    }

    /**
     * The category and the model come from the input, so they can only be authorized against once it is valid.
     */
    protected function passedValidation(): void
    {
        $context     = $this->getContext();
        $tagCategory = $this->getTagCategory();
        $model       = $this->getModel();

        Gate::forUser($this->user())->authorize('create-tag', [$tagCategory, $model, $context]);

        if ($context instanceof Team && $this->getExistingTag() === null) {
            Gate::forUser($this->user())->authorize('manage-tags', $context);
        }

        if ($model->hasTag($tagCategory->id, $this->validated('name'))) {
            throw new ConflictHttpException('Tag already exists');
        }
    }
}
