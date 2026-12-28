import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';

const source = readFileSync(
    new URL('../../../public/common/js/backend-layout-v8.js', import.meta.url),
    'utf8',
);

class ClassList {
    constructor() {
        this.values = new Set();
    }
    toggle(name, force) {
        const shouldAdd = force ?? !this.values.has(name);
        if (shouldAdd) {
            this.values.add(name);
        } else {
            this.values.delete(name);
        }
        return shouldAdd;
    }
}
class Element extends EventTarget {
    constructor(attributes = {}) {
        super();
        this.dataset = {};
        this.attributes = new Map(Object.entries(attributes));
        this.children = [];
        this.classList = new ClassList();
        this.hidden = false;
        this.style = {
            values: new Map(),
            setProperty: (name, value) => this.style.values.set(name, value),
        };
        this.textContent = '';
    }
    setAttribute(name, value) {
        this.attributes.set(name, String(value));
    }

    getAttribute(name) {
        return this.attributes.get(name) ?? null;
    }

    append(child) {
        this.children.push(child);
    }

    querySelectorAll(selector) {
        if (selector === '[data-theme-color]') {
            return this.children.filter((child) => child.dataset.themeColor);
        }

        return [];
    }
}
function createWindow(matches = false) {
    const listeners = new Map();
    const mediaQuery = {
        matches,
        addEventListener(type, listener) {
            listeners.set(type, listener);
        },
        change(nextMatches) {
            mediaQuery.matches = nextMatches;
            listeners.get('change')?.();
        },
    };
    const storage = new Map();
    return {
        mediaQuery,
        storage,
        window: {
            matchMedia() {
                return mediaQuery;
            },
            sessionStorage: {
                getItem(key) {
                    return storage.get(key) ?? null;
                },
                setItem(key, value) {
                    storage.set(key, value);
                },
                removeItem(key) {
                    storage.delete(key);
                },
            },
            localStorage: {
                getItem(key) {
                    return storage.get(key) ?? null;
                },
                setItem(key, value) {
                    storage.set(key, value);
                },
                removeItem(key) {
                    storage.delete(key);
                },
            },
        },
    };
}
function render({
    mobile = false,
    storedColor = null,
    storedSidebar = null,
} = {}) {
    const shell = new Element();
    const sidebarToggle = new Element();
    const sidebarOpen = new Element();
    const themeAction = new Element({ 'aria-expanded': 'false' });
    const translationAction = new Element({ 'aria-pressed': 'false' });
    const themePalette = new Element();
    const themeColorGrid = new Element();
    const themePaletteClose = new Element();
    const scrim = new Element();
    const groupToggle = new Element({ 'aria-expanded': 'true' });
    const groupContent = new Element();
    const i18nLabel = new Element({
        'data-i18n-zh': '切换布局',
        'data-i18n-en': 'Toggle layout',
    });
    i18nLabel.textContent = '切换布局';
    groupToggle.dataset.sidebarGroupTarget = 'group-content';
    themePalette.hidden = true;
    const context = createWindow(mobile);
    if (storedColor) {
        context.storage.set('heji.backend.color', storedColor);
    }
    if (storedSidebar) {
        context.storage.set('heji.backend.sidebar.v8.released2', 'true');
        context.storage.set('heji.backend.sidebar.v8.initialized', 'true');
        context.storage.set('heji.backend.sidebar.v8', storedSidebar);
        context.storage.set('heji.backend.sidebar.v8.clicked', 'true');
    }
    const elements = new Map([
        ['backend-shell', shell],
        ['backend-sidebar-toggle', sidebarToggle],
        ['backend-sidebar-open', sidebarOpen],
        ['backend-layout-action', themeAction],
        ['backend-translation-action', translationAction],
        ['backend-theme-palette', themePalette],
        ['backend-theme-colors', themeColorGrid],
        ['backend-theme-palette-close', themePaletteClose],
        ['backend-sidebar-scrim', scrim],
        ['group-content', groupContent],
    ]);
    const documentListeners = new Map();
    const document = {
        body: {
            dataset: {},
            classList: new ClassList(),
            style: {
                values: new Map(),
                setProperty(name, value) {
                    this.values.set(name, value);
                },
            },
        },
        documentElement: { lang: 'zh-CN' },
        createElement() {
            return new Element();
        },
        getElementById(id) {
            return elements.get(id) ?? null;
        },
        querySelectorAll(selector) {
            if (selector === '[data-sidebar-group-target]') {
                return [groupToggle];
            }
            if (selector === '[data-i18n-zh][data-i18n-en]') {
                return [i18nLabel];
            }
            if (selector === '[data-theme-color]') {
                return themeColorGrid.querySelectorAll(selector);
            }
            return [];
        },
        addEventListener(type, listener) {
            documentListeners.set(type, listener);
        },
        dispatchEvent(event) {
            documentListeners.get(event.type)?.(event);
        },
    };
    runInNewContext(source, { document, window: context.window });

    return {
        context,
        shell,
        sidebarToggle,
        sidebarOpen,
        themeAction,
        translationAction,
        themePalette,
        themeColorGrid,
        themePaletteClose,
        scrim,
        groupToggle,
        groupContent,
        i18nLabel,
        document,
    };
}

