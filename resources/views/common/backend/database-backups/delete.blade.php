@extends('common::backend.layout')

@section('page-title', '删除数据库备份')

@section('content')
    <h1 class="text-2xl font-semibold tracking-tight">@yield('page-title')</h1>
    <section class="my-5 max-w-2xl rounded-xl border border-border bg-card p-5 text-sm">
        <p>确定删除备份 <strong class="font-mono">{{ $entry->file_name }}</strong> 吗？备份文件删除后无法恢复。</p>
        <form method="POST" action="{{ $deleteUrl }}" class="mt-5 flex flex-wrap gap-3">
            @csrf
            @method('DELETE')
            <button type="submit" class="min-h-11 rounded-md bg-destructive px-4 font-medium text-destructive-foreground">确认删除</button>
            <a href="{{ route($backupRoute.'show', ['entry' => $entry->id], absolute: false) }}" class="inline-flex min-h-11 items-center rounded-md border border-input px-4">取消</a>
        </form>
    </section>
@endsection
