(() => {
    const form = document.querySelector('#category-table-form');
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    const selectPage = form.querySelector('[data-select-page]');
    const selections = [
        ...form.querySelectorAll('input[name="selected_ids[]"]'),
    ];
    if (selectPage instanceof HTMLInputElement && selections.length > 0) {
        const updateSelectPage = () => {
            const count = selections.filter(
                (checkbox) => checkbox.checked,
            ).length;
            selectPage.checked = count === selections.length;
            selectPage.indeterminate = count > 0 && count < selections.length;
        };

        selectPage.hidden = false;
        selectPage.addEventListener('change', () => {
            for (const checkbox of selections) {
                checkbox.checked = selectPage.checked;
            }
            updateSelectPage();
        });
        for (const checkbox of selections) {
            checkbox.addEventListener('change', updateSelectPage);
        }
        updateSelectPage();
    }

    const applyColumns = form.querySelector('[data-apply-columns]');
    const headers = [...form.querySelectorAll('[data-category-column]')];
    const order = [...form.querySelectorAll('input[name="column_order[]"]')];

    const moveColumn = (from, to) => {
        if (!to || from === to) {
            return;
        }

        const fromInput = order.find(
            (input) => input.value === from.dataset.categoryColumn,
        );
        const toInput = order.find(
            (input) => input.value === to.dataset.categoryColumn,
        );
        if (headers.indexOf(from) < headers.indexOf(to)) {
            toInput.after(fromInput);
        } else {
            toInput.before(fromInput);
        }
        form.requestSubmit(applyColumns);
    };

    for (const [index, header] of headers.entries()) {
        const handle = header.querySelector('[data-move-column]');
        handle.hidden = headers.length < 2;
        let origin;

        handle.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
                event.preventDefault();
                moveColumn(
                    header,
                    headers[index + (event.key === 'ArrowLeft' ? -1 : 1)],
                );
            }
        });
        handle.addEventListener('pointerdown', (event) => {
            if (event.isPrimary && event.button === 0) {
                origin = event.clientX;
                handle.setPointerCapture(event.pointerId);
            }
        });
        handle.addEventListener('pointerup', (event) => {
            if (origin !== undefined && Math.abs(event.clientX - origin) >= 8) {
                const target = document
                    .elementFromPoint(event.clientX, event.clientY)
                    ?.closest('[data-category-column]');
                moveColumn(header, target);
            }
            origin = undefined;
        });
        handle.addEventListener('pointercancel', () => {
            origin = undefined;
        });
    }
})();
