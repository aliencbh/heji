(() => {
    const sidebarStateKey = 'heji.backend.sidebar.v8';
    const sidebarInteractionKey = 'heji.backend.sidebar.v8.clicked';
    const sidebarBuildKey = 'heji.backend.sidebar.v8.initialized';
    const releaseKey = 'heji.backend.sidebar.v8.released2';
    const themeOptions = [
        ['Crimson', '#DC143C'],
        ['Scarlet', '#FF2400'],
        ['Red', '#F44336'],
        ['Ruby', '#E0115F'],
        ['Rose', '#FF007F'],
        ['Cerise', '#DE3163'],
        ['Coral', '#FF7F50'],
        ['Salmon', '#FA8072'],
        ['Peach', '#FFE5B4'],
        ['Apricot', '#FBCEB1'],
        ['Orange', '#FF9800'],
        ['Tangerine', '#F28500'],
        ['Amber', '#FFBF00'],
        ['Gold', '#FFD700'],
        ['Yellow', '#FFEB3B'],
        ['Lemon', '#FFF44F'],
        ['Mustard', '#FFDB58'],
        ['Olive', '#808000'],
        ['Lime', '#BFFF00'],
        ['Chartreuse', '#7FFF00'],
        ['Green', '#4CAF50'],
        ['Emerald', '#50C878'],
        ['Jade', '#00A86B'],
        ['Mint', '#98FF98'],
        ['Sea Green', '#2E8B57'],
        ['Forest Green', '#228B22'],
        ['Kelly Green', '#4CBB17'],
        ['Teal', '#008080'],
        ['Turquoise', '#40E0D0'],
        ['Aqua', '#00FFFF'],
        ['Cyan', '#00BCD4'],
        ['Sky Blue', '#87CEEB'],
        ['Baby Blue', '#89CFF0'],
        ['Azure', '#007FFF'],
        ['Cerulean', '#007BA7'],
        ['Cobalt', '#0047AB'],
        ['Blue', '#2196F3'],
        ['Royal Blue', '#4169E1'],
        ['Navy', '#000080'],
        ['Sapphire', '#0F52BA'],
        ['Indigo', '#4B0082'],
        ['Periwinkle', '#CCCCFF'],
        ['Lavender', '#E6E6FA'],
        ['Violet', '#8F00FF'],
        ['Purple', '#9C27B0'],
        ['Amethyst', '#9966CC'],
        ['Magenta', '#FF00FF'],
        ['Fuchsia', '#C154C1'],
        ['Plum', '#DDA0DD'],
        ['Mauve', '#E0B0FF'],
        ['Orchid', '#DA70D6'],
        ['Lilac', '#C8A2C8'],
        ['Eggplant', '#614051'],
        ['Burgundy', '#800020'],
        ['Maroon', '#800000'],
        ['Wine', '#722F37'],
        ['Chocolate', '#7B3F00'],
        ['Brown', '#795548'],
        ['Tan', '#D2B48C'],
        ['Beige', '#F5F5DC'],
        ['Khaki', '#C3B091'],
        ['Sand', '#C2B280'],
        ['Copper', '#B87333'],
        ['Bronze', '#CD7F32'],
        ['Rust', '#B7410E'],
        ['Terracotta', '#E2725B'],
        ['Sienna', '#A0522D'],
        ['Umber', '#635147'],
        ['Black', '#000000'],
        ['Charcoal', '#36454F'],
        ['Graphite', '#41424C'],
        ['Slate', '#708090'],
        ['Gray', '#808080'],
        ['Silver', '#C0C0C0'],
        ['Platinum', '#E5E4E2'],
        ['White', '#FFFFFF'],
        ['Ivory', '#FFFFF0'],
        ['Snow', '#FFFAFA'],
        ['Cream', '#FFFDD0'],
        ['Pearl', '#EAE0C8'],
        ['Blush', '#DE5D83'],
        ['Bubblegum', '#FFC1CC'],
        ['Watermelon', '#FC6C85'],
        ['Flamingo', '#FC8EAC'],
        ['Papaya', '#FFEFD5'],
        ['Mango', '#FDBE02'],
        ['Sunflower', '#FFDA03'],
        ['Pumpkin', '#FF7518'],
        ['Carrot', '#ED9121'],
        ['Pine', '#01796F'],
        ['Moss', '#8A9A5B'],
        ['Fern', '#4F7942'],
        ['Shamrock', '#009E60'],
        ['Peacock', '#005F69'],
        ['Denim', '#1560BD'],
        ['Ultramarine', '#120A8F'],
        ['Midnight Blue', '#191970'],
        ['Grape', '#6F2DA8'],
        ['Raspberry', '#E30B5C'],
        ['Poppy', '#E35335'],
    ];

    const automaticTranslations = new Map([
        ['后台首页', 'Home'],
        ['当前账号', 'Current account'],
        ['分类管理', 'Categories'],
        ['角色与页面权限', 'Roles and permissions'],
        ['数据库日志', 'Database logs'],
        ['错误日志', 'Error logs'],
        ['测试日志', 'Test logs'],
        ['数据库备份', 'Database backups'],
        ['服务器状态', 'Server status'],
        ['服务器', 'Server'],
        ['主机名', 'Host name'],
        ['操作系统', 'Operating system'],
        ['核心数', 'CPU cores'],
        ['1 分钟负载', '1-minute load'],
        ['5 分钟负载', '5-minute load'],
        ['15 分钟负载', '15-minute load'],
        ['内存与磁盘', 'Memory and disk'],
        ['内存使用', 'Memory used'],
        ['可用内存', 'Available memory'],
        ['磁盘使用', 'Disk used'],
        ['可用磁盘', 'Available disk'],
        ['服务连接', 'Service connections'],
        ['正常', 'Healthy'],
        ['不可用', 'Unavailable'],
        ['服务器到当前设备的网络测速', 'Network speed test'],
        [
            '测速会从服务器下载 256 KiB 数据到当前浏览器，不会写入服务器。',
            'The test downloads 256 KiB from the server to this browser and writes nothing to the server.',
        ],
        ['开始测速', 'Start test'],
        ['尚未测速', 'Not tested'],
        ['测速中…', 'Testing…'],
        ['测速失败，请稍后重试。', 'Test failed. Please try again later.'],
        ['时间（UTC）', 'Time (UTC)'],
        ['类型', 'Type'],
        ['来源', 'Source'],
        ['级别', 'Level'],
        ['消息', 'Message'],
        ['状态', 'Status'],
        ['详情', 'Details'],
        ['取消', 'Cancel'],
        ['保存', 'Save'],
        ['删除', 'Delete'],
        ['确认删除', 'Confirm delete'],
        ['筛选', 'Filter'],
        ['清除', 'Clear'],
        ['查看', 'View'],
    ]);

    const shell = document.getElementById('backend-shell');
    const sidebarToggle = document.getElementById('backend-sidebar-toggle');
    const sidebarOpen = document.getElementById('backend-sidebar-open');
    const themeAction = document.getElementById('backend-layout-action');
    const translationAction = document.getElementById(
        'backend-translation-action',
    );
    const themePalette = document.getElementById('backend-theme-palette');
    const themeColorGrid = document.getElementById('backend-theme-colors');
    const themePaletteClose = document.getElementById(
        'backend-theme-palette-close',
    );
    const scrim = document.getElementById('backend-sidebar-scrim');
    const mobileQuery = window.matchMedia('(max-width: 767px)');

    if (!shell || !sidebarToggle || !sidebarOpen || !scrim) {
        return;
    }

    let collapsed = true;
    let sidebarChangedByUser = false;
    let hasSidebarInteraction = false;
    let locale = 'zh-CN';
    let selectedColor = null;

    try {
        if (window.localStorage.getItem(releaseKey) !== 'true') {
            window.localStorage.removeItem('heji.backend.sidebar.v7');
            window.localStorage.removeItem('heji.backend.sidebar.v7.clicked');
            window.localStorage.removeItem(
                'heji.backend.sidebar.v7.initialized',
            );
            window.localStorage.removeItem(sidebarStateKey);
            window.localStorage.removeItem(sidebarInteractionKey);
            window.localStorage.removeItem(sidebarBuildKey);
            window.localStorage.setItem(releaseKey, 'true');
        }
        const isInitialized =
            window.localStorage.getItem(sidebarBuildKey) === 'true';
        const storedSidebarState = window.localStorage.getItem(sidebarStateKey);
        hasSidebarInteraction =
            window.localStorage.getItem(sidebarInteractionKey) === 'true';
        if (
            isInitialized &&
            hasSidebarInteraction &&
            (storedSidebarState === 'collapsed' ||
                storedSidebarState === 'expanded')
        ) {
            collapsed = storedSidebarState === 'collapsed';
        }
        window.localStorage.setItem(sidebarBuildKey, 'true');
        if (hasSidebarInteraction) {
            shell.dataset.sidebarUserClicked = 'true';
        }
        locale =
            window.localStorage.getItem('heji.backend.locale') === 'en'
                ? 'en'
                : 'zh-CN';
        selectedColor = window.localStorage.getItem('heji.backend.color');
    } catch (error) {
        collapsed = true;
        locale = 'zh-CN';
        selectedColor = null;
    }

    const setMobileState = (open) => {
        shell.dataset.mobileOpen = open ? 'true' : 'false';
        sidebarOpen.setAttribute('aria-expanded', String(open));
        sidebarToggle.setAttribute('aria-expanded', String(open));
        const label = open
            ? locale === 'en'
                ? 'Close navigation'
                : '关闭导航栏'
            : locale === 'en'
              ? 'Open navigation'
              : '打开导航栏';
        sidebarToggle.setAttribute('aria-label', label);
        sidebarToggle.setAttribute('title', label);
        document.body.classList.toggle(
            'backend-sidebar-lock',
            open && mobileQuery.matches,
        );
    };

    const setDesktopState = (isCollapsed, persist = true) => {
        collapsed = isCollapsed;
        shell.dataset.sidebarCollapsed = String(isCollapsed);
        sidebarToggle.setAttribute('aria-expanded', String(!isCollapsed));
        const label = isCollapsed
            ? locale === 'en'
                ? 'Expand navigation'
                : '展开导航栏'
            : locale === 'en'
              ? 'Collapse navigation'
              : '收缩导航栏';
        sidebarToggle.setAttribute('aria-label', label);
        sidebarToggle.setAttribute('title', label);

        if (persist) {
            try {
                window.localStorage.setItem(
                    sidebarStateKey,
                    isCollapsed ? 'collapsed' : 'expanded',
                );
                window.localStorage.setItem(sidebarInteractionKey, 'true');
            } catch (error) {
                // Local storage can be unavailable in privacy-restricted browsers.
            }
        }
    };

    const setPaletteOpen = (open) => {
        if (!themePalette || !themeAction) {
            return;
        }

        themePalette.hidden = !open;
        themeAction.setAttribute('aria-expanded', String(open));
    };

    const setThemeColor = (hex) => {
        const option = themeOptions.find(([, optionHex]) => optionHex === hex);
        if (!option) {
            return;
        }

        selectedColor = option[1];
        document.body.dataset.theme = 'palette';
        shell.dataset.theme = 'palette';
        document.body.style.setProperty('--theme-color', option[1]);
        document.querySelectorAll('[data-theme-color]').forEach((button) => {
            button.setAttribute(
                'aria-pressed',
                String(button.dataset.themeColor === option[1]),
            );
        });

        try {
            window.localStorage.setItem('heji.backend.color', selectedColor);
        } catch (error) {
            // Local storage can be unavailable in privacy-restricted browsers.
        }
    };

    const prepareAutomaticTranslations = () => {
        document
            .querySelectorAll(
                'main h1, main h2, main h3, main dt, main dd, main button, main label, main p, main summary, main th, main option',
            )
            .forEach((element) => {
                if (element.getAttribute('data-i18n-zh')) {
                    return;
                }

                if (element.querySelector('input, select, textarea, button')) {
                    return;
                }

                const chinese = element.textContent.trim();
                const english = automaticTranslations.get(chinese);
                if (english) {
                    element.setAttribute('data-i18n-zh', chinese);
                    element.setAttribute('data-i18n-en', english);
                }
            });
    };

    const setLocale = (nextLocale) => {
        locale = nextLocale === 'en' ? 'en' : 'zh-CN';
        prepareAutomaticTranslations();
        document.documentElement.lang = locale;
        document.body.dataset.locale = locale;
        document
            .querySelectorAll('[data-i18n-zh][data-i18n-en]')
            .forEach((element) => {
                element.textContent =
                    element.getAttribute(
                        locale === 'en' ? 'data-i18n-en' : 'data-i18n-zh',
                    ) || element.textContent;
            });

        if (translationAction) {
            const nextLabel =
                locale === 'en' ? 'Switch to Chinese' : '切换英文';
            translationAction.setAttribute(
                'aria-pressed',
                String(locale === 'en'),
            );
            translationAction.setAttribute('aria-label', nextLabel);
            translationAction.setAttribute('title', nextLabel);
        }
        if (themeAction) {
            const colorLabel = locale === 'en' ? 'Choose a color' : '选择颜色';
            themeAction.setAttribute('aria-label', colorLabel);
            themeAction.setAttribute('title', colorLabel);
        }
        if (themePaletteClose) {
            const closeLabel =
                locale === 'en' ? 'Close color picker' : '关闭颜色选择';
            themePaletteClose.setAttribute('aria-label', closeLabel);
            themePaletteClose.setAttribute('title', closeLabel);
        }
        if (mobileQuery.matches) {
            setMobileState(shell.dataset.mobileOpen === 'true');
        } else {
            setDesktopState(collapsed, false);
        }

        try {
            window.localStorage.setItem('heji.backend.locale', locale);
        } catch (error) {
            // Local storage can be unavailable in privacy-restricted browsers.
        }
    };

    const renderThemeOptions = () => {
        if (!themeColorGrid) {
            return;
        }

        themeOptions.forEach(([name, hex]) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'backend-theme-color';
            button.dataset.themeColor = hex;
            button.style.backgroundColor = hex;
            button.setAttribute('aria-label', `${name} ${hex}`);
            button.setAttribute('title', `${name} ${hex}`);
            button.setAttribute('aria-pressed', 'false');
            button.addEventListener('click', () => {
                setThemeColor(hex);
                setPaletteOpen(false);
            });
            themeColorGrid.append(button);
        });
    };

    sidebarToggle.addEventListener('click', () => {
        if (
            shell.dataset.sidebarInlineBound === 'true' &&
            !mobileQuery.matches
        ) {
            return;
        }
        if (mobileQuery.matches) {
            setMobileState(shell.dataset.mobileOpen !== 'true');
        } else {
            sidebarChangedByUser = true;
            shell.dataset.sidebarUserClicked = 'true';
            setDesktopState(!collapsed);
        }
    });
    sidebarOpen.addEventListener('click', () => setMobileState(true));
    scrim.addEventListener('click', () => setMobileState(false));
    themeAction?.addEventListener('click', () => {
        setPaletteOpen(themePalette?.hidden ?? true);
    });
    themePaletteClose?.addEventListener('click', () => setPaletteOpen(false));
    translationAction?.addEventListener('click', () => {
        setLocale(locale === 'en' ? 'zh-CN' : 'en');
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
        if (event.key === 'Escape') {
            setPaletteOpen(false);
            if (mobileQuery.matches) {
                setMobileState(false);
            }
        }
    });
    if (typeof mobileQuery.addEventListener === 'function') {
        mobileQuery.addEventListener('change', () => {
            if (mobileQuery.matches) {
                shell.dataset.sidebarCollapsed = 'false';
                setMobileState(false);
            } else {
                setMobileState(false);
                setDesktopState(collapsed, false);
            }
        });
    } else {
        mobileQuery.addListener(() => {});
    }

    renderThemeOptions();
    setLocale(locale);
    if (
        selectedColor &&
        themeOptions.some(([, hex]) => hex === selectedColor)
    ) {
        setThemeColor(selectedColor);
    }
    setPaletteOpen(false);
    if (mobileQuery.matches) {
        shell.dataset.sidebarCollapsed = 'false';
        setMobileState(false);
    } else {
        setMobileState(false);
        setDesktopState(collapsed, false);
    }

    if (typeof MutationObserver === 'function') {
        const sidebarStateGuard = new MutationObserver(() => {
            if (
                mobileQuery.matches ||
                sidebarChangedByUser ||
                shell.dataset.sidebarUserClicked === 'true' ||
                shell.dataset.sidebarCollapsed === String(collapsed)
            ) {
                return;
            }

            setDesktopState(collapsed, false);
        });
        sidebarStateGuard.observe(shell, {
            attributes: true,
            attributeFilter: ['data-sidebar-collapsed'],
        });
    }
})();
