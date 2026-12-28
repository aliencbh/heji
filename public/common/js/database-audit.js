const auditForm = document.querySelector('[data-audit-selection]');
const selectAuditPage = auditForm?.querySelector('[data-audit-select-page]');

if (selectAuditPage) {
    const ids = [...auditForm.querySelectorAll('input[name="ids[]"]')];

    function updatePageSelection() {
        selectAuditPage.checked =
            ids.length > 0 && ids.every((input) => input.checked);
        selectAuditPage.indeterminate =
            !selectAuditPage.checked && ids.some((input) => input.checked);
    }

    selectAuditPage.hidden = ids.length === 0;
    selectAuditPage.addEventListener('change', () => {
        ids.forEach((input) => {
            input.checked = selectAuditPage.checked;
        });
        updatePageSelection();
    });
    ids.forEach((input) =>
        input.addEventListener('change', updatePageSelection),
    );
    updatePageSelection();
}
