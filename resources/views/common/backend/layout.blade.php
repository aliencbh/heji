<!doctype html>
<html lang="zh-CN">
    @php
        $backend = \Illuminate\Support\Str::beforeLast($homeRoute, '.');
        $module = \Illuminate\Support\Str::before($backend, '.');
        $categoryIndex = $backend.'.categories.index';
        $roleIndex = $backend.'.roles.index';
        $auditIndex = $backend.'.database-audit.index';
        $errorIndex = $backend.'.error-logs.index';
        $testIndex = $backend.'.test-logs.index';
        $backupIndex = $backend.'.database-backups.index';
        $statusIndex = $backend.'.server-status.index';
        $inCategories = request()->routeIs($backend.'.categories.*');
        $inRoles = request()->routeIs($backend.'.roles.*');
        $inAudit = request()->routeIs($backend.'.database-audit.*');
        $inErrors = request()->routeIs($backend.'.error-logs.*');
        $inTests = request()->routeIs($backend.'.test-logs.*');
        $inBackups = request()->routeIs($backend.'.database-backups.*');
        $inStatus = request()->routeIs($backend.'.server-status.*');
        $showHome = \Illuminate\Support\Facades\Gate::allows($homeRoute);
    @endphp
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>@yield('page-title') · {{ $siteName }}</title>
        @vite('resources/css/app.css')
    </head>
    <body class="min-h-screen bg-muted font-sans text-foreground antialiased">
        <a href="#backend-content" class="sr-only focus:not-sr-only focus:absolute focus:z-10 focus:m-2 focus:rounded-md focus:bg-card focus:px-4 focus:py-2">
            跳至主要内容
        </a>

        <div class="mx-auto grid min-h-screen w-full max-w-7xl grid-rows-[auto_1fr] md:grid-cols-[15rem_minmax(0,1fr)] md:grid-rows-1">
            <aside class="border-b border-sidebar-border bg-sidebar px-4 py-4 text-sidebar-foreground md:border-r md:border-b-0 md:py-8">
                <p class="px-3 pb-3 text-lg font-semibold">{{ $siteName }}</p>

                <nav aria-label="后台导航">
                    <details open class="rounded-lg border border-sidebar-border">
                        <summary class="min-h-11 cursor-pointer rounded-md px-3 py-3 text-sm font-medium hover:bg-sidebar-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">
                            工作台
                        </summary>

                        <ul role="list" class="mx-3 mb-2 space-y-1 border-l border-sidebar-border pl-2 text-sm">
                            @if ($showHome)
                                <li>
                                    <a href="{{ route($homeRoute, absolute: false) }}"
                                       @if (request()->routeIs($homeRoute)) aria-current="page" @endif
                                       class="flex min-h-11 items-center rounded-md px-3 hover:bg-sidebar-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring aria-[current=page]:bg-sidebar-accent aria-[current=page]:font-semibold">
                                        后台首页
                                    </a>
                                </li>
                                <li>
                                    <a href="{{ route($homeRoute, absolute: false) }}#backend-account"
                                       class="flex min-h-11 items-center rounded-md px-3 hover:bg-sidebar-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">
                                        当前账号
                                    </a>
                                </li>
                            @endif
                            @can($categoryIndex)
                                <li>
                                    <a href="{{ route($categoryIndex, absolute: false) }}"
                                       @if ($inCategories) aria-current="{{ request()->routeIs($categoryIndex) ? 'page' : 'location' }}" @endif
                                       class="flex min-h-11 items-center rounded-md px-3 hover:bg-sidebar-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring aria-[current]:bg-sidebar-accent aria-[current]:font-semibold">
                                        分类管理
                                    </a>
                                </li>
                            @endcan
                        </ul>
                    </details>

                    @can($module.'.developer')
                        <details open class="mt-3 rounded-lg border border-sidebar-border">
                            <summary class="min-h-11 cursor-pointer rounded-md px-3 py-3 text-sm font-medium hover:bg-sidebar-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring">开发者</summary>
                            <ul role="list" class="mx-3 mb-2 space-y-1 border-l border-sidebar-border pl-2 text-sm">
                                <li>
                                    <a href="{{ route($roleIndex, absolute: false) }}"
                                       @if ($inRoles) aria-current="{{ request()->routeIs($roleIndex) ? 'page' : 'location' }}" @endif
                                       class="flex min-h-11 items-center rounded-md px-3 hover:bg-sidebar-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring aria-[current]:bg-sidebar-accent aria-[current]:font-semibold">
                                        角色与页面权限
                                    </a>
                                </li>
                                <li>
                                    <a href="{{ route($auditIndex, absolute: false) }}"
                                       @if ($inAudit) aria-current="{{ request()->routeIs($auditIndex) ? 'page' : 'location' }}" @endif
                                       class="flex min-h-11 items-center rounded-md px-3 hover:bg-sidebar-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring aria-[current]:bg-sidebar-accent aria-[current]:font-semibold">
                                        数据库日志
                                    </a>
                                </li>
                                <li>
                                    <a href="{{ route($errorIndex, absolute: false) }}"
                                       @if ($inErrors) aria-current="{{ request()->routeIs($errorIndex) ? 'page' : 'location' }}" @endif
                                       class="flex min-h-11 items-center rounded-md px-3 hover:bg-sidebar-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring aria-[current]:bg-sidebar-accent aria-[current]:font-semibold">
                                        错误日志
                                    </a>
                                </li>
                                <li>
                                    <a href="{{ route($testIndex, absolute: false) }}"
                                       @if ($inTests) aria-current="{{ request()->routeIs($testIndex) ? 'page' : 'location' }}" @endif
                                       class="flex min-h-11 items-center rounded-md px-3 hover:bg-sidebar-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring aria-[current]:bg-sidebar-accent aria-[current]:font-semibold">
                                        测试日志
                                    </a>
                                </li>
                                <li>
                                    <a href="{{ route($backupIndex, absolute: false) }}"
                                       @if ($inBackups) aria-current="{{ request()->routeIs($backupIndex) ? 'page' : 'location' }}" @endif
                                       class="flex min-h-11 items-center rounded-md px-3 hover:bg-sidebar-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring aria-[current]:bg-sidebar-accent aria-[current]:font-semibold">
                                        数据库备份
                                    </a>
                                </li>
                                <li>
                                    <a href="{{ route($statusIndex, absolute: false) }}"
                                       @if ($inStatus) aria-current="{{ request()->routeIs($statusIndex) ? 'page' : 'location' }}" @endif
                                       class="flex min-h-11 items-center rounded-md px-3 hover:bg-sidebar-accent focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring aria-[current]:bg-sidebar-accent aria-[current]:font-semibold">
                                        服务器状态
                                    </a>
                                </li>
                            </ul>
                        </details>
                    @endcan
                </nav>
            </aside>

            <div class="min-w-0">
                <nav aria-label="面包屑导航" class="border-b border-border bg-card px-4 py-4 text-sm sm:px-8">
                    <ol role="list" class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <li>
                            @if ($showHome && ($inCategories || $inRoles || $inAudit || $inErrors || $inTests || $inBackups || $inStatus))
                                <a href="{{ route($homeRoute, absolute: false) }}" class="text-muted-foreground hover:underline">{{ $siteName }}</a>
                            @else
                                <span class="text-muted-foreground">{{ $siteName }}</span>
                            @endif
                        </li>
                        @if ($inCategories && !request()->routeIs($categoryIndex))
                            <li class="flex items-center gap-3">
                                <span aria-hidden="true" class="text-muted-foreground">/</span>
                                <a href="{{ route($categoryIndex, absolute: false) }}" class="text-muted-foreground hover:underline">分类管理</a>
                            </li>
                        @endif
                        @if ($inRoles && !request()->routeIs($roleIndex))
                            <li class="flex items-center gap-3">
                                <span aria-hidden="true" class="text-muted-foreground">/</span>
                                <a href="{{ route($roleIndex, absolute: false) }}" class="text-muted-foreground hover:underline">角色与页面权限</a>
                            </li>
                        @endif
                        @if ($inAudit && !request()->routeIs($auditIndex))
                            <li class="flex items-center gap-3">
                                <span aria-hidden="true" class="text-muted-foreground">/</span>
                                <a href="{{ route($auditIndex, absolute: false) }}" class="text-muted-foreground hover:underline">数据库日志</a>
                            </li>
                        @endif
                        @if ($inErrors && !request()->routeIs($errorIndex))
                            <li class="flex items-center gap-3">
                                <span aria-hidden="true" class="text-muted-foreground">/</span>
                                <a href="{{ route($errorIndex, absolute: false) }}" class="text-muted-foreground hover:underline">错误日志</a>
                            </li>
                        @endif
                        @if ($inTests && !request()->routeIs($testIndex))
                            <li class="flex items-center gap-3">
                                <span aria-hidden="true" class="text-muted-foreground">/</span>
                                <a href="{{ route($testIndex, absolute: false) }}" class="text-muted-foreground hover:underline">测试日志</a>
                            </li>
                        @endif
                        @if ($inBackups && !request()->routeIs($backupIndex))
                            <li class="flex items-center gap-3">
                                <span aria-hidden="true" class="text-muted-foreground">/</span>
                                <a href="{{ route($backupIndex, absolute: false) }}" class="text-muted-foreground hover:underline">数据库备份</a>
                            </li>
                        @endif
                        @if ($inStatus && !request()->routeIs($statusIndex))
                            <li class="flex items-center gap-3">
                                <span aria-hidden="true" class="text-muted-foreground">/</span>
                                <a href="{{ route($statusIndex, absolute: false) }}" class="text-muted-foreground hover:underline">服务器状态</a>
                            </li>
                        @endif
                        <li class="flex items-center gap-3 font-medium">
                            <span aria-hidden="true" class="text-muted-foreground">/</span>
                            <span aria-current="page">@yield('page-title')</span>
                        </li>
                    </ol>
                </nav>

                <main id="backend-content" tabindex="-1" class="px-4 py-6 sm:px-8 sm:py-8">
                    @yield('content')
                </main>
            </div>
        </div>
        @stack('scripts')
    </body>
</html>
