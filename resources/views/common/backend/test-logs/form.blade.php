@extends('common::backend.layout')

@section('page-title', '新增测试记录')

@section('content')
    <h1 class="text-2xl font-semibold tracking-tight">@yield('page-title')</h1>

    @if ($errors->any())
        <ul role="alert" class="mt-3 list-disc space-y-1 pl-5 text-sm text-destructive">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="{{ route($testRoute.'store', absolute: false) }}" class="mt-5 grid max-w-2xl gap-4 rounded-xl border border-border bg-card p-5 text-sm">
        @csrf
        <label class="grid gap-2 font-medium">
            分类
            <select name="scope" required class="min-h-11 rounded-md border border-input bg-background px-3">
                @foreach ($scopes as $value => $label)
                    <option value="{{ $value }}" @selected(old('scope') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="grid gap-2 font-medium">
            测试名称
            @php($title = old('title'))
            <input name="title" value="{{ is_string($title) ? $title : '' }}" required maxlength="160" class="min-h-11 rounded-md border border-input bg-background px-3">
        </label>
        <label class="grid gap-2 font-medium">
            结果
            <select name="status" required class="min-h-11 rounded-md border border-input bg-background px-3">
                <option value="">请选择</option>
                @foreach (\App\common\Models\BackendTestLog::STATUSES as $value => $label)
                    <option value="{{ $value }}" @selected(old('status') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="grid gap-2 font-medium">
            备注
            @php($notes = old('notes'))
            <textarea name="notes" maxlength="4000" rows="4" class="rounded-md border border-input bg-background px-3 py-2">{{ is_string($notes) ? $notes : '' }}</textarea>
        </label>
        <div class="flex flex-wrap gap-3">
            <button type="submit" class="min-h-11 rounded-md bg-primary px-4 font-medium text-primary-foreground">保存</button>
            <a href="{{ route($testRoute.'index', absolute: false) }}"
               class="inline-flex min-h-11 items-center rounded-md border border-input px-4">取消</a>
        </div>
    </form>
@endsection
