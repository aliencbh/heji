document.querySelectorAll('[data-permission-group]').forEach((group) => {
    const select = group.querySelector('[data-select-group]');
    const pages = [...group.querySelectorAll('input[name="pages[]"]')];

    function updateGroupState() {
        select.checked = pages.every((page) => page.checked);
        select.indeterminate =
            !select.checked && pages.some((page) => page.checked);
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

document.querySelectorAll('form[data-confirm-role-removal]').forEach((form) => {
    const button = form.querySelector('[data-role-removal-submit]');

    if (!button) {
        return;
    }

    form.addEventListener('submit', (event) => {
        const username = form.dataset.confirmRoleRemoval;
        let confirmed = false;

        try {
            confirmed = window.confirm(
                `确定删除账号 ${username} 的当前角色关联吗？账号本身不会被删除。`,
            );
        } finally {
            if (!confirmed) {
                event.preventDefault();
            }
        }
    });

    // Keep destructive controls disabled until the confirmation handler exists.
    button.disabled = false;
});
