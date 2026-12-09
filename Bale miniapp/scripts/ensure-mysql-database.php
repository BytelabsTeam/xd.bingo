<?php

declare(strict_types=1);

$envPath = dirname(__DIR__).'/.env';
if (! is_file($envPath)) {
    fwrite(STDERR, "Missing .env\n");
    exit(1);
}

$vars = [];
foreach (file($envPath, FILE_IGNORE_NEW_LINES) as $line) {
    $line = trim($line);
    if ($line === '' || str_starts_with($line, '#')) {
        continue;
    }
    if (! str_contains($line, '=')) {
        continue;
    }
    [$key, $value] = explode('=', $line, 2);
    $vars[trim($key)] = trim($value, " \t\"'");
}

$host = $vars['DB_HOST'] ?? '127.0.0.1';
$port = $vars['DB_PORT'] ?? '3306';
$database = $vars['DB_DATABASE'] ?? 'anon_bale_platform';
$username = $vars['DB_USERNAME'] ?? 'admin';
$password = $vars['DB_PASSWORD'] ?? '';

$pdo = new PDO(
    sprintf('mysql:host=%s;port=%s', $host, $port),
    $username,
    $password,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
);

$quoted = str_replace('`', '``', $database);
$pdo->exec("CREATE DATABASE IF NOT EXISTS `{$quoted}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

echo "MySQL database `{$database}` is ready on {$host}:{$port}.\n";
