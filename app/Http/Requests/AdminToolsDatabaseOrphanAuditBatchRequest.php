<?php

namespace App\Http\Requests;

use App\Models\Laratrust\Role;
use App\Service\Database\Dtos\OrphanAuditRelation;
use App\Service\Database\OrphanAuditServiceInterface;
use Auth;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

class AdminToolsDatabaseOrphanAuditBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Auth::user()->hasRole(Role::ROLE_ADMIN);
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
        return $this->getRelations()->get($this->validated('relation'));
    }

    /**
     * @return Collection<string, OrphanAuditRelation>
     */
    private function getRelations(): Collection
    {
        return once(fn(): Collection => app(OrphanAuditServiceInterface::class)->discoverRelations(true));
    }
}
