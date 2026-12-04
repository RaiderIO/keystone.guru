<?php

namespace App\Http\Requests;

use App\Models\Laratrust\Role;
use App\Service\Database\Dtos\OrphanAuditRelation;
use App\Service\Database\OrphanAuditServiceInterface;
use Auth;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use UnexpectedValueException;

class AdminToolsDatabaseOrphanAuditBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Auth::user()?->hasRole(Role::ROLE_ADMIN) ?? false;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'relation' => ['required', 'string', Rule::in($this->getRelations()->keys()->all())],
        ];
    }

    public function getRelation(): OrphanAuditRelation
    {
        $key = $this->validated('relation');

        return $this->getRelations()->get($key)
            ?? throw new UnexpectedValueException(sprintf('The validated orphan audit relation %s does not exist', $key));
    }

    /**
     * @return Collection<string, OrphanAuditRelation>
     */
    private function getRelations(): Collection
    {
        return once(fn(): Collection => app(OrphanAuditServiceInterface::class)->discoverRelations(true));
    }
}
