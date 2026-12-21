<?php

declare(strict_types=1);

$packagePath = dirname(__DIR__);
$vendorPath = "{$packagePath}/vendor";
if (realpath($vendorPath) === false) {
    die('Please install via Composer before running tests.');
}

putenv('PACKAGE_PATH=' . $packagePath);

if (!defined('PHPUNIT_COMPOSER_INSTALL')) {
    define('PHPUNIT_COMPOSER_INSTALL', "{$vendorPath}/autoload.php");
}

require_once "{$vendorPath}/autoload.php";

unset($packagePath, $vendorPath);
