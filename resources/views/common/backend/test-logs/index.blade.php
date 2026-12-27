@extends('common::backend.layout')

@section('page-title', '测试日志')

@section('content')
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold tracking-tight">@yield('page-title')</h1>
        <a href="{{ route($testRoute.'create', absolute: false) }}"
           class="inline-flex min-h-11 items-center rounded-md bg-primary px-4 text-sm font-medium text-primary-foreground">新增测试记录</a>
    </div>

    @if (session('test_log_status'))
        <p role="status" class="mt-3 text-sm">{{ session('test_log_status') }}</p>
    @endif

    <nav aria-label="测试日志分类" class="my-5 flex flex-wrap gap-2 text-sm">
        @foreach (['' => '全部'] + $scopes as $value => $label)
            <a href="{{ route($testRoute.'index', $value === '' ? [] : ['scope' => $value], absolute: false) }}"
               @if (($scope ?? '') === $value) aria-current="page" @endif
               class="inline-flex min-h-11 items-center rounded-md border border-input bg-card px-4 font-medium aria-[current=page]:bg-primary aria-[current=page]:text-primary-foreground">
                {{ $label }}
            </a>
        @endforeach
    </nav>

    <div tabindex="0" role="region" aria-label="测试日志，可横向滚动" class="mb-5 overflow-x-auto rounded-xl border border-border bg-card text-sm focus-visible:outline-2 focus-visible:outline-ring">
        <table class="w-full text-left">
            <thead class="bg-muted">
                <tr>
                    <th scope="col" class="whitespace-nowrap p-3">记录时间（UTC）</th>
                    <th scope="col" class="whitespace-nowrap p-3">分类</th>
                    <th scope="col" class="p-3">测试名称</th>
                    <th scope="col" class="whitespace-nowrap p-3">来源</th>
                    <th scope="col" class="whitespace-nowrap p-3">结果</th>
                    <th scope="col" class="whitespace-nowrap p-3">详情</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($logs as $entry)
                    <tr class="border-t border-border">
                        <td class="whitespace-nowrap p-3"><time datetime="{{ $entry->created_at->toIso8601String() }}">{{ $entry->created_at->utc()->format('Y-m-d H:i:s') }}</time></td>
                        <td class="whitespace-nowrap p-3">{{ $scopes[$entry->scope] }}</td>
                        <td class="min-w-44 max-w-md break-words p-3">{{ $entry->title }}</td>
                        <td class="whitespace-nowrap p-3">{{ $entry->summary === null ? '人工登记' : '自动测试' }}</td>
                        <td class="whitespace-nowrap p-3">{{ \App\common\Models\BackendTestLog::STATUSES[$entry->status] }}</td>
                        <td class="whitespace-nowrap p-3">
                            <a href="{{ route($testRoute.'show', ['entry' => $entry->id], absolute: false) }}"
                               aria-label="查看测试记录 {{ $entry->id }}" class="inline-flex min-h-11 items-center underline">查看</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="p-5 text-center text-muted-foreground">没有符合条件的测试日志。</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{ $logs->links() }}
@endsection
