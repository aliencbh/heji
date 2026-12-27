(() => {
    const shell = document.getElementById('backend-shell');
    const sidebarToggle = document.getElementById('backend-sidebar-toggle');
    const sidebarOpen = document.getElementById('backend-sidebar-open');
    const layoutAction = document.getElementById('backend-layout-action');
    const scrim = document.getElementById('backend-sidebar-scrim');
    const mobileQuery = window.matchMedia('(max-width: 767px)');

    if (!shell || !sidebarToggle || !sidebarOpen || !scrim) {
        return;
    }

    let collapsed = false;
    let layout = 'sidebar';

    try {
        collapsed =
            window.localStorage.getItem('heji.backend.sidebar') === 'collapsed';
        layout =
            window.localStorage.getItem('heji.backend.layout') === 'topbar'
                ? 'topbar'
                : 'sidebar';
    } catch (error) {
        collapsed = false;
        layout = 'sidebar';
    }

    const setMobileState = (open) => {
        shell.dataset.mobileOpen = open ? 'true' : 'false';
        sidebarOpen.setAttribute('aria-expanded', String(open));
        sidebarToggle.setAttribute('aria-expanded', String(open));
        sidebarToggle.setAttribute(
            'aria-label',
            open ? '关闭导航栏' : '打开导航栏',
        );
        sidebarToggle.setAttribute('title', open ? '关闭导航栏' : '打开导航栏');
        document.body.classList.toggle(
            'backend-sidebar-lock',
            open && mobileQuery.matches,
        );
    };

    const setDesktopState = (isCollapsed) => {
        collapsed = isCollapsed;
        shell.dataset.sidebarCollapsed = String(isCollapsed);
        sidebarToggle.setAttribute('aria-expanded', String(!isCollapsed));
        sidebarToggle.setAttribute(
            'aria-label',
            isCollapsed ? '展开导航栏' : '收缩导航栏',
        );
        sidebarToggle.setAttribute(
            'title',
            isCollapsed ? '展开导航栏' : '收缩导航栏',
        );

        try {
            window.localStorage.setItem(
                'heji.backend.sidebar',
                isCollapsed ? 'collapsed' : 'expanded',
            );
        } catch (error) {
            // Local storage can be unavailable in privacy-restricted browsers.
        }
    };

    const setLayout = (nextLayout) => {
        layout = nextLayout === 'topbar' ? 'topbar' : 'sidebar';
        shell.dataset.layout = layout;

        if (layoutAction) {
            const nextLabel =
                layout === 'topbar' ? '切换为侧栏布局' : '切换为顶部布局';
            layoutAction.setAttribute(
                'aria-pressed',
                String(layout === 'topbar'),
            );
            layoutAction.setAttribute('aria-label', nextLabel);
            layoutAction.setAttribute('title', nextLabel);
        }

        try {
            window.localStorage.setItem('heji.backend.layout', layout);
        } catch (error) {
            // Local storage can be unavailable in privacy-restricted browsers.
        }
    };

    const syncLayout = () => {
        setLayout(layout);

        if (mobileQuery.matches) {
            shell.dataset.sidebarCollapsed = 'false';
            setMobileState(false);
        } else {
            setMobileState(false);
            shell.dataset.sidebarCollapsed =
                layout === 'topbar' ? 'false' : String(collapsed);
            if (layout === 'sidebar') {
                setDesktopState(collapsed);
            }
        }
    };

    sidebarToggle.addEventListener('click', () => {
        if (mobileQuery.matches) {
            setMobileState(shell.dataset.mobileOpen !== 'true');
        } else if (layout === 'sidebar') {
            setDesktopState(!collapsed);
        }
    });
    sidebarOpen.addEventListener('click', () => setMobileState(true));
    scrim.addEventListener('click', () => setMobileState(false));
    layoutAction?.addEventListener('click', () => {
        setLayout(layout === 'topbar' ? 'sidebar' : 'topbar');
        syncLayout();
    });
    document
        .querySelectorAll('[data-sidebar-group-target]')
        .forEach((toggle) => {
            const target = document.getElementById(
                toggle.dataset.sidebarGroupTarget,
            );
            if (!target) {
                return;
            }

            toggle.addEventListener('click', () => {
                const isExpanded =
                    toggle.getAttribute('aria-expanded') !== 'false';
                toggle.setAttribute('aria-expanded', String(!isExpanded));
                target.hidden = isExpanded;
            });
        });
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
