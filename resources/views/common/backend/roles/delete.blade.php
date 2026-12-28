@extends('common::backend.layout')

@section('page-title', '删除角色')

@section('content')
    <h1 class="text-2xl font-semibold tracking-tight">@yield('page-title')</h1>
    <form method="POST" action="{{ $deleteUrl }}" class="mt-5 grid max-w-xl gap-4 rounded-xl border border-border bg-card p-5 text-sm">
        @csrf
        @method('DELETE')
        <p class="break-words">确定删除角色「{{ $role->name }}」吗？使用该角色的账号将失去该角色授予的权限。</p>

        <dl class="grid gap-2 rounded-lg border border-border p-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <dt class="text-muted-foreground">关联账号</dt>
                <dd class="font-medium" data-role-delete-member-count>{{ $memberCount }}</dd>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <dt class="text-muted-foreground">角色管理员</dt>
                <dd class="font-medium" data-role-delete-administrator-count>{{ $administratorCount }}</dd>
            </div>
        </dl>

        <p>删除角色不会删除用户账号，但会解除账号的角色关联及对应管理员身份。</p>
        <p class="text-muted-foreground">确认链接有效期为 10 分钟。如果角色权限、关联账号或管理员状态与确认时不一致，需要重新打开确认页面。</p>

        <div class="flex flex-wrap items-center gap-3">
            <a href="{{ route($rolesRoute.'index', absolute: false) }}" class="inline-flex min-h-11 items-center rounded-md border border-input px-4">取消</a>
            <button type="submit" class="min-h-11 rounded-md bg-destructive px-4 font-medium text-white">确认删除</button>
        </div>
    </form>
@endsection
