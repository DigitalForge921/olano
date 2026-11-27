<?php
declare(strict_types=1);

date_default_timezone_set('Africa/Porto-Novo');

function olanoDatabase(): PDO
{
    $host = '127.0.0.1';
    $database = 'olano';
    $username = 'root';
    $password = '';
    $dsn = "mysql:host={$host};dbname={$database};charset=utf8mb4";
    return new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
}
