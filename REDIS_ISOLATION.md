# Site Redis configuration guard (Laravel 13)

Install the four PHP files at their relative paths. This patch is based on the current GitHub SiteApplication and SiteApplicationTest files, and preserves the existing PostgreSQL guard and non-profile testing behavior. No .env files or secrets are included. No database migrations, driver changes, Redis ACL changes, or service restarts are required by this patch.

| HEJI_SITE_PROFILE | REDIS_USERNAME  | REDIS_PREFIX     | REDIS_DB | REDIS_CACHE_DB |
| ----------------- | --------------- | ---------------- | -------- | -------------- |
| shop              | heji_shop       | heji_shop:       | 0        | 1              |
| shop.dev          | heji_shop_dev   | heji_shop_dev:   | 2        | 3              |
| stock             | heji_stock      | heji_stock:      | 4        | 5              |
| stock.dev         | heji_stock_dev  | heji_stock_dev:  | 6        | 7              |
| recipe            | heji_recipe     | heji_recipe:     | 8        | 9              |
| recipe.dev        | heji_recipe_dev | heji_recipe_dev: | 10       | 11             |

## Scope and restrictions

The guard runs after configuration loading, before providers load, including for cached configuration. It requires the current local standalone endpoint (127.0.0.1:6379), phpredis, the exact prefix and account for the selected profile, the two assigned database indexes, an empty or null URL, no persistent connection, and no additional named connections, cluster entries or connection/global option overrides. The `cluster` option must retain its existing `redis` value; there is no cluster connection. Default/cache passwords must match each other, have at least 32 bytes, not be blank or contain NUL, and differ from that profile's PostgreSQL password. Retry settings are bounded (0–10 retries, 1–60000 ms backoff with base <= cap, supported algorithm names). Errors have a fixed message without configuration values. Production PHP should also use zend.exception_ignore_args=On and restrict logs and cached configuration access.

This is a configuration check only. It does not open a Redis connection, verify actual server identity, TLS, ACL rules, password entropy, cross-profile password uniqueness or authorization at runtime. A process without HEJI_SITE_PROFILE retains the existing behavior; server configuration must enforce the correct selector. Logical Redis databases and SELECT permissions are not a security boundary. The shared loopback Memurai instance is a local validation setup, not an approved production topology. Separate production and development instances, TLS where applicable, reviewed endpoint/DB policy, availability/resource isolation, persistence, secrets handling and server ACLs must be designed and verified before deployment. Do not enable new Session/Cache/Queue drivers or run real-site migrations yet. In particular KEYS/SCAN/FLUSHDB must remain denied on the shared instance; framework features that need them require a separately reviewed solution.

## Verification

With the selector absent and the existing dedicated testing database available, from the project root run:

```powershell
& { Set-Location -LiteralPath 'E:\360yunpan\backup\hooi\webiste\project\docker\src'; Remove-Item Env:HEJI_SITE_PROFILE -ErrorAction SilentlyContinue; php artisan test --env=testing tests/common/Unit }
```

The new unit tests exercise all profile mappings and guard branches, and updated real-bootstrap subprocess tests use temporary configuration fixtures (including cached configuration), without connecting to live site databases or Redis. Existing unselected testing/default bootstrap behavior is retained. Full Pest, Pint and PHPStan verification is still required in the actual project environment. Never run the general suite with a site selector. If a site uses an older config cache, review/rebuild it before deployment rather than copying caches between sites.
