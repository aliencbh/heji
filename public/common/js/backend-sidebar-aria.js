(function () {
    'use strict';

    var STORAGE_KEY = 'heji.common.backend.sidebar.aria.v5';
    var OLD_STORAGE_KEYS = [
        'heji.shop.sidebar.groups.v1',
        'heji.shop.sidebar.groups.v2',
        'heji.common.backend.sidebar.groups.v1',
        'heji.common.backend.sidebar.groups.v2',
        'heji.common.backend.sidebar.groups.v3',
        'heji.common.backend.sidebar.aria.v4',
    ];
    var GROUPS = [
        {
            key: 'workbench',
            label: '工作台',
            children: ['后台首页', '分类管理'],
        },
        {
            key: 'developer',
            label: '开发者',
            children: [
                '服务与页面权限',
                '数据库日志',
                '错误日志',
                '测试日志',
                '数据库备份',
                '服务状态',
            ],
        },
    ];
    var groups = [];
    var applying = false;
    var repairTimer = null;

    function normalizeText(element) {
        return (element.textContent || '').replace(/\s+/g, '');
    }

    function defaultState() {
        return { workbench: false, developer: false };
    }

    function readState() {
        var state = defaultState();

        try {
            OLD_STORAGE_KEYS.forEach(function (key) {
                window.localStorage.removeItem(key);
            });

            var saved = JSON.parse(
                window.localStorage.getItem(STORAGE_KEY) || '{}',
            );

            GROUPS.forEach(function (group) {
                if (typeof saved[group.key] === 'boolean') {
                    state[group.key] = saved[group.key];
                }
            });
        } catch (error) {
            // localStorage 不可用时保持默认收缩。
        }

        return state;
    }

    function writeState(state) {
        try {
            window.localStorage.setItem(
                STORAGE_KEY,
                JSON.stringify({
                    workbench: state.workbench === true,
                    developer: state.developer === true,
                }),
            );
        } catch (error) {
            // 写入失败不影响本次页面内的开关。
        }
    }

    function matchesLabel(element, label) {
        var text = normalizeText(element);

        return text === label || text.startsWith(label) || text.includes(label);
    }

    function inSidebar(element) {
        return Boolean(
            element.closest(
                'aside, [data-sidebar], [class*="sidebar"], [id*="sidebar"]',
            ),
        );
    }

    function candidateScore(element) {
        if (element.tagName === 'BUTTON') {
            return 0;
        }

        if (element.getAttribute('role') === 'button') {
            return 1;
        }

        if (element.tagName === 'A') {
            return 2;
        }

        return 3;
    }

    function findButton(definition) {
        var other = GROUPS.find(function (group) {
            return group.key !== definition.key;
        });
        var candidates = Array.from(
            document.querySelectorAll('[aria-expanded]'),
        ).filter(function (element) {
            var text = normalizeText(element);

            return (
                matchesLabel(element, definition.label) &&
                !text.includes(other.label) &&
                !definition.children.some(function (label) {
                    return text.includes(label);
                }) &&
                !element.closest('main, article')
            );
        });

        candidates.sort(function (a, b) {
            var sidebarOrder = Number(inSidebar(b)) - Number(inSidebar(a));

            if (sidebarOrder !== 0) {
                return sidebarOrder;
            }

            var tagOrder = candidateScore(a) - candidateScore(b);

            if (tagOrder !== 0) {
                return tagOrder;
            }

            return normalizeText(a).length - normalizeText(b).length;
        });

        return candidates[0] || null;
    }

    function rowFor(candidate, label) {
        var row = candidate;

        while (
            row.parentElement &&
            normalizeText(row.parentElement) === label &&
            !/^(ASIDE|NAV|UL|BODY|HTML)$/.test(row.parentElement.tagName)
        ) {
            row = row.parentElement;
        }

        return row;
    }

    function knownChildRows(definition, button) {
        var containers = Array.from(
            document.querySelectorAll(
                'aside, [data-sidebar], [class*="sidebar"], [id*="sidebar"]',
            ),
        );
        var rows = [];
        var seen = new Set();

        if (containers.length === 0 && document.body) {
            containers = [document.body];
        }

        containers.forEach(function (container) {
            var candidates = Array.from(
                container.querySelectorAll(
                    'button, a, [role="button"], div, li, span',
                ),
            );

            definition.children.forEach(function (label) {
                candidates
                    .filter(function (candidate) {
                        return normalizeText(candidate) === label;
                    })
                    .forEach(function (candidate) {
                        if (candidate.closest('main, article')) {
                            return;
                        }

                        var row = rowFor(candidate, label);

                        if (
                            seen.has(row) ||
                            row === button ||
                            row.contains(button) ||
                            button.contains(row)
                        ) {
                            return;
                        }

                        seen.add(row);
                        rows.push(row);
                    });
            });
        });

        return rows;
    }

    function panelsFor(button, definition) {
        var panels = [];
        var seen = new Set();

        function add(panel) {
            if (
                panel &&
                !seen.has(panel) &&
                panel !== button &&
                !panel.contains(button)
            ) {
                seen.add(panel);
                panels.push(panel);
            }
        }

        var controls = button.getAttribute('aria-controls');

        if (controls) {
            controls.split(/\s+/).forEach(function (id) {
                add(document.getElementById(id));
            });
        }

        if (panels.length === 0) {
            var node = button;

            for (var depth = 0; depth < 4 && node; depth++) {
                var sibling = node.nextElementSibling;

                if (
                    sibling &&
                    definition.children.some(function (label) {
                        return normalizeText(sibling).includes(label);
                    })
                ) {
                    add(sibling);
                    break;
                }

                node = node.parentElement;
            }
        }

        knownChildRows(definition, button).forEach(function (row) {
            var covered = panels.some(function (panel) {
                return (
                    panel === row || panel.contains(row) || row.contains(panel)
                );
            });

            if (!covered) {
                add(row);
            }
        });

        return panels;
    }

    function chevronFor(button) {
        var svgs = Array.from(button.querySelectorAll('svg'));

        return svgs.length > 0 ? svgs[svgs.length - 1] : null;
    }

    function bindGroup(group) {
        if (group.button.dataset.backendSidebarAriaBound === '1') {
            return;
        }

        group.button.dataset.backendSidebarAriaBound = '1';

        group.button.addEventListener(
            'click',
            function (event) {
                event.preventDefault();
                event.stopPropagation();
                event.stopImmediatePropagation();

                var state = readState();
                state[group.key] = !(state[group.key] === true);
                writeState(state);
                applyState(state);
            },
            true,
        );
    }

    function scan() {
        var found = [];

        GROUPS.forEach(function (definition) {
            var button = findButton(definition);

            if (!button) {
                return;
            }

            var group = {
                key: definition.key,
                label: definition.label,
                button: button,
                panels: panelsFor(button, definition),
                chevron: chevronFor(button),
            };

            bindGroup(group);
            found.push(group);
        });

        return found;
    }

    function applyState(state) {
        applying = true;

        groups.forEach(function (group) {
            var open = state[group.key] === true;

            group.button.setAttribute('aria-expanded', String(open));
            group.button.dataset.backendSidebarOpen = String(open);

            if (group.chevron) {
                group.chevron.style.transition = 'transform 0.2s ease';
                group.chevron.style.transformOrigin = 'center';
                group.chevron.style.transform = open
                    ? 'rotate(90deg)'
                    : 'rotate(0deg)';
            }

            group.panels.forEach(function (panel) {
                if (open) {
                    panel.removeAttribute('hidden');
                    panel.removeAttribute('inert');
                    panel.classList.remove('hidden');
                    panel.classList.remove('d-none');
                    panel.style.removeProperty('display');
                    panel.style.removeProperty('visibility');
                } else {
                    panel.setAttribute('hidden', '');
                    panel.setAttribute('inert', '');
                    panel.style.setProperty('display', 'none', 'important');
                    panel.style.setProperty(
                        'visibility',
                        'hidden',
                        'important',
                    );
                }
            });

            document.documentElement.setAttribute(
                'data-backend-sidebar-' + group.key,
                open ? 'open' : 'closed',
            );
        });

        document.documentElement.setAttribute(
            'data-backend-sidebar-aria',
            String(groups.length),
        );

        applying = false;
    }

    function isApplied(state) {
        var foundKeys = new Set(
            groups.map(function (group) {
                return group.key;
            }),
        );

        if (!foundKeys.has('workbench') || !foundKeys.has('developer')) {
            return false;
        }

        return groups.every(function (group) {
            var open = state[group.key] === true;

            if (!group.button.isConnected) {
                return false;
            }

            if (group.button.getAttribute('aria-expanded') !== String(open)) {
                return false;
            }

            return group.panels.every(function (panel) {
                if (!panel.isConnected) {
                    return false;
                }

                if (!open) {
                    return panel.style.getPropertyValue('display') === 'none';
                }

                return (
                    panel.style.getPropertyValue('display') !== 'none' &&
                    window.getComputedStyle(panel).display !== 'none'
                );
            });
        });
    }

    function refresh() {
        groups = scan();
        applyState(readState());

        if (groups.length < 2 && window.console) {
            window.console.warn(
                '[backend-sidebar-aria] buttons found:',
                groups.length,
                groups.map(function (group) {
                    return group.key;
                }),
            );
        }

        return groups.length;
    }

    function scheduleRepair() {
        if (applying || repairTimer !== null) {
            return;
        }

        repairTimer = setTimeout(function () {
            repairTimer = null;

            if (!isApplied(readState())) {
                refresh();
            }
        }, 30);
    }

    window.__backendSidebarAria = {
        refresh: refresh,
        state: readState,
    };

    refresh();

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () {
            setTimeout(refresh, 0);
        });
    }

    document.addEventListener('livewire:navigated', function () {
        setTimeout(refresh, 0);
    });

    document.addEventListener('turbo:load', function () {
        setTimeout(refresh, 0);
    });

    window.addEventListener('load', function () {
        setTimeout(scheduleRepair, 0);
    });

    if (window.MutationObserver && document.body) {
        new MutationObserver(scheduleRepair).observe(document.body, {
            childList: true,
            subtree: true,
            attributes: true,
            attributeFilter: [
                'aria-expanded',
                'style',
                'class',
                'hidden',
                'inert',
            ],
        });
    }
})();