void test('renders 100 color choices and applies the selected color to the full page', () => {
    const view = render();
    assert.equal(view.themeColorGrid.children.length, 100);
    view.themeAction.dispatchEvent(new Event('click'));
    assert.equal(view.themePalette.hidden, false);
    assert.equal(view.themeAction.getAttribute('aria-expanded'), 'true');
    view.themeColorGrid.children[0].dispatchEvent(new Event('click'));
    assert.equal(view.document.body.dataset.theme, 'palette');
    assert.equal(view.shell.dataset.theme, 'palette');
    assert.equal(
        view.document.body.style.values.get('--theme-color'),
        '#DC143C',
    );
    assert.equal(view.themePalette.hidden, true);
    assert.equal(
        view.themeColorGrid.children[0].getAttribute('aria-pressed'),
        'true',
    );
    assert.equal(view.context.storage.get('heji.backend.color'), '#DC143C');
});
void test('switches the shared navigation language between Chinese and English', () => {
    const view = render();

    view.translationAction.dispatchEvent(new Event('click'));
    assert.equal(view.document.documentElement.lang, 'en');
    assert.equal(view.i18nLabel.textContent, 'Toggle layout');
    assert.equal(view.translationAction.getAttribute('aria-pressed'), 'true');
    assert.equal(view.context.storage.get('heji.backend.locale'), 'en');
    view.translationAction.dispatchEvent(new Event('click'));
    assert.equal(view.document.documentElement.lang, 'zh-CN');
    assert.equal(view.i18nLabel.textContent, '切换布局');
    assert.equal(view.translationAction.getAttribute('aria-pressed'), 'false');
});

void test('collapses and expands the desktop sidebar and persists the state', () => {
    const view = render();
    assert.equal(view.shell.dataset.sidebarCollapsed, 'true');
    assert.equal(
        view.context.storage.get('heji.backend.sidebar.v8'),
        undefined,
    );
    view.sidebarToggle.dispatchEvent(new Event('click'));
    assert.equal(view.shell.dataset.sidebarCollapsed, 'false');
    assert.equal(
        view.context.storage.get('heji.backend.sidebar.v8'),
        'expanded',
    );
    view.sidebarToggle.dispatchEvent(new Event('click'));
    assert.equal(view.shell.dataset.sidebarCollapsed, 'true');
    assert.equal(
        view.context.storage.get('heji.backend.sidebar.v8'),
        'collapsed',
    );
});

void test('restores the sidebar state after a saved user choice', () => {
    const view = render({ storedSidebar: 'expanded' });
    assert.equal(view.shell.dataset.sidebarCollapsed, 'false');
    assert.equal(
        view.context.storage.get('heji.backend.sidebar.v8'),
        'expanded',
    );
});

void test('restores a stored color and keeps mobile navigation open and closable', () => {
    const view = render({ mobile: true, storedColor: '#2196F3' });
    assert.equal(view.shell.dataset.theme, 'palette');
    assert.equal(
        view.document.body.style.values.get('--theme-color'),
        '#2196F3',
    );
    view.sidebarOpen.dispatchEvent(new Event('click'));
    assert.equal(view.shell.dataset.mobileOpen, 'true');
    const escapeEvent = new Event('keydown');
    escapeEvent.key = 'Escape';
    view.document.dispatchEvent(escapeEvent);
    assert.equal(view.shell.dataset.mobileOpen, 'false');
    view.sidebarOpen.dispatchEvent(new Event('click'));
    assert.equal(view.shell.dataset.mobileOpen, 'true');
    view.scrim.dispatchEvent(new Event('click'));
    assert.equal(view.shell.dataset.mobileOpen, 'false');
    view.context.mediaQuery.change(false);
    assert.equal(view.shell.dataset.sidebarCollapsed, 'true');
});
void test('toggles navigation groups without changing the selected color', () => {
    const view = render();

    view.groupToggle.dispatchEvent(new Event('click'));
    assert.equal(view.groupToggle.getAttribute('aria-expanded'), 'false');
    assert.equal(view.groupContent.hidden, true);

    view.groupToggle.dispatchEvent(new Event('click'));
    assert.equal(view.groupToggle.getAttribute('aria-expanded'), 'true');
    assert.equal(view.groupContent.hidden, false);
});
