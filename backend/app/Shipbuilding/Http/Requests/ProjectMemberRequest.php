<?php

namespace App\Shipbuilding\Http\Requests;

use App\Models\User;
use App\Shipbuilding\Models\ProjectMember;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Give a surveyor or owner representative access to a project in the portal. */
class ProjectMemberRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $projectId = $this->route('project')?->id;

        return [
            'party' => ['required', Rule::in(ProjectMember::PARTIES)],
            'user_id' => ['required', 'integer', Rule::exists('users', 'id'),
                Rule::unique('sb_project_members', 'user_id')->where('project_id', $projectId)->whereNull('deleted_at'),
                function (string $attribute, mixed $value, \Closure $fail) {
                    $role = ProjectMember::ROLES[$this->input('party')] ?? null;
                    if ($role && ! User::find($value)?->hasRole($role)) {
                        $fail(__('Only a user with the :role role can be added for this party.', ['role' => __($role)]));
                    }
                }],
        ];
    }

    public function messages(): array
    {
        return ['user_id.unique' => __('This user is already a member of the project.')];
    }
}
