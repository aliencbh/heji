<!doctype html>
<html lang="zh-CN">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>店铺后台</title>
        @vite('resources/css/app.css')
    </head>
    <body class="min-h-screen bg-muted font-sans text-foreground antialiased">
        <main class="mx-auto max-w-3xl px-4 py-10 sm:px-8 sm:py-16">
            <section class="flex flex-col gap-6 rounded-xl border border-border bg-card p-6 text-card-foreground sm:flex-row sm:items-center sm:justify-between sm:p-8">
                <div class="min-w-0">
                    <h1 class="text-2xl font-semibold tracking-tight">店铺后台</h1>
                    <p class="mt-2 break-words text-sm text-muted-foreground">已登录账号 {{ auth()->user()?->username }}</p>
                </div>

                <form method="POST" action="{{ route('logout', absolute: false) }}" class="shrink-0">
                    @csrf
                    <button type="submit" class="min-h-11 w-full rounded-md border border-input px-4 text-sm font-medium hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring sm:w-auto">
                        退出登录
                    </button>
                </form>
            </section>
        </main>
    </body>
</html>
