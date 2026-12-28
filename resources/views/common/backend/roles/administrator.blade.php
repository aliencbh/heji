@extends('common::backend.layout')

@section('page-title', '角色管理员')

@section('content')
    <h1 class="break-words text-2xl font-semibold tracking-tight">{{ $role->name }}的角色管理员</h1>
    @include('common::backend.roles.feedback')

    <section aria-labelledby="role-administrator-heading"
             class="mt-5 grid min-w-0 max-w-xl gap-4 rounded-xl border border-border bg-card p-5 text-sm">
        <h2 id="role-administrator-heading" class="text-base font-semibold">设置角色管理员</h2>
        <p class="text-muted-foreground">管理员人数不限，必须是当前角色中已验证邮箱的成员。新增管理员不会取消其他管理员的身份。</p>

        <form method="POST" action="{{ route($rolesRoute.'administrator.update', ['role' => $role->id], absolute: false) }}"
              class="grid min-w-0 gap-3">
            @csrf
            @method('PATCH')
            <input type="hidden" name="operation" value="assign">
            @php($oldUsername = old('username'))
            <label class="grid min-w-0 gap-2">
                <span class="font-medium">登录账号</span>
                <input type="text" name="username" minlength="3" maxlength="64" required
                       autocomplete="off" autocapitalize="none" spellcheck="false"
                       placeholder="请输入当前角色成员的登录账号"
                       value="{{ is_string($oldUsername) ? $oldUsername : '' }}"
                       class="min-h-11 w-full rounded-md border border-input bg-background px-3">
            </label>
            <button type="submit" class="min-h-11 w-fit rounded-md bg-primary px-4 font-medium text-primary-foreground">设置角色管理员</button>
        </form>

        <div class="grid min-w-0 gap-3 border-t border-border pt-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 id="role-administrator-list-heading" class="font-semibold">当前角色管理员</h3>
                <span class="text-muted-foreground">共 {{ $administrators->total() }} 个账号</span>
            </div>
            <div class="min-w-0 overflow-x-auto rounded-lg border border-border" role="region"
                 aria-labelledby="role-administrator-list-heading" tabindex="0">
                <table class="w-full min-w-[20rem] border-collapse text-left">
                    <thead class="bg-muted text-muted-foreground">
                        <tr>
                            <th scope="col" class="px-3 py-3">序号</th>
                            <th scope="col" class="px-3 py-3">登录账号</th>
                            <th scope="col" class="px-3 py-3 text-right">操作</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border">
                        @forelse ($administrators as $administrator)
                            <tr>
                                <td class="px-3 py-2">{{ $administrators->firstItem() + $loop->index }}</td>
                                <td class="break-all px-3 py-2 font-medium">{{ $administrator->username }}</td>
                                <td class="whitespace-nowrap px-3 py-2 text-right">
                                    <form method="POST" action="{{ route($rolesRoute.'administrator.update', ['role' => $role->id], absolute: false) }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="operation" value="revoke">
                                        <input type="hidden" name="account_id" value="{{ $administrator->id }}">
                                        <button type="submit" aria-label="取消 {{ $administrator->username }} 的管理员身份"
                                                class="min-h-11 rounded-md border border-destructive px-3 font-medium text-destructive">取消管理员</button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="px-3 py-6 text-center text-muted-foreground">暂无角色管理员</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($administrators->hasPages())
                {{ $administrators->links() }}
            @endif
            <p class="text-muted-foreground">取消管理员仅撤销管理身份，不移除角色成员或删除账号。</p>
        </div>
        <a href="{{ route($rolesRoute.'index', absolute: false) }}" class="inline-flex min-h-11 w-fit items-center underline">返回角色列表</a>
    </section>
@endsection
