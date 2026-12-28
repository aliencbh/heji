<?php

namespace App\common\Http\Controllers;

use App\common\Models\BackendRole;
use App\common\Services\BackendPages;
use App\common\Services\RoleAdministrators;
use App\common\Services\RoleMemberships;
use App\common\Services\RolePermissions;
use App\Concerns\ProfileValidationRules;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use LogicException;

final class BackendRoleController extends Controller
{
    use ProfileValidationRules;

    public function index(Request $request): View
    {
        $view = $this->viewData($request);
        Gate::authorize($view['rolesManageAbility']);

        $roles = $this->activeRoles();
        if (Gate::denies($view['rolesCreateAbility'])) {
            $scope = app(RoleAdministrators::class)->managedRoleId($request->user());
            abort_if($scope === null, 403);
            $roles->whereKey($scope);
        }

        return view('common::backend.roles.index', [
            ...$view,
            'roles' => $roles->orderBy('id')->simplePaginate(25),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $view = $this->viewData($request);
        Gate::authorize($view['rolesCreateAbility']);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::notIn(['管理员', '开发员', '经理']), Rule::unique('backend_roles', 'name')],
        ]);

        try {
            $role = DB::transaction(function () use ($request, $view, $data): BackendRole {
                // Serialize with account revocation and recheck the persisted
                // actor identity immediately before the privileged write.
                $actor = User::query()->lockForUpdate()->find($request->user()?->getAuthIdentifier());
                abort_if($actor === null, 403);
                Gate::forUser($actor)->authorize($view['rolesCreateAbility']);

                // Never accept client-supplied pages, IDs or system flags.
                return BackendRole::query()->create(['name' => $data['name'], 'pages' => []]);
            }, attempts: 3);
        } catch (UniqueConstraintViolationException) {
            // A concurrent request may create the same name after validation.
            throw ValidationException::withMessages(['name' => '角色名称已存在。']);
        }

        if (Gate::allows($view['developerAbility'])) {
            return redirect()->route($view['rolesRoute'].'edit', ['role' => $role->id], 303)
                ->with('role_status', '已新增角色。');
        }

