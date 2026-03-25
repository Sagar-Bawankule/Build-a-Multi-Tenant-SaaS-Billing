<?php

declare(strict_types=1);

function getPDO(): PDO
{
    static $conn = null;

    if ($conn === null) {
        $dsn = 'mysql:host=127.0.0.1;dbname=billing_saas;charset=utf8mb4';
        $user = 'root';
        $pass = '';

        $conn = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    return $conn;
}
