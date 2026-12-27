# Site database configuration guard (Laravel 13)

| HEJI_SITE_PROFILE | DB_DATABASE     | DB_USERNAME     |
| ----------------- | --------------- | --------------- |
| shop              | heji_shop       | heji_shop       |
| shop.dev          | heji_shop_dev   | heji_shop_dev   |
| stock             | heji_stock      | heji_stock      |
| stock.dev         | heji_stock_dev  | heji_stock_dev  |
| recipe            | heji_recipe     | heji_recipe     |
| recipe.dev        | heji_recipe_dev | heji_recipe_dev |

Each selected site's config must use `DB_CONNECTION=pgsql`, a nonempty password, a single TCP hostname or IP, a valid port, and an empty or null `DB_URL`. Existing template settings are compatible after a password is supplied. The guard checks the resolved configuration before providers are registered, even if configuration is cached. It rejects alternative connection options, read/write overrides, alternate pool database/port, non-public schema, nonempty table prefix, and unexpected driver or database identities. Only the validated `pgsql` named connection is retained for selected profiles; Redis is unchanged. Other deployment options (including TLS certificate configuration) require an explicit reviewed extension of the allowlist. The existing `DB_SSLMODE` must be a recognized libpq mode; this patch does not enforce TLS, which must be configured and verified before production use.

## Deploy or upgrade a site database

Provision the database and its restricted login role from the table above, with that site's own credentials and database connection ACL. Set `HEJI_SITE_PROFILE` in the installation process environment and supply the matching site environment file with its `APP_KEY`. The existing Composer setup entry point now deploys the database and applies its permissions automatically.

```sh
composer setup
```

For unattended installations, inject `HEJI_DATABASE_DEPLOY_PASSWORD` from the deployment secret store into the setup process. The administrator defaults to `postgres`. Set `HEJI_DATABASE_DEPLOY_ADMINISTRATOR` to select another PostgreSQL superuser. Interactive setup prompts for the password when the secret is absent. Give the web and worker processes only the corresponding site login credentials. For an unselected development installation, setup generates `APP_KEY` when it is empty.

For database-only maintenance, use the `heji:database:deploy` Artisan command with the site profile selected.

The command runs Laravel's shared and selected module migrations, grants the site's runtime role access to the listed application tables and their sequences, and configures the dedicated audit writer. Existing application-owned project objects are transferred to the administrator. Grants and migrations commit together, and rerunning the command reconciles access on an existing database. Register new runtime tables in `database/common/postgresql/grant_site_runtime.sql` when adding site migrations.

Use separate restricted login roles and explicit server-side connection ACLs for the site databases. Revoke inappropriate `PUBLIC CONNECT` privileges and verify cross-site connection denial before exposing the services. Production PHP-FPM pools must set the profile selector and prevent untrusted callers from selecting it.

## Verification after installing

Run the Laravel suite from the project root with `HEJI_SITE_PROFILE` unset and the dedicated testing database configured.

```sh
php artisan test --env=testing
```

GitHub Actions also provisions disposable PostgreSQL databases for the audit and deployment integration tests. These tests exercise migrations, application queries and writes, the audit trigger, and recovery after a failed deployment. Rebuild each profile's cache after updating its credentials, using that profile's settings.
