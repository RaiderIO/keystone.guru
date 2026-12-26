<?php

namespace App\Http\Requests\MDT;

use App\Rules\ValidUtf8Rule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class ImportStringFormRequest extends FormRequest
{
    /** Upper bound in characters on an encoded MDT string accepted for import or inspection. */
    public const int IMPORT_STRING_MAX_LENGTH = 16384;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }    /**
     * @return array<string, array<int, string|Rule|ValidUtf8Rule>|string|Rule>
     */
    public function rules(): array
    {
        return [
            'import_string'         => ['required', 'string', new ValidUtf8Rule(), sprintf('max:%d', self::IMPORT_STRING_MAX_LENGTH)],
            'mdt_import_sandbox'    => 'bool',
            'assign_notes_to_pulls' => 'bool',
            'import_as_this_week'   => 'bool',
            // May be -1 (unset) or must be one of the user's teams it may add routes to
            'team_id' => [
                Rule::in(
                    array_merge(Auth::user()?->getTeamsUserCanAddRoutesTo()->pluck('id')->toArray() ?? [], [
                        null,
                        -1,
                    ]),
                ),
            ],
        ];
    }
}
