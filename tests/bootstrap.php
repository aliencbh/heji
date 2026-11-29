<?php

require_once dirname(__DIR__).'/vendor/autoload.php';
require_once __DIR__.'/TestCase.php';
require_once __DIR__.'/Feature/DatabaseTestCase.php';

foreach (glob(dirname(__DIR__).'/database/factories/*Factory.php') as $factory) {
    require_once $factory;
}


register_shutdown_function(static function (): void { $error = error_get_last(); if ($error && in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) fwrite(STDERR, json_encode($error, JSON_UNESCAPED_UNICODE).PHP_EOL); });
