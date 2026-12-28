# Backend sidebar aria-expanded v5 installer

Unzip into the Laravel project root, the directory containing
`artisan`, then double-click `install-backend-sidebar-aria.bat`.

The installer:

- copies `public/common/js/backend-sidebar-aria.js` into place
- finds Blade files containing `aria-expanded` and the two group labels
- finds common backend layout files containing `</body>`
- removes old sidebar-groups script/include lines
- injects the aria script after `</aside>` or before `</body>`
- backs up every modified Blade file with a `.bak-YYYYMMDD-HHmmss`
  suffix
- prints every modified file path

After it finishes, run `php artisan view:clear` in Docker or PHP, then
hard-refresh the backend page with Ctrl+F5.

First load defaults both groups to `aria-expanded="false"`. Clicking a
group writes the boolean state to localStorage under
`heji.common.backend.sidebar.aria.v5`, and refresh restores it. If other
code sets `aria-expanded="true"` again after load, the script restores
the saved value.

After refresh, the `<html>` element should have
`data-backend-sidebar-aria="2"`.
