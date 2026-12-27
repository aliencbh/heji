@extends('common::backend.layout')

@section('page-title', '错误日志详情')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold tracking-tight">@yield('page-title')</h1>
        <a href="{{ route($errorRoute.'confirm-deletion', ['entry' => $entry->id], absolute: false) }}"
           class="inline-flex min-h-11 items-center rounded-md border border-input bg-card px-4 text-sm text-destructive">删除</a>
    </div>

    @if (session('error_log_status'))
        <p role="status" class="mt-3 text-sm">{{ session('error_log_status') }}</p>
    @endif

    <dl class="my-5 grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-2 rounded-xl border border-border bg-card p-5 text-sm">
        <dt class="font-medium">类型</dt><dd>{{ \App\common\Models\BackendErrorLog::KINDS[$entry->kind] }}</dd>
        <dt class="font-medium">来源</dt><dd class="break-words">{{ $entry->source }}</dd>
        <dt class="font-medium">级别</dt><dd>{{ \App\common\Models\BackendErrorLog::LEVELS[$entry->level] }}</dd>
        <dt class="font-medium">状态</dt><dd>{{ $entry->resolved ? '已处理' : '待处理' }}</dd>
        <dt class="font-medium">时间（UTC）</dt><dd>{{ $entry->occurred_at->utc()->format('Y-m-d H:i:s.u') }}</dd>
    </dl>

    <div class="grid min-w-0 gap-4">
        <section class="rounded-xl border border-border bg-card p-5">
            <h2 class="font-medium">错误消息</h2>
            <p class="mt-2 break-words whitespace-pre-wrap text-sm">{{ $entry->message }}</p>
        </section>
        <section class="rounded-xl border border-border bg-card p-5">
            <h2 class="font-medium">处理备注</h2>
            <p class="mt-2 break-words whitespace-pre-wrap text-sm">{{ $entry->notes ?? '暂无备注' }}</p>
        </section>
    </div>
@endsection
