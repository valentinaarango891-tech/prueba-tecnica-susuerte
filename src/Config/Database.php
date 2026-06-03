<?php

declare(strict_types=1);

namespace Susuerte\Config;

use PDO;
use PDOException;

/**
 * Singleton de conexion PDO a MySQL.
 *
 * Decisiones de seguridad y robustez:
 *
 *  - ATTR_ERRMODE = EXCEPTION: cualquier fallo lanza PDOException, evitando el
 *    antipatron de revisar codigos de retorno manualmente.
 *  - ATTR_DEFAULT_FETCH_MODE = FETCH_ASSOC: filas como arrays asociativos.
 *  - ATTR_EMULATE_PREPARES = false: usa prepared statements REALES del lado
 *    del servidor. Esto cierra completamente la superficie de SQL injection
 *    y respeta los tipos nativos (INT/DECIMAL no llegan como string).
 *  - charset=utf8mb4 en DSN: evita el bug clasico de truncamiento UTF-8.
 *
 * Singleton porque mantener una sola conexion por request es lo correcto
 * para PHP-FPM (cada request es un proceso aislado de corta vida).
 */
final class Database
{
    private static ?PDO $instance = null;

    /** Constructor privado: forzar uso de getConnection(). */
    private function __construct() {}

    public static function getConnection(): PDO
    {
        if (self::$instance !== null) {
            return self::$instance;
        }

        $host    = Env::get('DB_HOST', '127.0.0.1');
        $port    = Env::get('DB_PORT', '3306');
        $dbname  = Env::get('DB_NAME', 'susuerte');
        $user    = Env::get('DB_USER', 'root');
        $pass    = Env::get('DB_PASSWORD', '');

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $host,
            $port,
            $dbname,
        );

        try {
            self::$instance = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_STRINGIFY_FETCHES  => false,
            ]);
        } catch (PDOException $e) {
            // Re-lanzamos sin exponer detalles de conexion al cliente HTTP.
            // El handler central de errores lo capturara como 500.
            throw new \RuntimeException('No se pudo establecer conexion a la base de datos.', 0, $e);
        }

        return self::$instance;
    }

    /** Solo para tests: permite resetear el singleton entre suites. */
    public static function reset(): void
    {
        self::$instance = null;
    }
}
