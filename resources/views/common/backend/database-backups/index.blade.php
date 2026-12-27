@extends('common::backend.layout')

@section('page-title', '数据库备份')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold tracking-tight">@yield('page-title')</h1>
        <form method="POST" action="{{ route($backupRoute.'store', absolute: false) }}">
            @csrf
            <button type="submit" class="inline-flex min-h-11 items-center rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground">
                立即完整备份
            </button>
        </form>
    </div>

    @if (session('backup_status'))
        <p role="status" class="mt-3 text-sm">{{ session('backup_status') }}</p>
    @endif

    @if ($errors->any())
        <ul role="alert" class="mt-3 list-disc space-y-1 pl-5 text-sm text-destructive">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <section aria-labelledby="backup-settings" class="my-5 rounded-xl border border-border bg-card p-5">
        <h2 id="backup-settings" class="text-lg font-semibold">自动备份设置</h2>
        <form method="POST" action="{{ route($backupRoute.'settings.update', absolute: false) }}" class="mt-4 flex flex-wrap items-end gap-4 text-sm">
            @csrf
            <label class="grid gap-2">
                自动备份
                <span class="flex min-h-11 items-center gap-2">
                    <input type="hidden" name="enabled" value="0">
                    <input type="checkbox" name="enabled" value="1" @checked(old('enabled', $settings->enabled))>
                    <span>启用</span>
                </span>
            </label>
            <label class="grid gap-2">
                间隔（分钟）
                <input type="number" name="interval_minutes" min="1" max="43200" required value="{{ old('interval_minutes', $settings->interval_minutes) }}"
                       class="min-h-11 w-44 rounded-md border border-input bg-background px-3">
            </label>
            <button type="submit" class="min-h-11 rounded-md border border-input bg-background px-4 font-medium">保存设置</button>
        </form>
        <p class="mt-3 text-sm text-muted-foreground">系统每分钟检查一次，到达间隔后创建完整 PostgreSQL 备份。</p>
    </section>

    <form method="GET" action="{{ route($backupRoute.'index', absolute: false) }}" class="my-5 flex flex-wrap items-end gap-3 text-sm">
        <label class="grid gap-2">
            开始日期
            <input type="date" name="from" value="{{ $filter['from'] ?? '' }}" class="min-h-11 rounded-md border border-input bg-card px-3">
        </label>
        <label class="grid gap-2">
            结束日期
            <input type="date" name="to" value="{{ $filter['to'] ?? '' }}" class="min-h-11 rounded-md border border-input bg-card px-3">
        </label>
        <button type="submit" class="min-h-11 rounded-md border border-input bg-card px-4 font-medium">筛选</button>
        <a href="{{ route($backupRoute.'index', absolute: false) }}" class="inline-flex min-h-11 items-center rounded-md border border-input px-4">清除</a>
    </form>

    <div tabindex="0" role="region" aria-label="数据库备份，可横向滚动" class="overflow-x-auto rounded-xl border border-border bg-card text-sm focus-visible:outline-2 focus-visible:outline-ring">
        <table class="w-full whitespace-nowrap text-left">
            <thead class="bg-muted">
                <tr>
                    <th scope="col" class="p-3">文件名</th>
                    <th scope="col" class="p-3">状态</th>
                    <th scope="col" class="p-3">大小</th>
                    <th scope="col" class="p-3">开始时间（UTC）</th>
                    <th scope="col" class="p-3">完成时间（UTC）</th>
                    <th scope="col" class="p-3">操作</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($backups as $backup)
                    <tr class="border-t border-border">
                        <td class="p-3 font-mono">{{ $backup->file_name }}</td>
                        <td class="p-3">{{ \App\common\Models\BackendDatabaseBackup::STATUSES[$backup->status] ?? $backup->status }}</td>
                        <td class="p-3">{{ $backup->file_size === null ? '—' : number_format($backup->file_size).' bytes' }}</td>
                        <td class="p-3">{{ $backup->started_at->utc()->format('Y-m-d H:i:s') }}</td>
                        <td class="p-3">{{ $backup->completed_at?->utc()->format('Y-m-d H:i:s') ?? '—' }}</td>
                        <td class="p-3">
                            <a href="{{ route($backupRoute.'show', ['entry' => $backup->id], absolute: false) }}" class="underline">查看</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-5 text-center text-muted-foreground">没有符合条件的数据库备份。</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-5">{{ $backups->links() }}</div>
@endsection
