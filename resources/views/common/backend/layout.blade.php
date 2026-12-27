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
    <body class="backend-page min-h-screen bg-muted font-sans text-foreground antialiased">
        <a href="#backend-content" class="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:m-2 focus:rounded-md focus:bg-card focus:px-4 focus:py-2">
            跳至主要内容
        </a>

        <div id="backend-shell" class="backend-shell" data-sidebar-collapsed="false" data-mobile-open="false">
            <div id="backend-sidebar-scrim" class="backend-sidebar-scrim" aria-hidden="true"></div>

            <aside id="backend-sidebar" class="backend-sidebar" aria-label="后台侧栏">
                <div class="backend-sidebar-header">
                    <a href="{{ $showHome ? route($homeRoute, absolute: false) : '#' }}" class="backend-brand" aria-label="{{ $siteName }}">
                        <span class="backend-brand-mark" aria-hidden="true">H</span>
                        <span class="backend-sidebar-label backend-brand-name">{{ $siteName }}</span>
                    </a>
                    <button id="backend-sidebar-toggle" type="button" class="backend-sidebar-toggle" aria-controls="backend-sidebar" aria-expanded="true" aria-label="收缩导航栏" title="收缩导航栏">
                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                            <rect x="3" y="4" width="18" height="16" rx="2"></rect>
                            <path d="M9 4v16"></path>
                        </svg>
                        <span class="sr-only">收缩导航栏</span>
                    </button>
                </div>

                <div class="backend-sidebar-scroll">
                    <nav aria-label="后台导航" class="backend-navigation">
                        <p class="backend-nav-caption backend-sidebar-label">工作台</p>
                        <ul role="list" class="backend-nav-list">
                            @if ($showHome)
                                <li>
                                    <a href="{{ route($homeRoute, absolute: false) }}"
                                       @if (request()->routeIs($homeRoute)) aria-current="page" @endif
                                       class="backend-nav-link {{ request()->routeIs($homeRoute) ? 'is-active' : '' }}"
                                       title="后台首页">
                                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="m4 10 8-6 8 6v9a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1z"></path><path d="M9 20v-6h6v6"></path></svg>
                                        <span class="backend-sidebar-label">后台首页</span>
                                    </a>
                                </li>
                                <li>
                                    <a href="{{ route($homeRoute, absolute: false) }}#backend-account"
                                       class="backend-nav-link"
                                       title="当前账号">
                                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="12" cy="8" r="3"></circle><path d="M5 20a7 7 0 0 1 14 0"></path></svg>
                                        <span class="backend-sidebar-label">当前账号</span>
                                    </a>
                                </li>
                            @endif
                            @can($categoryIndex)
                                <li>
                                    <a href="{{ route($categoryIndex, absolute: false) }}"
                                       @if ($inCategories) aria-current="{{ request()->routeIs($categoryIndex) ? 'page' : 'location' }}" @endif
                                       class="backend-nav-link {{ $inCategories ? 'is-active' : '' }}"
                                       title="分类管理">
                                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 7a2 2 0 0 1 2-2h5l2 2h7a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path></svg>
                                        <span class="backend-sidebar-label">分类管理</span>
                                    </a>
                                </li>
                            @endcan
                        </ul>

                        @can($module.'.developer')
                            <p class="backend-nav-caption backend-sidebar-label">开发者</p>
                            <ul role="list" class="backend-nav-list">
                                <li>
                                    <a href="{{ route($roleIndex, absolute: false) }}"
                                       @if ($inRoles) aria-current="{{ request()->routeIs($roleIndex) ? 'page' : 'location' }}" @endif
                                       class="backend-nav-link {{ $inRoles ? 'is-active' : '' }}"
                                       title="角色与页面权限">
                                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="9" cy="8" r="3"></circle><path d="M3 20a6 6 0 0 1 12 0"></path><path d="M16 8h5M18.5 5.5v5"></path></svg>
                                        <span class="backend-sidebar-label">角色与页面权限</span>
                                    </a>
                                </li>
                                <li>
                                    <a href="{{ route($auditIndex, absolute: false) }}"
                                       @if ($inAudit) aria-current="{{ request()->routeIs($auditIndex) ? 'page' : 'location' }}" @endif
                                       class="backend-nav-link {{ $inAudit ? 'is-active' : '' }}"
                                       title="数据库日志">
                                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><ellipse cx="12" cy="5" rx="7" ry="3"></ellipse><path d="M5 5v7c0 1.7 3.1 3 7 3s7-1.3 7-3V5"></path><path d="M5 12v7c0 1.7 3.1 3 7 3s7-1.3 7-3v-7"></path></svg>
                                        <span class="backend-sidebar-label">数据库日志</span>
                                    </a>
                                </li>
                                <li>
                                    <a href="{{ route($errorIndex, absolute: false) }}"
                                       @if ($inErrors) aria-current="{{ request()->routeIs($errorIndex) ? 'page' : 'location' }}" @endif
                                       class="backend-nav-link {{ $inErrors ? 'is-active' : '' }}"
                                       title="错误日志">
                                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 3 21 20H3z"></path><path d="M12 9v5M12 17h.01"></path></svg>
                                        <span class="backend-sidebar-label">错误日志</span>
                                    </a>
                                </li>
                                <li>
                                    <a href="{{ route($testIndex, absolute: false) }}"
                                       @if ($inTests) aria-current="{{ request()->routeIs($testIndex) ? 'page' : 'location' }}" @endif
                                       class="backend-nav-link {{ $inTests ? 'is-active' : '' }}"
                                       title="测试日志">
                                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M9 3h6M10 3v6l-5 9a2 2 0 0 0 2 3h10a2 2 0 0 0 2-3l-5-9V3"></path><path d="M8 15h8"></path></svg>
                                        <span class="backend-sidebar-label">测试日志</span>
                                    </a>
                                </li>
                                <li>
                                    <a href="{{ route($backupIndex, absolute: false) }}"
                                       @if ($inBackups) aria-current="{{ request()->routeIs($backupIndex) ? 'page' : 'location' }}" @endif
                                       class="backend-nav-link {{ $inBackups ? 'is-active' : '' }}"
                                       title="数据库备份">
                                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 5h16v14H4z"></path><path d="M8 9h8M8 13h8M8 17h5"></path></svg>
                                        <span class="backend-sidebar-label">数据库备份</span>
                                    </a>
                                </li>
                                <li>
                                    <a href="{{ route($statusIndex, absolute: false) }}"
                                       @if ($inStatus) aria-current="{{ request()->routeIs($statusIndex) ? 'page' : 'location' }}" @endif
                                       class="backend-nav-link {{ $inStatus ? 'is-active' : '' }}"
                                       title="服务器状态">
                                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 17h16M6 17V7h12v10"></path><path d="m8 13 2-2 2 2 3-4"></path></svg>
                                        <span class="backend-sidebar-label">服务器状态</span>
                                    </a>
                                </li>
                            </ul>
                        @endcan
                    </nav>
                </div>

                @auth
                    <div class="backend-sidebar-account">
                        <span class="backend-account-avatar" aria-hidden="true">{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(auth()->user()?->username ?? 'U', 0, 1)) }}</span>
                        <div class="backend-sidebar-label backend-account-details">
                            <strong>{{ auth()->user()?->username }}</strong>
                            <span>{{ auth()->user()?->email }}</span>
                        </div>
                        <form method="POST" action="{{ route('logout', absolute: false) }}">
                            @csrf
                            <button type="submit" class="backend-account-logout" title="退出登录">
                                <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M10 4H5a1 1 0 0 0-1 1v14a1 1 0 0 0 1 1h5"></path><path d="M14 8l4 4-4 4M18 12H9"></path></svg>
                                <span class="backend-sidebar-label">退出登录</span>
                            </button>
                        </form>
                    </div>
                @endauth
            </aside>

            <div class="backend-main min-w-0">
                <header class="backend-mobile-header">
                    <button id="backend-sidebar-open" type="button" class="backend-mobile-toggle" aria-controls="backend-sidebar" aria-expanded="false" aria-label="打开导航栏" title="打开导航栏">
                        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M4 6h16M4 12h16M4 18h16"></path></svg>
                    </button>
                    <span class="font-semibold">{{ $siteName }}</span>
                </header>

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
        <script>
            (() => {
                const shell = document.getElementById('backend-shell');
                const sidebarToggle = document.getElementById('backend-sidebar-toggle');
                const sidebarOpen = document.getElementById('backend-sidebar-open');
                const scrim = document.getElementById('backend-sidebar-scrim');
                const mobileQuery = window.matchMedia('(max-width: 767px)');

                if (!shell || !sidebarToggle || !sidebarOpen || !scrim) {
                    return;
                }

                let collapsed = false;

                try {
                    collapsed = window.localStorage.getItem('heji.backend.sidebar') === 'collapsed';
                } catch (error) {
                    collapsed = false;
                }

                const setMobileState = (open) => {
                    shell.dataset.mobileOpen = open ? 'true' : 'false';
                    sidebarOpen.setAttribute('aria-expanded', String(open));
                    sidebarToggle.setAttribute('aria-expanded', String(open));
                    sidebarToggle.setAttribute('aria-label', open ? '关闭导航栏' : '打开导航栏');
                    sidebarToggle.setAttribute('title', open ? '关闭导航栏' : '打开导航栏');
                    document.body.classList.toggle('backend-sidebar-lock', open && mobileQuery.matches);
                };

                const setDesktopState = (isCollapsed) => {
                    collapsed = isCollapsed;
                    shell.dataset.sidebarCollapsed = String(isCollapsed);
                    sidebarToggle.setAttribute('aria-expanded', String(!isCollapsed));
                    sidebarToggle.setAttribute('aria-label', isCollapsed ? '展开导航栏' : '收缩导航栏');
                    sidebarToggle.setAttribute('title', isCollapsed ? '展开导航栏' : '收缩导航栏');

                    try {
                        window.localStorage.setItem('heji.backend.sidebar', isCollapsed ? 'collapsed' : 'expanded');
                    } catch (error) {
                        // Local storage can be unavailable in privacy-restricted browsers.
                    }
                };

                const syncLayout = () => {
                    if (mobileQuery.matches) {
                        shell.dataset.sidebarCollapsed = 'false';
                        setMobileState(false);
                    } else {
                        setMobileState(false);
                        setDesktopState(collapsed);
                    }
                };

                sidebarToggle.addEventListener('click', () => {
                    if (mobileQuery.matches) {
                        setMobileState(shell.dataset.mobileOpen !== 'true');
                    } else {
                        setDesktopState(!collapsed);
                    }
                });
                sidebarOpen.addEventListener('click', () => setMobileState(true));
                scrim.addEventListener('click', () => setMobileState(false));
                document.addEventListener('keydown', (event) => {
                    if (event.key === 'Escape' && mobileQuery.matches) {
                        setMobileState(false);
                    }
                });
                if (typeof mobileQuery.addEventListener === 'function') {
                    mobileQuery.addEventListener('change', syncLayout);
                } else {
                    mobileQuery.addListener(syncLayout);
                }
                syncLayout();
            })();
        </script>
    </body>
</html>
