@extends('common::backend.layout')

@section('page-title', '数据库日志详情')

@section('content')
    <h1 class="text-2xl font-semibold tracking-tight">@yield('page-title')</h1>

    <dl class="mt-5 grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-2 rounded-xl border border-border bg-card p-5 text-sm">
        <dt class="font-medium">数据表</dt><dd>{{ $entry->source_table }}</dd>
        <dt class="font-medium">日志编号</dt><dd>{{ $entry->id }}</dd>
        <dt class="font-medium">记录标识</dt><dd>{{ $entry->record_key ?? '—' }}</dd>
        <dt class="font-medium">操作</dt><dd>{{ $operations[$entry->operation] }}</dd>
        <dt class="font-medium">操作人 ID</dt><dd>{{ $entry->actor_id ?? '系统或访客' }}</dd>
        <dt class="font-medium">时间（UTC）</dt><dd>{{ $entry->occurred_at->copy()->utc()->format('Y-m-d H:i:s.u') }}</dd>
    </dl>

    <div class="mt-5 grid gap-4 lg:grid-cols-2">
        @foreach (['变更前' => $entry->before_data, '变更后' => $entry->after_data] as $label => $snapshot)
            <section class="min-w-0 rounded-xl border border-border bg-card p-5">
                <h2 class="mb-3 font-medium">{{ $label }}</h2>
                @if ($snapshot === null)
                    <p class="text-sm text-muted-foreground">无记录</p>
                @else
                    <pre tabindex="0" class="overflow-x-auto text-sm">{{ json_encode($snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}</pre>
                @endif
            </section>
        @endforeach
    </div>
@endsection
