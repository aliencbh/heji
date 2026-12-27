@extends('common::backend.layout')

@section('page-title', '后台首页')

@section('content')
    <h1 class="text-2xl font-semibold tracking-tight">后台首页</h1>

    <section id="backend-account" tabindex="-1" aria-labelledby="backend-account-title"
             class="mt-5 flex flex-col gap-4 rounded-xl border border-border bg-card p-5 text-card-foreground sm:flex-row sm:items-center sm:justify-between sm:p-6">
        <div class="min-w-0">
            <h2 id="backend-account-title" class="text-base font-semibold">当前账号</h2>
            <p class="mt-1 text-sm break-all text-muted-foreground">{{ auth()->user()?->username }}</p>
        </div>

        <form method="POST" action="{{ route('logout', absolute: false) }}" class="shrink-0">
            @csrf
            <button type="submit" class="min-h-11 w-full rounded-md border border-input px-4 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring sm:w-auto">
                退出登录
            </button>
        </form>
    </section>
@endsection
