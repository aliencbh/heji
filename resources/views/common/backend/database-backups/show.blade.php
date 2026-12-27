@extends('common::backend.layout')

@section('page-title', '数据库备份详情')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold tracking-tight">@yield('page-title')</h1>
        <div class="flex flex-wrap gap-3">
            @if ($entry->status === \App\common\Models\BackendDatabaseBackup::COMPLETED)
                <a href="{{ route($backupRoute.'download', ['entry' => $entry->id], absolute: false) }}" class="inline-flex min-h-11 items-center rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground">下载备份</a>
            @endif
            <a href="{{ route($backupRoute.'confirm-deletion', ['entry' => $entry->id], absolute: false) }}" class="inline-flex min-h-11 items-center rounded-md border border-input bg-card px-4 text-sm text-destructive">删除</a>
        </div>
    </div>

    @if (session('backup_status'))
        <p role="status" class="mt-3 text-sm">{{ session('backup_status') }}</p>
    @endif

    <dl class="my-5 grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-3 rounded-xl border border-border bg-card p-5 text-sm">
        <dt class="font-medium">文件名</dt><dd class="break-all font-mono">{{ $entry->file_name }}</dd>
        <dt class="font-medium">状态</dt><dd>{{ \App\common\Models\BackendDatabaseBackup::STATUSES[$entry->status] ?? $entry->status }}</dd>
        <dt class="font-medium">文件大小</dt><dd>{{ $entry->file_size === null ? '—' : number_format($entry->file_size).' bytes' }}</dd>
        <dt class="font-medium">SHA-256</dt><dd class="break-all font-mono">{{ $entry->sha256 ?? '—' }}</dd>
        <dt class="font-medium">开始时间（UTC）</dt><dd>{{ $entry->started_at->utc()->format('Y-m-d H:i:s') }}</dd>
        <dt class="font-medium">完成时间（UTC）</dt><dd>{{ $entry->completed_at?->utc()->format('Y-m-d H:i:s') ?? '—' }}</dd>
    </dl>

    @if ($entry->failure_message !== null)
        <section class="rounded-xl border border-destructive/40 bg-card p-5">
            <h2 class="font-medium text-destructive">失败信息</h2>
            <p class="mt-2 break-words whitespace-pre-wrap text-sm">{{ $entry->failure_message }}</p>
        </section>
    @endif
@endsection
