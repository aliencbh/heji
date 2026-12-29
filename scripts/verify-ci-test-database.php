<?php

declare(strict_types=1);
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$port = getenv('HEJI_CI_TEST_DB_PORT');
$c = config('database.connections.pgsql');
if (getenv('GITHUB_ACTIONS') !== 'true' || $port === false || ! ctype_digit($port)
    || ! app()->environment('testing') || config('database.default') !== 'pgsql'
    || ! is_array($c) || ($c['host'] ?? null) !== '127.0.0.1'
    || (string) ($c['port'] ?? '') !== $port
    || ($c['database'] ?? null) !== 'heji_testing' || ($c['username'] ?? null) !== 'heji_testing'
    || empty($c['password']) || ! empty($c['url'])) {
    throw new RuntimeException('CI database isolation verification failed.');
}

$expected = [
    'APP_ENV' => 'testing',
    'DB_CONNECTION' => 'pgsql',
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => $port,
    'DB_DATABASE' => 'heji_testing',
    'DB_USERNAME' => 'heji_testing',
    'DB_PASSWORD' => $c['password'],
    'DB_URL' => '',
];

$xml = simplexml_load_file(__DIR__.'/../phpunit.xml');
if ($xml === false) {
    throw new RuntimeException('Cannot read PHPUnit configuration.');
}

$entries = $xml->xpath('/phpunit/php/env | /phpunit/php/server');
if ($entries === false) {
    throw new RuntimeException('Cannot inspect PHPUnit configuration.');
}

foreach ($entries as $entry) {
    $name = (string) $entry['name'];
    if (isset($expected[$name]) && (string) $entry['force'] === 'true'
        && (string) $entry['value'] !== $expected[$name]) {
        throw new RuntimeException('Unsafe PHPUnit database override.');
    }
}

$db = DB::connection('pgsql');
$identity = $db->selectOne('select current_database() as db, current_user as usr');
if ($identity->db !== 'heji_testing' || $identity->usr !== 'heji_testing') {
    throw new RuntimeException('Unexpected CI database identity.');
}

$markers = $db->select("select datname, shobj_description(oid, 'pg_database') as marker from pg_database where datname in ('heji_shop_dev', 'heji_stock_dev')");
$actual = [];
foreach ($markers as $row) {
    $actual[$row->datname] = $row->marker;
}

if (($actual['heji_shop_dev'] ?? null) !== 'Disposable Heji audit permission test database'
    || ($actual['heji_stock_dev'] ?? null) !== 'Disposable Heji site deployment test database') {
    throw new RuntimeException('Missing disposable database markers.');
}

echo "Isolated CI database configuration verified.\n";
