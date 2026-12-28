@extends('common::backend.layout')

@section('page-title', '角色权限')

@section('content')
    <h1 class="break-words text-2xl font-semibold tracking-tight">{{ $role->name }}的权限</h1>
    @if ($role->system_key === \App\common\Models\BackendRole::DEVELOPER)
        <p class="mt-5 rounded-xl border border-border bg-card p-5 text-sm">开发员权限由系统固定，不参与普通角色权限分配。</p>
    @else
        <section aria-label="已分配页面权限" class="mt-5 grid gap-4 rounded-xl border border-border bg-card p-5 text-sm">
            <p class="text-muted-foreground">当前页面仅供查看已分配权限。</p>
            @foreach (\App\common\Services\BackendPages::pages() as $page)
                @php($assigned = array_intersect_key($page['actions'], array_flip($role->pages)))
                @if ($assigned !== [])
                    <section class="rounded-lg border border-border p-4">
                        <h2 class="font-medium">{{ $page['label'] }}</h2>
                        <ul role="list" class="mt-2 flex flex-wrap gap-x-4 gap-y-2">
                            @foreach ($assigned as $permission => $label)
                                <li data-assigned-permission="{{ $permission }}">{{ $label }}</li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            @endforeach
            @if (array_intersect($role->pages, array_keys(\App\common\Services\BackendPages::labels())) === [])
                <p class="text-muted-foreground">暂无已分配页面权限</p>
            @endif
        </section>
    @endif
    <a href="{{ route($rolesRoute.'index', absolute: false) }}" class="mt-4 inline-flex min-h-11 items-center underline">返回角色列表</a>
@endsection
