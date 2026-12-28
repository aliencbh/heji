@extends('common::backend.layout')

@section('page-title', '角色权限')

@push('scripts')
    <script src="{{ asset('common/js/backend-roles.js') }}" defer></script>
@endpush

@section('content')
    <h1 class="break-words text-2xl font-semibold tracking-tight">{{ $role->name }}的权限</h1>
    @include('common::backend.roles.feedback')

    @if ($role->system_key === \App\common\Models\BackendRole::DEVELOPER)
        <p class="mt-5 rounded-xl border border-border bg-card p-5 text-sm">本站账号 ID 为 1 且已验证邮箱时拥有开发员权限，可访问全部后台页面。</p>
    @else
        @php($selected = $errors->has('pages') || $errors->has('pages.*') ? (array) old('pages', []) : $role->pages)

        <form method="POST" action="{{ route($rolesRoute.'update', ['role' => $role->id], absolute: false) }}"
              class="mt-5 grid gap-4 rounded-xl border border-border bg-card p-5 text-sm">
            @csrf
            @method('PATCH')
            <p class="text-muted-foreground">分配分类操作前，请先勾选分类管理。</p>
            @foreach (\App\common\Services\BackendPages::pages() as $page)
                <fieldset data-permission-group data-page-controller="{{ $page['controller'] }}" class="rounded-lg border border-border px-4 pb-3">
                    <legend class="px-2 font-medium">
                        <label class="inline-flex items-center gap-2">
                            <input type="checkbox" data-select-group disabled class="backend-permission-native" style="all:revert !important;display:inline-block !important;position:static !important;width:1rem !important;height:1rem !important;margin:0 !important;opacity:1 !important;visibility:visible !important;appearance:auto !important;-webkit-appearance:checkbox !important" aria-label="全选 {{ $page['label'] }}">
                            {{ $page['label'] }}
                        </label>
                    </legend>
                    <div class="flex flex-wrap gap-x-5">
                        @foreach ($page['actions'] as $permission => $label)
                            <label class="inline-flex min-h-11 items-center gap-2">
                                <input type="checkbox" name="pages[]" value="{{ $permission }}" class="backend-permission-native" style="all:revert !important;display:inline-block !important;position:static !important;width:1rem !important;height:1rem !important;margin:0 !important;opacity:1 !important;visibility:visible !important;appearance:auto !important;-webkit-appearance:checkbox !important" aria-label="{{ $label }}" @checked(in_array($permission, $selected, true))>
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach

            <button type="submit" class="min-h-11 w-fit rounded-md bg-primary px-4 font-medium text-primary-foreground">保存权限</button>
        </form>

        <form method="POST" action="{{ route($rolesRoute.'membership', ['role' => $role->id], absolute: false) }}"
              class="mt-5 grid max-w-xl gap-3 rounded-xl border border-border bg-card p-5 text-sm">
            @csrf
            <h2 class="text-base font-semibold">账号角色</h2>
            @php($oldUsername = old('username'))
            <p class="text-muted-foreground">分配后，此角色会替换该账号当前通过页面分配的角色。</p>
            <label class="grid gap-2">
                <span class="font-medium">登录账号</span>
                <input type="text" name="username" minlength="3" maxlength="64" required
                       autocomplete="off" autocapitalize="none" spellcheck="false"
                       value="{{ is_string($oldUsername) ? $oldUsername : '' }}"
                       class="min-h-11 w-full rounded-md border border-input bg-background px-3">
            </label>
            <div class="flex flex-wrap items-center gap-3">
                <button type="submit" name="operation" value="assign" class="min-h-11 rounded-md bg-primary px-4 font-medium text-primary-foreground">分配此角色</button>
                <button type="submit" name="operation" value="remove" class="min-h-11 rounded-md border border-input px-4">移除此角色</button>
            </div>
        </form>
    @endif
@endsection
