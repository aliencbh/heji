<?php

namespace App\common\Services;

use App\common\Models\BackendRole;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class RolePermissions
{
    /**
     * A scoped administrator can retain or revoke effective existing grants,
     * but cannot create or restore a grant. The fixed identities can grant
     * any currently assignable business permission within their role scope.
     *
     * @return list<string>
     */
    public function allowed(User $actor, string $module, BackendRole $role): array
    {
        Gate::forUser($actor)->authorize($module.'.roles.permissions', [$role->id]);
        abort_unless($role->exists && $role->system_key === null, 403);

        $catalog = array_keys(BackendPages::labels());
        if (Gate::forUser($actor)->allows($module.'.roles.create')) {
            return $catalog;
        }

        $effective = array_values(array_intersect($catalog, $role->pages));

        // Do not treat dormant legacy category operations as effective grants.
        if (! in_array('categories.index', $effective, true)) {
            $effective = array_values(array_filter(
                $effective,
                static fn (string $page): bool => ! str_starts_with($page, 'categories.'),
            ));
        }

        return $effective;
    }

    /** A concurrency token, not an authorization credential. */
    public function revision(BackendRole $role): string
    {
        $pages = $role->pages;
        sort($pages, SORT_STRING);

        return hash('sha256', json_encode([$role->id, $pages], JSON_THROW_ON_ERROR));
    }

    /**
     * Lock the role and the actor, reauthorize persisted identity, and validate
     * the submitted permission set against the current catalog and grant limit.
     *
     * @param  array<string, mixed>  $input
     */
    public function save(User $actor, string $module, string $roleId, array $input): void
    {
        $ability = $module.'.roles.permissions';
        Gate::forUser($actor)->authorize($ability, [$roleId]);

        DB::transaction(function () use ($actor, $module, $roleId, $input, $ability): void {
            $role = BackendRole::query()->where(function ($query): void {
                $query->whereNull('system_key')->orWhere('system_key', BackendRole::DEVELOPER);
            })->lockForUpdate()->findOrFail($roleId);
            abort_unless($role->system_key === null, 403);

            $actorId = $actor->getOriginal('id');
            abort_unless(is_int($actorId) && $actorId > 0, 403);
            $freshActor = User::query()->whereKey($actorId)->lockForUpdate()->first();
            abort_if($freshActor === null, 403);
            Gate::forUser($freshActor)->authorize($ability, [$roleId]);

            $catalog = array_keys(BackendPages::labels());
            $data = Validator::make($input, [
                'pages' => ['sometimes', 'array', 'list', 'max:'.count($catalog)],
                'pages.*' => ['string', 'distinct:strict', Rule::in($catalog)],
                // Existing developer automation may omit the token. Every
                // browser form and all delegated writes use a revision.
                'permission_revision' => [
                    Rule::requiredIf(Gate::forUser($freshActor)->denies($module.'.developer')),
                    'nullable', 'string', 'regex:/\A[0-9a-f]{64}\z/',
                ],
            ])->validate();

            if (isset($data['permission_revision'])
                && ! hash_equals($this->revision($role), $data['permission_revision'])) {
                throw ValidationException::withMessages([
                    'permission_revision' => '角色权限已发生变化，请刷新页面后重新设置。',
                ]);
            }

            $selected = $data['pages'] ?? [];
            $allowed = $this->allowed($freshActor, $module, $role);
            abort_if(array_diff($selected, $allowed) !== [], 403);

            if (! in_array('categories.index', $selected, true)) {
                foreach ($selected as $page) {
                    if (str_starts_with($page, 'categories.')) {
                        throw ValidationException::withMessages([
                            'pages' => '分配分类操作前，请先勾选分类管理。',
                        ]);
                    }
                }
            }

            // Preserve only the validated, currently assignable grants.
            // Existing database audit triggers record the change.
            $role->update(['pages' => $selected]);
        }, attempts: 3);
    }
}
