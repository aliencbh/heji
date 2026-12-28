import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';

const source = readFileSync(
    new URL('../../../public/common/js/backend-roles.js', import.meta.url),
    'utf8',
);

function control(initial = {}) {
    const listeners = new Map();
    return {
        checked: false,
        disabled: true,
        indeterminate: false,
        ...initial,
        addEventListener(name, callback) {
            listeners.set(name, callback);
        },
        emit(name, event = {}) {
            return listeners.get(name)?.(event);
        },
    };
}
function removalForm(username, hasButton = true) {
    const button = hasButton ? control() : null;
    const form = control({
        dataset: { confirmRoleRemoval: username },
        querySelector(selector) {
            assert.equal(selector, '[data-role-removal-submit]');
            return button;
        },
    });

    return { form, button };
}
function load({ groups = [], forms = [], confirm = () => false } = {}) {
    runInNewContext(source, {
        document: {
            querySelectorAll(selector) {
                if (selector === '[data-permission-group]') return groups;
                if (selector === 'form[data-confirm-role-removal]')
                    return forms;
                throw new Error(`Unexpected selector: ${selector}`);
            },
        },
        window: { confirm },
    });
}
void test('permission group keeps select-all and partial state synchronized', () => {
    const select = control();
    const first = control({ checked: true });
    const second = control();
    const group = {
        querySelector: () => select,
        querySelectorAll: () => [first, second],
    };

    load({ groups: [group] });

    assert.equal(select.disabled, false);
    assert.equal(select.checked, false);
    assert.equal(select.indeterminate, true);
    select.checked = true;
    select.emit('change');
    assert.equal(first.checked, true);
    assert.equal(second.checked, true);
    assert.equal(select.indeterminate, false);

    first.checked = false;
    first.emit('change');
    assert.equal(select.checked, false);
    assert.equal(select.indeterminate, true);

    select.checked = false;
    select.emit('change');
    assert.equal(first.checked, false);
    assert.equal(second.checked, false);
    assert.equal(select.indeterminate, false);
});
void test('cancel prevents submission and confirmation permits only the selected row', () => {
    const first = removalForm('member-alpha');
    const second = removalForm('member-beta');
    const messages = [];
    let allowed = false;

    load({
        forms: [first.form, second.form],
        confirm(message) {
            messages.push(message);
            return allowed;
        },
    });

    assert.equal(first.button.disabled, false);
    assert.equal(second.button.disabled, false);
    let cancelled = 0;
    first.form.emit('submit', { preventDefault: () => cancelled++ });
    assert.equal(cancelled, 1);
    assert.match(messages[0], /member-alpha/);
    assert.doesNotMatch(messages[0], /member-beta/);

    allowed = true;
    second.form.emit('submit', { preventDefault: () => cancelled++ });
    assert.equal(cancelled, 1);
    assert.match(messages[1], /member-beta/);
    assert.doesNotMatch(messages[1], /member-alpha/);
});
void test('confirmation errors fail closed', () => {
    const row = removalForm('member-error');
    load({
        forms: [row.form],
        confirm() {
            throw new Error('Dialog unavailable');
        },
    });

    let cancelled = false;
    assert.throws(
        () =>
            row.form.emit('submit', {
                preventDefault: () => {
                    cancelled = true;
                },
            }),
        /Dialog unavailable/,
    );
    assert.equal(cancelled, true);
});
void test('missing removal controls and pages without members do not break initialization', () => {
    const incomplete = removalForm('member-missing', false);
    load({ forms: [incomplete.form] });
    assert.equal(incomplete.form.emit('submit'), undefined);
    assert.doesNotThrow(() => load());
});
