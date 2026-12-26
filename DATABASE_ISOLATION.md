# Site database configuration guard (Laravel 13)

Install the four PHP files over the project at their relative paths. This patch retains existing `.env` and `.env.testing` behavior. It does not include or modify any secrets, databases, roles, migrations, or Redis settings.

| HEJI_SITE_PROFILE | DB_DATABASE     | DB_USERNAME     |
| ----------------- | --------------- | --------------- |
| shop              | heji_shop       | heji_shop       |
| shop.dev          | heji_shop_dev   | heji_shop_dev   |
| stock             | heji_stock      | heji_stock      |
| stock.dev         | heji_stock_dev  | heji_stock_dev  |
| recipe            | heji_recipe     | heji_recipe     |
| recipe.dev        | heji_recipe_dev | heji_recipe_dev |

Each selected site's config must use `DB_CONNECTION=pgsql`, a nonempty password, a single TCP hostname or IP, a valid port, and an empty or null `DB_URL`. Existing template settings are compatible after a password is supplied. The guard checks the resolved configuration before providers are registered, even if configuration is cached. It rejects alternative connection options, read/write overrides, alternate pool database/port, non-public schema, nonempty table prefix, and unexpected driver or database identities. Only the validated `pgsql` named connection is retained for selected profiles; Redis is unchanged. Other deployment options (including TLS certificate configuration) require an explicit reviewed extension of the allowlist. The existing `DB_SSLMODE` must be a recognized libpq mode; this patch does not enforce TLS, which must be configured and verified before production use.

This is a configuration guard, not PostgreSQL authorization. It does not connect to a database during bootstrap and does not verify the server, role privileges, actual database identity, server TLS, or unique passwords. Use separate restricted login roles and explicit server-side database ACLs; revoke inappropriate PUBLIC CONNECT privileges and verify negative cross-database connection tests before deployment. A role name alone is not proof of isolation. Do not deploy to production or run real-site migrations yet. A process with no selector retains the existing default behavior; production PHP-FPM pools must explicitly set the selector and prevent untrusted callers from selecting it.

## Verification after installing

From the project root in PowerShell, with the selector absent and the existing dedicated testing database available:

```powershell
Remove-Item Env:HEJI_SITE_PROFILE -ErrorAction SilentlyContinue
php artisan test --env=testing
```

The two new/updated test files check actual Laravel bootstrap using temporary dotenv fixtures, six expected database identities, wrong database/role, URL and other option overrides, incomplete configuration, cache mismatch, and error message redaction. No real site database connections are made by these new tests. Existing feature tests still use the dedicated `heji_testing` database. The full Laravel suite must be run in the project environment. Rebuild each profile cache after later updating its credentials; do not copy cached configuration files across profiles. Do not set the selector for the general test suite.
