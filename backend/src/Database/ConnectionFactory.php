<?php

declare(strict_types=1);

namespace App\Database;

use App\Config\DatabaseSettings;
use PDO;
use PDOException;

final class ConnectionFactory
{
    private const CONNECT_TIMEOUT_SECONDS = 5;

    /** @throws PDOException when the server is unreachable or rejects the credentials */
    public static function create(DatabaseSettings $settings): PDO
    {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $settings->host, $settings->port, $settings->name);

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            // Real server-side prepared statements: values never become SQL text, and types survive the round trip.
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => self::CONNECT_TIMEOUT_SECONDS,
            // rowCount() then means "matched" rows, so an UPDATE that sets the same values still counts as a hit.
            PDO::MYSQL_ATTR_FOUND_ROWS => true,
            // Every DATETIME is UTC: PHP converts at the edges (App\Support\Time), the session never does.
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci, time_zone = '+00:00'",
        ];
        if ($settings->sslCa !== null) {
            $options[PDO::MYSQL_ATTR_SSL_CA] = $settings->sslCa;
        }

        return new PDO($dsn, $settings->user, $settings->password, $options);
    }
}
