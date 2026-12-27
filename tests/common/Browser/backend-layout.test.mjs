import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';

const source = readFileSync(
    new URL('../../../public/common/js/backend-layout.js', import.meta.url),
    'utf8',
);

class Element extends EventTarget {
    constructor(attributes = {}) {
        super();
        this.dataset = {};
        this.attributes = new Map(Object.entries(attributes));
        this.hidden = false;
    }

    addEventListener(type, listener) {
        super.addEventListener(type, listener);
    }

    setAttribute(name, value) {
        this.attributes.set(name, String(value));
    }

    getAttribute(name) {
        return this.attributes.get(name) ?? null;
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
            localStorage: {
                getItem(key) {
                    return storage.get(key) ?? null;
                },
                setItem(key, value) {
                    storage.set(key, value);
                },
            },
        },
    };
}

function render({ mobile = false, storedTheme = null } = {}) {
    const shell = new Element();
    const sidebarToggle = new Element();
    const sidebarOpen = new Element();
    const layoutAction = new Element({ 'aria-pressed': 'false' });
    const scrim = new Element();
    const groupToggle = new Element({ 'aria-expanded': 'true' });
    groupToggle.dataset.sidebarGroupTarget = 'group-content';
    const groupContent = new Element();
    const context = createWindow(mobile);
    if (storedTheme) {
        context.storage.set('heji.backend.theme', storedTheme);
    }

    const elements = new Map([
        ['backend-shell', shell],
        ['backend-sidebar-toggle', sidebarToggle],
        ['backend-sidebar-open', sidebarOpen],
        ['backend-layout-action', layoutAction],
        ['backend-sidebar-scrim', scrim],
        ['group-content', groupContent],
    ]);
    const documentListeners = new Map();
    const document = {
        body: { dataset: {}, classList: { toggle() {} } },
        getElementById(id) {
            return elements.get(id) ?? null;
        },
        querySelectorAll(selector) {
            return selector === '[data-sidebar-group-target]'
                ? [groupToggle]
                : [];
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
        layoutAction,
        scrim,
        groupToggle,
        groupContent,
        document,
    };
}

test('switches the full page between black and blue themes and persists the choice', () => {
    const view = render();

    assert.equal(view.shell.dataset.theme, 'black');
    assert.equal(view.document.body.dataset.theme, 'black');
    assert.equal(view.context.storage.get('heji.backend.theme'), 'black');
    view.layoutAction.dispatchEvent(new Event('click'));
    assert.equal(view.shell.dataset.theme, 'blue');
    assert.equal(view.document.body.dataset.theme, 'blue');
    assert.equal(view.context.storage.get('heji.backend.theme'), 'blue');
    assert.equal(view.layoutAction.getAttribute('aria-pressed'), 'true');
    assert.equal(
        view.layoutAction.getAttribute('aria-label'),
        '切换为黑色主题',
    );

    view.layoutAction.dispatchEvent(new Event('click'));
    assert.equal(view.shell.dataset.theme, 'black');
    assert.equal(view.layoutAction.getAttribute('aria-pressed'), 'false');
    assert.equal(view.context.storage.get('heji.backend.theme'), 'black');
    assert.equal(
        view.layoutAction.getAttribute('aria-label'),
        '切换为蓝色主题',
    );
});

test('collapses and expands the desktop sidebar and persists the state', () => {
    const view = render();

    view.sidebarToggle.dispatchEvent(new Event('click'));
    assert.equal(view.shell.dataset.sidebarCollapsed, 'true');
    assert.equal(view.context.storage.get('heji.backend.sidebar'), 'collapsed');

    view.sidebarToggle.dispatchEvent(new Event('click'));
    assert.equal(view.shell.dataset.sidebarCollapsed, 'false');
    assert.equal(view.context.storage.get('heji.backend.sidebar'), 'expanded');
});

test('restores a stored blue theme and keeps mobile navigation open and closable', () => {
    const view = render({ mobile: true, storedTheme: 'blue' });

    assert.equal(view.shell.dataset.theme, 'blue');
    assert.equal(view.layoutAction.getAttribute('aria-pressed'), 'true');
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
    assert.equal(view.shell.dataset.sidebarCollapsed, 'false');
});

test('toggles navigation groups without changing the active layout', () => {
    const view = render();

    view.groupToggle.dispatchEvent(new Event('click'));
    assert.equal(view.groupToggle.getAttribute('aria-expanded'), 'false');
    assert.equal(view.groupContent.hidden, true);

    view.groupToggle.dispatchEvent(new Event('click'));
    assert.equal(view.groupToggle.getAttribute('aria-expanded'), 'true');
    assert.equal(view.groupContent.hidden, false);
});
