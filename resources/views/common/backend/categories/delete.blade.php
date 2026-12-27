@extends('common::backend.layout')

@section('page-title', '删除分类')

@section('content')
    <h1 class="text-2xl font-semibold tracking-tight">删除分类</h1>

    <form method="POST" action="{{ $deleteUrl }}" class="mt-5 grid max-w-xl gap-4 rounded-xl border border-border bg-card p-5 text-sm sm:p-6">
        @csrf
        @method('DELETE')
        <p class="break-words">确定删除分类「{{ $category->name }}」（编号 {{ $category->id }}）吗？</p>
        <div class="flex flex-wrap items-center gap-3">
            <a href="{{ route($categoryRoute.'index', absolute: false) }}" class="inline-flex min-h-11 items-center rounded-md border border-input px-4">取消</a>
            <button type="submit" class="min-h-11 rounded-md bg-destructive px-4 font-medium text-white">确认删除</button>
        </div>
    </form>
@endsection
