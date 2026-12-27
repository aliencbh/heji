@extends('common::backend.layout')

@section('page-title', '删除测试日志')

@section('content')
    <h1 class="text-2xl font-semibold tracking-tight">@yield('page-title')</h1>

    <form method="POST" action="{{ $deleteUrl }}" class="mt-5 grid max-w-xl gap-4 rounded-xl border border-border bg-card p-5 text-sm">
        @csrf
        @method('DELETE')
        <p class="break-words">确定删除这条测试记录吗？</p>
        <p class="break-words text-muted-foreground">{{ $entry->title }}</p>
        <div class="flex flex-wrap gap-3">
            <a href="{{ route($testRoute.'show', ['entry' => $entry->id], absolute: false) }}"
               class="inline-flex min-h-11 items-center rounded-md border border-input px-4">取消</a>
            <button type="submit" class="min-h-11 rounded-md bg-destructive px-4 font-medium text-white">确认删除</button>
        </div>
    </form>
@endsection
