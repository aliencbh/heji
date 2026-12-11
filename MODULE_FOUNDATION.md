# Module foundation — Laravel 13

Overlay these files on a clean checkout of aliencbh/heji master. Review the three replaced files: bootstrap/providers.php, routes/web.php, phpunit.xml. Existing starter-kit files remain in place. No business endpoints, credentials, migrations or access grants are introduced. Lowercase module paths are intentional; PHP namespaces must match PSR-4 directory casing. New module factories and seeders are placeholders; no autoload mapping for them is introduced yet. Existing SQLite test defaults are retained; PostgreSQL integration is a later step. Public module directories are for static assets only, never private files or PHP entrypoints.

Validation after overlay (development environment):

```sh
composer dump-autoload
php artisan optimize:clear
php artisan test tests/common/Feature/ModuleFoundationTest.php
```

Run the full existing suite before deployment. No production commands are needed for this step. PHP lint was run locally; Laravel runtime tests were not run because Composer and vendor dependencies were unavailable. No GitHub write was performed. No existing files should be deleted.
