@extends('common::backend.layout')

@section('page-title', '数据库日志')

@push('scripts')
    <script src="{{ asset('common/js/database-audit.js') }}" defer></script>
@endpush

@section('content')
    <h1 class="text-2xl font-semibold tracking-tight">@yield('page-title')</h1>

    @if (session('audit_status'))
        <p role="status" class="mt-3 text-sm">{{ session('audit_status') }}</p>
    @endif

    @if ($errors->any())
        <ul role="alert" class="mt-3 list-disc space-y-1 pl-5 text-sm text-destructive">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <form method="GET" action="{{ route($auditRoute.'index', absolute: false) }}" class="mt-5 flex flex-wrap items-end gap-3 text-sm">
        <label class="grid gap-2">
            数据表
            <select name="source" class="min-h-11 rounded-md border border-input bg-card px-3">
                <option value="">全部数据表</option>
                @foreach ($sources as $source)
                    <option value="{{ $source }}" @selected(($filter['source'] ?? null) === $source)>{{ $source }}</option>
                @endforeach
            </select>
        </label>
        <label class="grid gap-2">
            操作
            <select name="operation" class="min-h-11 rounded-md border border-input bg-card px-3">
                <option value="">全部操作</option>
                @foreach ($operations as $value => $label)
                    <option value="{{ $value }}" @selected(($filter['operation'] ?? null) === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <button type="submit" class="min-h-11 rounded-md border border-input bg-card px-4 font-medium">筛选</button>
    </form>

    <form method="POST" action="{{ route($auditRoute.'confirm-deletion', absolute: false) }}" data-audit-selection class="my-5 space-y-3 text-sm">
        @csrf
        <input type="hidden" name="source" value="{{ $filter['source'] ?? '' }}">
        <input type="hidden" name="operation" value="{{ $filter['operation'] ?? '' }}">

        @if ($entries->isNotEmpty())
            <div class="flex flex-wrap gap-3">
                <button type="submit" name="scope" value="selected" class="min-h-11 rounded-md border border-input bg-card px-4 font-medium">删除勾选日志</button>
                <button type="submit" name="scope" value="filtered" class="min-h-11 rounded-md border border-input bg-card px-4 font-medium">全选筛选结果并删除</button>
            </div>
        @endif

        <div tabindex="0" role="region" aria-label="数据库日志，可横向滚动"
             class="overflow-x-auto rounded-xl border border-border bg-card focus-visible:outline-2 focus-visible:outline-ring">
            <table class="w-full whitespace-nowrap text-left">
                <thead class="bg-muted">
                    <tr>
                        <th scope="col" class="p-3">
                            <span class="sr-only">勾选</span>
                            <input type="checkbox" aria-label="全选本页日志" data-audit-select-page hidden>
                        </th>
                        <th scope="col" class="p-3">数据表</th>
                        <th scope="col" class="p-3">记录标识</th>
                        <th scope="col" class="p-3">操作</th>
                        <th scope="col" class="p-3">操作人 ID</th>
                        <th scope="col" class="p-3">时间（UTC）</th>
                        <th scope="col" class="p-3">详情</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($entries as $entry)
                        <tr class="border-t border-border">
                            <td class="p-3">
                                <input type="checkbox" name="ids[]" value="{{ $entry->id }}" aria-label="勾选日志 {{ $entry->id }}">
                            </td>
                            <td class="p-3">{{ $entry->source_table }}</td>
                            <td class="p-3">{{ $entry->record_key ?? '—' }}</td>
                            <td class="p-3">{{ $operations[$entry->operation] }}</td>
                            <td class="p-3">{{ $entry->actor_id ?? '系统或访客' }}</td>
                            <td class="p-3"><time datetime="{{ $entry->occurred_at->toIso8601String() }}">{{ $entry->occurred_at->copy()->utc()->format('Y-m-d H:i:s') }}</time></td>
                            <td class="p-3">
                                <a href="{{ route($auditRoute.'show', ['source' => $entry->source_table, 'entry' => $entry->id], absolute: false) }}"
                                   aria-label="查看日志 {{ $entry->id }}" class="inline-flex min-h-11 items-center font-medium underline">查看</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="p-5 text-center text-muted-foreground">没有符合条件的数据库日志。</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </form>

    {{ $entries->links() }}
@endsection
