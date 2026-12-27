@extends('common::backend.layout')

@section('page-title', '新增错误记录')

@section('content')
    <h1 class="text-2xl font-semibold tracking-tight">@yield('page-title')</h1>

    @if ($errors->any())
        <ul role="alert" class="mt-3 list-disc space-y-1 pl-5 text-sm text-destructive">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <form method="POST" action="{{ route($errorRoute.'store', absolute: false) }}" class="mt-5 grid max-w-2xl gap-4 rounded-xl border border-border bg-card p-5 text-sm">
        @csrf
        <label class="grid gap-2 font-medium">
            级别
            <select name="level" required class="min-h-11 rounded-md border border-input bg-background px-3">
                @foreach (\App\common\Models\BackendErrorLog::LEVELS as $value => $label)
                    <option value="{{ $value }}" @selected(old('level', 'error') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="grid gap-2 font-medium">
            错误消息
            @php($message = old('message'))
            <textarea name="message" maxlength="12000" rows="5" required class="rounded-md border border-input bg-background px-3 py-2">{{ is_string($message) ? $message : '' }}</textarea>
        </label>

        <label class="grid gap-2 font-medium">
            处理备注
            @php($notes = old('notes'))
            <textarea name="notes" maxlength="4000" rows="4" class="rounded-md border border-input bg-background px-3 py-2">{{ is_string($notes) ? $notes : '' }}</textarea>
        </label>
        <label class="inline-flex min-h-11 items-center gap-2">
            <input type="hidden" name="resolved" value="0">
            <input type="checkbox" name="resolved" value="1" @checked((bool) old('resolved', false))>
            已处理
        </label>
        <div class="flex flex-wrap gap-3">
            <button type="submit" class="min-h-11 rounded-md bg-primary px-4 font-medium text-primary-foreground">保存</button>
            <a href="{{ route($errorRoute.'index', absolute: false) }}"
               class="inline-flex min-h-11 items-center rounded-md border border-input px-4">取消</a>
        </div>
    </form>
@endsection