        // Preserve the manager's established post-creation list workflow.
        return redirect()->route($view['rolesRoute'].'index', status: 303)
            ->with('role_status', '已新增角色。');
    }

    public function edit(Request $request, string $role): View
    {
        $view = $this->viewData($request);
        Gate::authorize($view['rolesViewAbility'], [$role]);
        $record = $this->activeRoles()->findOrFail($role);

        $developer = Gate::allows($view['developerAbility']);
        $canEdit = $record->system_key === null
            && Gate::allows($view['rolesPermissionsAbility'], [$role]);

        if (! $developer && ! $canEdit) {
            return view('common::backend.roles.readonly', [
                ...$view,
                'role' => $record,
            ]);
        }

        $editor = app(RolePermissions::class);
        $allowed = $canEdit
            ? $editor->allowed($request->user(), $view['module'], $record)
            : [];
        $permissionPages = [];
        foreach (BackendPages::pages() as $key => $page) {
            $page['actions'] = array_intersect_key($page['actions'], array_fill_keys($allowed, true));
            if ($page['actions'] !== []) {
                $permissionPages[$key] = $page;
            }
        }

        // Membership data is queried only after its independent role gate.
        $members = $record->system_key === null
            && Gate::allows($view['rolesMembershipAbility'], [$role])
            ? app(RoleMemberships::class)->members($request->user(), $view['module'], $record)
            : null;

        return view('common::backend.roles.edit', [
            ...$view,
            'role' => $record,
            'members' => $members,
            'canTransferMembers' => Gate::allows($view['rolesCreateAbility']),
            'permissionPages' => $permissionPages,
            'permissionRevision' => $editor->revision($record),
            'limitedPermissions' => Gate::denies($view['rolesCreateAbility']),
        ]);
    }

    public function update(Request $request, string $role): RedirectResponse
    {
        $view = $this->viewData($request);
        Gate::authorize($view['rolesPermissionsAbility'], [$role]);

        app(RolePermissions::class)->save(
            $request->user(),
            $view['module'],
            $role,
            $request->only(['pages', 'permission_revision']),
        );

        return redirect()->route($view['rolesRoute'].'edit', ['role' => $role], 303)
            ->with('role_status', '已保存页面权限。');
    }

    public function membership(Request $request, string $role): RedirectResponse
    {
        $view = $this->viewData($request);
        Gate::authorize($view['rolesMembershipAbility'], [$role]);

        $username = $request->input('username');
        if (is_string($username)) {
            $request->merge(['username' => Str::lower(trim($username))]);
        }

        $data = $request->validate([
            'username' => $this->usernameFormatRules(),
            'operation' => ['required', 'string', Rule::in(['assign', 'remove'])],
            'account_id' => [
                Rule::requiredIf($request->input('operation') === 'remove' && Gate::denies($view['developerAbility'])),
                'prohibited_if:operation,assign',
                'nullable', 'integer', 'min:1',
            ],
        ]);

        app(RoleMemberships::class)->change(
            $request->user(),
            $view['module'],
            $role,
            $data['operation'],
            $data['username'],
            isset($data['account_id']) ? (int) $data['account_id'] : null,
        );

        return redirect()->route($view['rolesRoute'].'edit', ['role' => $role], 303)
            ->with('role_status', $data['operation'] === 'assign' ? '已分配账号角色。' : '已移除账号角色。');
    }

    public function confirmDeletion(Request $request, string $role): View
    {
        $view = $this->viewData($request);
        Gate::authorize($view['rolesDeleteAbility']);

        // Capture a consistent confirmation under the same locking order
        // used for deletion. Release the locks before rendering the page.
        [$record, $snapshot] = DB::transaction(function () use ($request, $role, $view): array {
            $record = $this->lockDeletionTarget($request, $role, $view['rolesDeleteAbility']);

            return [$record, $this->deletionSnapshot($record)];
        }, attempts: 3);

        return view('common::backend.roles.delete', [
            ...$view,
            'role' => $record,
            'memberCount' => $snapshot['members'],
            'administratorCount' => $snapshot['administrators'],
            'deleteUrl' => URL::temporarySignedRoute(
                $view['rolesRoute'].'destroy',
                now()->addMinutes(10),
                [
                    'role' => $role,
                    'confirmed_by' => $request->user()?->getAuthIdentifier(),
                    'confirmed_profile' => config('heji.profile'),
                    'deletion_revision' => $snapshot['revision'],
                ],
                absolute: false,
            ),
        ]);
    }

    public function destroy(Request $request, string $role): RedirectResponse
    {
        abort_unless($request->query('confirmed_by') === (string) $request->user()?->getAuthIdentifier()
            && $request->query('confirmed_profile') === config('heji.profile'), 403);

        $view = $this->viewData($request);
        Gate::authorize($view['rolesDeleteAbility']);

        DB::transaction(function () use ($request, $role, $view): void {
            $record = $this->lockDeletionTarget($request, $role, $view['rolesDeleteAbility']);

            // Old links issued before this feature must be reconfirmed.
            // The signed URL binds the revision to this actor, role and site.
            $revision = $request->query('deletion_revision');
            abort_unless(is_string($revision) && preg_match('/\A[0-9a-f]{64}\z/', $revision) === 1,
                403, '删除确认已失效，请重新打开确认页面。');

            $snapshot = $this->deletionSnapshot($record);
            abort_unless(hash_equals($snapshot['revision'], $revision),
                409, '角色权限或成员已发生变化，请重新确认删除。');

            // The existing foreign key unlinks members, and the database
            // trigger revokes their role-admin flags. Accounts are retained.
            $record->delete();
        }, attempts: 3);

        return redirect()->route($view['rolesRoute'].'index', status: 303)
            ->with('role_status', '已删除角色。');
    }

    /**
     * Must be called inside a transaction. Lock the role before the actor,
     * matching the order used by role permission and membership mutations.
     */
    private function lockDeletionTarget(Request $request, string $role, string $ability): BackendRole
    {
        $record = $this->activeRoles()->lockForUpdate()->findOrFail($role);
        abort_unless(app(RoleAdministrators::class)->eligible($record), 403);

        $actor = User::query()->lockForUpdate()->find($request->user()?->getAuthIdentifier());
        abort_if($actor === null, 403);
        Gate::forUser($actor)->authorize($ability);

        return $record;
    }

    /**
     * Capture the current role and its associated accounts without loading
     * credentials or contact details. The caller holds the role row lock.
     * Lock associated user rows in ID order so membership transfers out of
     * this role cannot race the final comparison and deletion.
     *
     * @return array{revision: string, members: int, administrators: int}
     */
    private function deletionSnapshot(BackendRole $role): array
    {
        $pages = $role->pages;
        sort($pages, SORT_STRING);

        $hash = hash_init('sha256');
        hash_update($hash, json_encode([
            'role-deletion-v1', $role->id, $role->name, $role->system_key, $pages,
        ], JSON_THROW_ON_ERROR)."\n");

        $members = 0;
        $administrators = 0;

        // Process large roles in bounded batches. The parent row lock
        // serializes new assignments through the existing role services.
        foreach (User::query()
            ->where('backend_role_id', $role->id)
            ->select(['id', 'is_role_admin', 'email_verified_at'])
            ->lockForUpdate()
            ->lazyById(250, 'id') as $member) {
            $members++;
            if ($member->is_role_admin) {
                $administrators++;
            }

            hash_update($hash, json_encode([
                $member->id, $member->is_role_admin, $member->email_verified_at !== null,
            ], JSON_THROW_ON_ERROR)."\n");
        }

        return [
            'revision' => hash_final($hash),
            'members' => $members,
            'administrators' => $administrators,
        ];
    }

    /** @return Builder<BackendRole> */
    private function activeRoles(): Builder
    {
        // Fail closed even during a rolling deployment before the data
        // migration has removed the retired administrator record.
        return BackendRole::query()->where(function (Builder $query): void {
            $query->whereNull('system_key')
                ->orWhere('system_key', BackendRole::DEVELOPER);
        });
    }

    /** @return array{module: string, siteName: string, homeRoute: string, rolesRoute: string, rolesManageAbility: string, rolesCreateAbility: string, rolesAdministratorAbility: string, rolesViewAbility: string, rolesDeleteAbility: string, rolesPermissionsAbility: string, rolesMembershipAbility: string, developerAbility: string} */
    private function viewData(Request $request): array
    {
        $module = Str::before((string) $request->route()?->getName(), '.');
        $site = match ($module) {
            'shop' => '店铺后台',
            'stock' => '库存后台',
            'recipe' => '食谱后台',
            default => throw new LogicException('Role route is missing its backend module.'),
        };

        return [
            'module' => $module,
            'siteName' => $site,
            'homeRoute' => $module.'.backend.home',
            'rolesRoute' => $module.'.backend.roles.',
            'rolesManageAbility' => $module.'.roles.manage',
            'rolesCreateAbility' => $module.'.roles.create',
            'rolesAdministratorAbility' => $module.'.roles.administrator',
            'rolesViewAbility' => $module.'.roles.view',
            'rolesDeleteAbility' => $module.'.roles.delete',
            'rolesPermissionsAbility' => $module.'.roles.permissions',
            'rolesMembershipAbility' => $module.'.roles.membership',
            'developerAbility' => $module.'.developer',
        ];
    }
}
