@extends('common::backend.layout')

@section('page-title', '角色与页面权限')

@inject('roleAdministrators', 'App\common\Services\RoleAdministrators')

@section('content')
    <h1 class="text-2xl font-semibold tracking-tight">@yield('page-title')</h1>
    @include('common::backend.roles.feedback')
    @can($rolesCreateAbility)
        <form method="POST" action="{{ route($rolesRoute.'store', absolute: false) }}"
              class="mt-5 flex flex-wrap items-end gap-3 rounded-xl border border-border bg-card p-5 text-sm">
            @csrf
            @php($oldName = old('name'))
            <label class="grid min-w-0 flex-1 gap-2 sm:flex-none">
                <span class="font-medium">角色名称</span>
                <input name="name" maxlength="60" required value="{{ is_string($oldName) ? $oldName : '' }}"
                       class="min-h-11 w-full rounded-md border border-input bg-background px-3">
            </label>
            <button type="submit" class="min-h-11 rounded-md bg-primary px-4 font-medium text-primary-foreground">新增角色</button>
        </form>
    @endcan
    <ul role="list" class="my-5 divide-y divide-border rounded-xl border border-border bg-card text-sm">
        @foreach ($roles as $role)
            <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-2">
                <span class="min-w-0 break-words font-medium">{{ $role->name }}</span>
                <div class="flex flex-wrap items-center gap-x-4">
                    @can($rolesAdministratorAbility)
                        @if ($roleAdministrators->eligible($role))
                            <a href="{{ route($rolesRoute.'administrator.edit', ['role' => $role->id], absolute: false) }}"
                               aria-label="设置 {{ $role->name }} 的角色管理员" class="inline-flex min-h-11 items-center underline">角色管理员</a>
                        @endif
                    @endcan
                    @can($rolesViewAbility, [$role->id])
                        <a href="{{ route($rolesRoute.'edit', ['role' => $role->id], absolute: false) }}"
                           aria-label="查看 {{ $role->name }} 的权限" class="inline-flex min-h-11 items-center underline">查看权限</a>
                    @endcan
                    @can($rolesDeleteAbility)
                        @if ($roleAdministrators->eligible($role))
                            <a href="{{ route($rolesRoute.'confirm-deletion', ['role' => $role->id], absolute: false) }}"
                               aria-label="删除 {{ $role->name }}" class="inline-flex min-h-11 items-center text-destructive underline">删除</a>
                        @endif
                    @endcan
                </div>
            </li>
        @endforeach
    </ul>
    {{ $roles->links() }}
@endsection
