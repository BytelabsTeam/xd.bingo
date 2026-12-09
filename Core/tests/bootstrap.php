<?php

declare(strict_types=1);

ini_set('memory_limit', '512M');

$basePath = dirname(__DIR__);
$envFile = $basePath.'/.env';
$envTesting = $basePath.'/.env.testing';

if (! is_readable($envFile) && is_readable($envTesting)) {
    copy($envTesting, $envFile);
}

require $basePath.'/vendor/autoload.php';
