<?php

require_once dirname(__DIR__).'/vendor/autoload.php';
require_once __DIR__.'/TestCase.php';
require_once __DIR__.'/Feature/DatabaseTestCase.php';

foreach (glob(dirname(__DIR__).'/database/factories/*Factory.php') as $factory) {
    require_once $factory;
}

