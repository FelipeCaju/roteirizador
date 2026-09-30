<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';

function routerDb(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', ROUTER_DB_HOST, ROUTER_DB_NAME);
    $pdo = new PDO($dsn, ROUTER_DB_USER, ROUTER_DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
    ]);
    $pdo->exec("SET time_zone = '-03:00'");
    return $pdo;
}
