@extends('common::backend.layout')

@section('page-title', '角色权限')

@push('scripts')
    <script src="{{ asset('common/js/backend-roles.js') }}?v=2" defer></script>
@endpush

@section('content')
    <h1 class="break-words text-2xl font-semibold tracking-tight">{{ $role->name }}的权限</h1>
    @include('common::backend.roles.feedback')
    @if ($role->system_key === \App\common\Models\BackendRole::DEVELOPER)
        <p class="mt-5 rounded-xl border border-border bg-card p-5 text-sm">本站账号 ID 为 1 且已验证邮箱时拥有开发员权限，可访问全部后台页面。</p>
    @else
        @php($selected = $role->pages)
        <form method="POST" action="{{ route($rolesRoute.'update', ['role' => $role->id], absolute: false) }}"
              class="mt-5 grid gap-4 rounded-xl border border-border bg-card p-5 text-sm">
            @csrf
            @method('PATCH')
            <input type="hidden" name="permission_revision" value="{{ $permissionRevision }}">
            @if ($limitedPermissions)
                <p class="text-muted-foreground">只能保留或取消当前已分配的权限。取消后，须由开发员或经理重新授权。</p>
            @endif
            <p class="text-muted-foreground">分配分类操作前，请先勾选分类管理。</p>
            @if ($permissionPages === [])
                <p class="text-muted-foreground">暂无可调整的页面权限。</p>
            @endif
            @foreach ($permissionPages as $page)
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

        @if ($members !== null)
            <section aria-labelledby="backend-role-members-heading"
                     class="mt-5 grid min-w-0 max-w-xl gap-4 rounded-xl border border-border bg-card p-5 text-sm">
                <h2 id="backend-role-members-heading" class="text-base font-semibold">账号角色</h2>
                @if ($canTransferMembers)
                    <p class="text-muted-foreground">分配后，此角色会替换该账号当前通过页面分配的角色。更换角色时，原角色管理员身份自动取消。</p>
                @else
                    <p class="text-muted-foreground">只能分配尚未分配角色且已验证邮箱的账号，或移除当前角色的普通成员。</p>
                @endif

                <form method="POST" action="{{ route($rolesRoute.'membership', ['role' => $role->id], absolute: false) }}"
                      class="grid min-w-0 gap-3">
                    @csrf
                    @php($oldUsername = old('operation') === 'remove' ? null : old('username'))
                    <label class="grid min-w-0 gap-2">
                        <span class="font-medium">登录账号</span>
                        <input type="text" name="username" minlength="3" maxlength="64" required
                               autocomplete="off" autocapitalize="none" spellcheck="false"
                               placeholder="请输入登录账号"
                               value="{{ is_string($oldUsername) ? $oldUsername : '' }}"
                               class="min-h-11 w-full rounded-md border border-input bg-background px-3">
                    </label>
                    <button type="submit" name="operation" value="assign"
                            class="min-h-11 w-fit rounded-md bg-primary px-4 font-medium text-primary-foreground">分配此角色</button>
                </form>

                <div class="grid min-w-0 gap-3 border-t border-border pt-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 id="backend-role-member-list-heading" class="font-semibold">已分配账号</h3>
                        <span class="text-muted-foreground">共 {{ $members->total() }} 个账号</span>
                    </div>
                    <p class="text-muted-foreground">删除仅解除当前角色关联，不会删除账号。</p>
                    <noscript>
                        <p class="text-muted-foreground">请启用 JavaScript 后再删除账号角色，以便确认操作。</p>
                    </noscript>
                    <div class="min-w-0 overflow-x-auto rounded-lg border border-border"
                         role="region" aria-labelledby="backend-role-member-list-heading" tabindex="0">
                        <table class="w-full min-w-[22rem] border-collapse text-left">
                            <thead class="bg-muted text-muted-foreground">
                                <tr>
                                    <th scope="col" class="whitespace-nowrap px-3 py-3 font-medium">序号</th>
                                    <th scope="col" class="px-3 py-3 font-medium">登录账号</th>
                                    <th scope="col" class="whitespace-nowrap px-3 py-3 text-right font-medium">操作</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border">
                                @forelse ($members as $member)
                                    <tr>
                                        <td class="whitespace-nowrap px-3 py-2 tabular-nums">{{ $members->firstItem() + $loop->index }}</td>
                                        <td class="break-all px-3 py-2 font-medium">
                                            {{ $member->username }}
                                            @if ($member->is_role_admin)
                                                <span class="ml-1 text-xs text-muted-foreground">（角色管理员）</span>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-3 py-2 text-right">
                                            @if ($canTransferMembers || ! $member->is_role_admin)
                                                <form method="POST"
                                                      action="{{ route($rolesRoute.'membership', ['role' => $role->id], absolute: false) }}"
                                                      data-confirm-role-removal="{{ $member->username }}">
                                                    @csrf
                                                    <input type="hidden" name="operation" value="remove">
                                                    <input type="hidden" name="username" value="{{ $member->username }}">
                                                    <input type="hidden" name="account_id" value="{{ $member->id }}">
                                                    <button type="submit" data-role-removal-submit disabled
                                                            aria-label="删除 {{ $member->username }} 的角色关联"
                                                            class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-md border border-destructive px-3 font-medium text-destructive hover:bg-destructive/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-destructive disabled:cursor-not-allowed disabled:opacity-50">
                                                        <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" class="size-4 shrink-0">
                                                            <path d="M3 6h18M9 6V4h6v2m4 0-1 14H6L5 6m5 4v6m4-6v6"/>
                                                        </svg>
                                                        删除
                                                    </button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="px-3 py-6 text-center text-muted-foreground">暂无已分配账号</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if ($members->hasPages())
                        {{ $members->links() }}
                    @endif
                </div>
            </section>
        @endif
    @endif
@endsection
