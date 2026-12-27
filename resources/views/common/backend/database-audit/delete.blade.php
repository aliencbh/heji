@extends('common::backend.layout')

@section('page-title', '删除数据库日志')

@section('content')
    <h1 class="text-2xl font-semibold tracking-tight">@yield('page-title')</h1>

    <form method="POST" action="{{ $deleteUrl }}" class="mt-5 grid max-w-xl gap-4 rounded-xl border border-border bg-card p-5 text-sm">
        @csrf
        @method('DELETE')
        @if ($selection['scope'] === 'selected')
            <p>确定删除已勾选的 {{ $count }} 条数据库日志吗？</p>
        @else
            <p>确定删除当前筛选范围内、编号不超过 {{ $selection['upper'] }} 的全部日志吗？确认时约有 {{ $count }} 条。</p>
        @endif
        <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-1">
            <dt>数据表</dt><dd>{{ $filter['source'] ?? '全部数据表' }}</dd>
            <dt>操作</dt><dd>{{ $operations[$filter['operation'] ?? ''] ?? '全部操作' }}</dd>
        </dl>
        <div class="flex flex-wrap items-center gap-3">
            <a href="{{ route($auditRoute.'index', $filter, absolute: false) }}" class="inline-flex min-h-11 items-center rounded-md border border-input px-4">取消</a>
            <button type="submit" class="min-h-11 rounded-md bg-destructive px-4 font-medium text-white">确认删除</button>
        </div>
    </form>
@endsection
