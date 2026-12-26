# Site environment profiles (Laravel 13)

This patch selects one of the six existing environment files using the trusted process environment variable `HEJI_SITE_PROFILE`. It does not infer a profile from HTTP Host, URL, headers, cookies, or request body. No secret files are included or changed.

| Process selector | File            | APP_ENV    | APP_DEBUG |
| ---------------- | --------------- | ---------- | --------- |
| shop             | .env.shop       | production | false     |
| shop.dev         | .env.shop.dev   | local      | true      |
| stock            | .env.stock      | production | false     |
| stock.dev        | .env.stock.dev  | local      | true      |
| recipe           | .env.recipe     | production | false     |
| recipe.dev       | .env.recipe.dev | local      | true      |

With the selector absent, Laravel retains native `.env` and `.env.testing` behavior. Missing/unreadable selected files, invalid profiles, conflicting `--env`, unexpected suffixes, and mismatched environment/debug/cache markers stop bootstrap. Set `HEJI_SITE_PROFILE` in the operating system process, not in a dotenv file. For selected profiles, Laravel config, routes, events, services and packages use fixed profile-specific paths in `bootstrap/cache`, e.g. `shop.dev-config.php`. Clear/rebuild caches after environment file edits. Do not share caches across deployments or copy cache files between profiles.

## Local verification (after installing this patch)

From the project root in PowerShell, with `HEJI_SITE_PROFILE` absent, run:

```powershell
Remove-Item Env:HEJI_SITE_PROFILE -ErrorAction SilentlyContinue
php artisan test --env=testing
```

The new tests use temporary fixtures and isolated PHP processes; no real site dotenv files or databases are touched by the new tests. Existing integration tests still use the dedicated `heji_testing` database.

For later manual validation of a selected profile (not required until after tests pass):

```powershell
$env:HEJI_SITE_PROFILE = 'shop.dev'
try {
    php artisan tinker --execute="dump(app()->environmentFile(), config('heji.profile'), config('app.env'), config('app.debug'));"
} finally {
    Remove-Item Env:HEJI_SITE_PROFILE -ErrorAction SilentlyContinue
}
```

Expected: `.env.shop.dev`, `shop.dev`, `local`, `true`. Do not run site migrations merely to verify selection. Existing files must use the APP_ENV and APP_DEBUG values shown above.

## Deployment boundary

This is the environment selection layer only. Configure separate trusted PHP-FPM process pools (or separately deployed application instances) with `env[HEJI_SITE_PROFILE]` for each site/environment later. The web server must never derive the selector from a request. Until then, do not deploy the shared default public entry as a production site. Frontend/backend domain routing, per-site migration filtering, DB roles/credentials, Redis/session isolation, shared storage/maintenance/logs, queue workers, scheduler, public assets, and operational checks remain separate tasks. Environment file contents and OS environment variables are trusted deployment inputs; this patch does not verify that their database or Redis settings are unique. A selected profile cannot be combined with `--env`, including `--env=testing`. Keep the selector absent for the test suite. Do not run real-site migrations until the migration isolation layer is completed.
