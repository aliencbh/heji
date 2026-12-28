import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';

const source = readFileSync(
    new URL('../../../public/common/js/database-audit.js', import.meta.url),
    'utf8',
);

class Checkbox extends EventTarget {
    constructor(checked = false) {
        super();
        this.checked = checked;
        this.hidden = true;
        this.indeterminate = false;
    }
    change(checked) {
        this.checked = checked;
        this.dispatchEvent(new Event('change'));
    }
}

function renderAuditRows(rows) {
    const select = new Checkbox();
    runInNewContext(source, {
        document: {
            querySelector(selector) {
                assert.equal(selector, '[data-audit-selection]');
                return {
                    querySelector(selector) {
                        assert.equal(selector, '[data-audit-select-page]');
                        return select;
                    },
                    querySelectorAll(selector) {
                        assert.equal(selector, 'input[name="ids[]"]');
                        return rows;
                    },
                };
            },
        },
    });
    return select;
}

void test('selects and clears all visible audit entries and reflects individual checks', () => {
    const first = new Checkbox(true);
    const second = new Checkbox();
    const select = renderAuditRows([first, second]);

    assert.equal(select.hidden, false);
    assert.equal(select.indeterminate, true);
    select.change(true);
    assert.equal(first.checked, true);
    assert.equal(second.checked, true);
    assert.equal(select.indeterminate, false);
    first.change(false);
    assert.equal(select.checked, false);
    assert.equal(select.indeterminate, true);

    select.change(false);
    assert.equal(second.checked, false);
    assert.equal(select.indeterminate, false);
});

void test('keeps select all hidden for an empty result', () => {
    const select = renderAuditRows([]);
    assert.equal(select.hidden, true);
    assert.equal(select.checked, false);
});
