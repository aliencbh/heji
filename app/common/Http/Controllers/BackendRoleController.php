<?php

namespace App\common\Http\Controllers;

use App\common\Models\BackendRole;
use App\common\Services\BackendPages;
use App\common\Services\RolePermissions;
use App\common\Services\RoleAdministrators;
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

        // Membership is a separate ability. Do not load member account
        // information for managers or scoped administrators in this phase.
        $members = ! $developer || $record->system_key !== null
            ? null
            : User::query()
                ->where('backend_role_id', $record->id)
                ->where('id', '>', User::MANAGER_ID)
                ->whereNotNull('username')
                ->orderBy('username')
                ->orderBy('id')
                ->paginate(25, ['id', 'username'], 'members_page');

        return view('common::backend.roles.edit', [
            ...$view,
            'role' => $record,
            'members' => $members,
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
        $data = $request->validate([
            'username' => $this->usernameFormatRules(),
            'operation' => ['required', 'string', Rule::in(['assign', 'remove'])],
            'account_id' => ['sometimes', 'required', 'integer', 'min:1'],
        ]);

        DB::transaction(function () use ($data, $role): void {
            $record = $this->activeRoles()->lockForUpdate()->findOrFail($role);
            abort_if($record->system_key === BackendRole::DEVELOPER, 403);

            $accountQuery = User::query()
                ->where('username', Str::lower($data['username']));

            // Bind both identifiers when removing a row.
            if ($data['operation'] === 'remove' && isset($data['account_id'])) {
                $accountQuery->whereKey($data['account_id']);
            }

            $account = $accountQuery->lockForUpdate()->first();

            if ($data['operation'] === 'assign' && $account === null) {
                throw ValidationException::withMessages(['username' => '找不到账号']);
            }

            // Neither reserved identity can be reassigned as a business member.
            if ($account === null || $account->id <= User::MANAGER_ID) {
                throw ValidationException::withMessages(['username' => '找不到可通过此页面调整角色的账号。']);
            }

            if ($data['operation'] === 'remove') {
                if ($account->backend_role_id !== $record->id) {
                    throw ValidationException::withMessages(['username' => '此账号没有当前角色。']);
                }

                $account->forceFill(['backend_role_id' => null])->save();

                return;
            }

            if ($account->email_verified_at === null) {
                throw ValidationException::withMessages(['username' => '请先完成账号邮箱验证。']);
            }

            $account->forceFill(['backend_role_id' => $record->id])->save();
        }, attempts: 3);

        return redirect()->route($this->viewData($request)['rolesRoute'].'edit', ['role' => $role], 303)
            ->with('role_status', $data['operation'] === 'assign' ? '已分配账号角色。' : '已移除账号角色。');
    }

    public function confirmDeletion(Request $request, string $role): View
    {
        $view = $this->viewData($request);
        Gate::authorize($view['rolesDeleteAbility']);
        $record = $this->activeRoles()->findOrFail($role);
        abort_unless(app(RoleAdministrators::class)->eligible($record), 403);

        return view('common::backend.roles.delete', [
            ...$view,
            'role' => $record,
            'deleteUrl' => URL::temporarySignedRoute(
                $view['rolesRoute'].'destroy',
                now()->addMinutes(10),
                ['role' => $role, 'confirmed_by' => $request->user()?->getAuthIdentifier(), 'confirmed_profile' => config('heji.profile')],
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
            $record = $this->activeRoles()->lockForUpdate()->findOrFail($role);
            abort_unless(app(RoleAdministrators::class)->eligible($record), 403);

            $actor = User::query()->lockForUpdate()->find($request->user()?->getAuthIdentifier());
            abort_if($actor === null, 403);
            Gate::forUser($actor)->authorize($view['rolesDeleteAbility']);

            // The existing foreign key unlinks members, and the database
            // trigger revokes their role-admin flags. Accounts are retained.
            $record->delete();
        }, attempts: 3);

        return redirect()->route($view['rolesRoute'].'index', status: 303)
            ->with('role_status', '已删除角色。');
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

    /** @return array{module: string, siteName: string, homeRoute: string, rolesRoute: string, rolesManageAbility: string, rolesCreateAbility: string, rolesAdministratorAbility: string, rolesViewAbility: string, rolesDeleteAbility: string, rolesPermissionsAbility: string, developerAbility: string} */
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
            'developerAbility' => $module.'.developer',
        ];
    }
}
