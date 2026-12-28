<?php

namespace App\common\Http\Controllers;

use App\common\Models\BackendRole;
use App\common\Services\RoleAdministrators;
use App\Concerns\ProfileValidationRules;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use LogicException;

final class BackendRoleAdministratorController extends Controller
{
    use ProfileValidationRules;

    public function edit(Request $request, string $role, RoleAdministrators $administrators): View
    {
        $view = $this->viewData($request);
        Gate::authorize($view['administratorAbility']);

        $record = BackendRole::query()->findOrFail($role);
        abort_unless($administrators->eligible($record), 403);

        return view('common::backend.roles.administrator', [
            ...$view,
            'role' => $record,
            'administrators' => $administrators->members($record),
        ]);
    }

    public function update(Request $request, string $role, RoleAdministrators $administrators): RedirectResponse
    {
        $view = $this->viewData($request);
        Gate::authorize($view['administratorAbility']);

        $data = $request->validate([
            'operation' => ['required', 'string', Rule::in(['assign', 'revoke'])],
            'account_id' => ['required_if:operation,revoke', 'prohibited_if:operation,assign', 'nullable', 'integer', 'min:3'],
        ]);

        $username = null;
        if ($data['operation'] === 'assign') {
            $input = $request->input('username');
            if (is_string($input)) {
                $request->merge(['username' => Str::lower(trim($input))]);
            }

            $account = $request->validate(['username' => $this->usernameFormatRules()]);
            $username = $account['username'];
        }

        $administrators->change(
            $request->user(),
            $view['module'],
            $role,
            $data['operation'],
            $username,
            $data['operation'] === 'revoke' ? (int) $data['account_id'] : null,
        );

        return redirect()->route($view['rolesRoute'].'administrator.edit', ['role' => $role], 303)
            ->with('role_status', $username === null ? '已取消角色管理员。' : '已设置角色管理员。');
    }

    /** @return array{module: string, siteName: string, homeRoute: string, rolesRoute: string, administratorAbility: string} */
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
            'administratorAbility' => $module.'.roles.administrator',
        ];
    }
}
