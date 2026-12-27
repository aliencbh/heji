@extends('common::backend.layout')

@section('page-title', '测试日志详情')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold tracking-tight">@yield('page-title')</h1>
        <a href="{{ route($testRoute.'confirm-deletion', ['entry' => $entry->id], absolute: false) }}"
           class="inline-flex min-h-11 items-center rounded-md border border-input bg-card px-4 text-sm text-destructive">删除</a>
    </div>

    @if (session('test_log_status'))
        <p role="status" class="mt-3 text-sm">{{ session('test_log_status') }}</p>
    @endif

    <dl class="my-5 grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-2 rounded-xl border border-border bg-card p-5 text-sm">
        <dt class="font-medium">测试名称</dt><dd class="break-words">{{ $entry->title }}</dd>
        <dt class="font-medium">分类</dt><dd class="break-words">{{ $scopes[$entry->scope] }}</dd>
        <dt class="font-medium">来源</dt><dd>{{ $entry->summary === null ? '人工登记' : '自动测试' }}</dd>
        <dt class="font-medium">结果</dt><dd>{{ \App\common\Models\BackendTestLog::STATUSES[$entry->status] }}</dd>
        <dt class="font-medium">记录时间（UTC）</dt><dd>{{ $entry->created_at->utc()->format('Y-m-d H:i:s') }}</dd>
    </dl>

    @if ($entry->summary !== null)
        <section class="rounded-xl border border-border bg-card p-5">
            <h2 class="font-medium">用例统计</h2>
            <dl class="mt-2 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
                <div><dt>通过</dt><dd>{{ $entry->summary['passed'] }}</dd></div>
                <div><dt>失败</dt><dd>{{ $entry->summary['failed'] }}</dd></div>
                <div><dt>错误</dt><dd>{{ $entry->summary['errors'] }}</dd></div>
                <div><dt>跳过</dt><dd>{{ $entry->summary['skipped'] }}</dd></div>
            </dl>
        </section>
    @endif

    @if ($entry->notes !== null)
        <section class="rounded-xl border border-border bg-card p-5">
            <h2 class="font-medium">备注</h2>
            <p class="mt-2 break-words whitespace-pre-wrap text-sm">{{ $entry->notes }}</p>
        </section>
    @endif
@endsection
