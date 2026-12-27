@extends('common::backend.layout')

@section('page-title', $category->exists ? '编辑分类' : '新增分类')

@section('content')
    <h1 class="text-2xl font-semibold tracking-tight">@yield('page-title')</h1>

    <form method="POST" action="{{ $category->exists
        ? route($categoryRoute.'update', ['category' => $category->id], absolute: false)
        : route($categoryRoute.'store', absolute: false) }}"
          class="mt-5 grid max-w-xl gap-4 rounded-xl border border-border bg-card p-5 text-sm sm:p-6">
        @csrf
        @if ($category->exists)
            @method('PATCH')
        @endif

        <div class="grid gap-2">
            <label for="category-name" class="font-medium">分类名称</label>
            <input id="category-name" type="text" name="name" maxlength="120" required value="{{ old('name', $category->name) }}"
                   class="min-h-11 rounded-md border border-input bg-background px-3">
            @error('name')
                <p role="alert" class="text-destructive">{{ $message }}</p>
            @enderror
        </div>

        <div class="grid gap-2">
            <label for="category-active" class="font-medium">状态</label>
            <select id="category-active" name="active" class="min-h-11 rounded-md border border-input bg-background px-3">
                <option value="1" @selected((bool) old('active', $category->active))>启用</option>
                <option value="0" @selected(!(bool) old('active', $category->active))>停用</option>
            </select>
            @error('active')
                <p role="alert" class="text-destructive">{{ $message }}</p>
            @enderror
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <button type="submit" class="min-h-11 rounded-md bg-primary px-4 font-medium text-primary-foreground">保存</button>
            <a href="{{ route($categoryRoute.'index', absolute: false) }}" class="inline-flex min-h-11 items-center rounded-md border border-input px-4">取消</a>
        </div>
    </form>
@endsection
