import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';

const script = readFileSync(
    new URL('../../../public/common/js/backend-roles.js', import.meta.url),
    'utf8',
);

class Checkbox extends EventTarget {
    constructor(checked = false, disabled = false) {
        super();
        this.checked = checked;
        this.disabled = disabled;
        this.indeterminate = false;
    }
    change(checked) {
        this.checked = checked;
        this.dispatchEvent(new Event('change'));
    }
}

function permissionGroup(...pages) {
    const select = new Checkbox(false, true);

    return {
        select,
        querySelector(selector) {
            assert.equal(selector, '[data-select-group]');
            return select;
        },
        querySelectorAll(selector) {
            assert.equal(selector, 'input[name="pages[]"]');
            return pages;
        },
    };
}
void test('controller groups reflect partial selection and can select or clear all pages independently', () => {
    const list = new Checkbox(true);
    const edit = new Checkbox();
    const home = new Checkbox(true);
    const categories = permissionGroup(list, edit);
    const workspace = permissionGroup(home);
    runInNewContext(script, {
        document: {
            querySelectorAll(selector) {
                assert.equal(selector, '[data-permission-group]');
                return [workspace, categories];
            },
        },
    });

    assert.equal(categories.select.disabled, false);
    assert.equal(categories.select.checked, false);
    assert.equal(categories.select.indeterminate, true);
    assert.equal(workspace.select.checked, true);
    categories.select.change(true);
    assert.equal(list.checked, true);
    assert.equal(edit.checked, true);
    assert.equal(categories.select.indeterminate, false);

    list.change(false);
    assert.equal(categories.select.checked, false);
    assert.equal(categories.select.indeterminate, true);
    categories.select.change(false);
    assert.equal(list.checked, false);
    assert.equal(edit.checked, false);
    assert.equal(categories.select.indeterminate, false);
    assert.equal(home.checked, true);
});
