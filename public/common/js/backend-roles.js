document.querySelectorAll('[data-permission-group]').forEach((group) => {
    const select = group.querySelector('[data-select-group]');
    const pages = [...group.querySelectorAll('input[name="pages[]"]')];

    function updateGroupState() {
        select.checked = pages.every((page) => page.checked);
        select.indeterminate = !select.checked && pages.some((page) => page.checked);
    }

    select.disabled = false;
    select.addEventListener('change', () => {
        pages.forEach((page) => {
            page.checked = select.checked;
        });
        updateGroupState();
    });
    pages.forEach((page) => page.addEventListener('change', updateGroupState));
    updateGroupState();
});
