<?php

declare(strict_types=1);

namespace App;

use DateTimeImmutable;
use PDO;
use PDOException;
use RuntimeException;

final class Database
{
    private const DEFAULT_MYSQL_HOST = '127.0.0.1';
    private const DEFAULT_MYSQL_PORT = 3306;
    private const DEFAULT_MYSQL_DATABASE = 'sak_cert_distributor';
    private const DEFAULT_MYSQL_USER = 'root';

    /** @var list<string> */
    private const SQLITE_SCHEMA_STATEMENTS = [
        'CREATE TABLE IF NOT EXISTS recipients (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            student_id TEXT NOT NULL,
            full_name TEXT NOT NULL,
            email TEXT NOT NULL UNIQUE,
            award_title TEXT NOT NULL,
            event_date TEXT NOT NULL,
            certificate_code TEXT NOT NULL UNIQUE,
            pdf_path TEXT NULL DEFAULT NULL,
            status TEXT NOT NULL DEFAULT \'pending\' CHECK (status IN (\'pending\', \'sent\', \'claimed\', \'revoked\')),
            claimed_at TEXT NULL DEFAULT NULL,
            emailed_at TEXT NULL DEFAULT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )',
        'CREATE INDEX IF NOT EXISTS idx_recipients_status ON recipients (status)',
        'CREATE INDEX IF NOT EXISTS idx_recipients_student_id ON recipients (student_id)',
        'CREATE INDEX IF NOT EXISTS idx_recipients_created_at ON recipients (created_at)',
        'CREATE TABLE IF NOT EXISTS otp_verifications (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            email TEXT NOT NULL,
            otp_hash TEXT NOT NULL,
            attempts INTEGER NOT NULL DEFAULT 0,
            expires_at TEXT NOT NULL,
            used_at TEXT NULL DEFAULT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )',
        'CREATE INDEX IF NOT EXISTS idx_otp_email_created_at ON otp_verifications (email, created_at)',
        'CREATE INDEX IF NOT EXISTS idx_otp_email_expires_at ON otp_verifications (email, expires_at)',
        'CREATE TABLE IF NOT EXISTS audit_logs (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            recipient_id INTEGER NULL DEFAULT NULL,
            action TEXT NOT NULL,
            details TEXT NULL,
            ip_address TEXT NULL DEFAULT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (recipient_id) REFERENCES recipients (id) ON DELETE SET NULL ON UPDATE CASCADE
        )',
        'CREATE INDEX IF NOT EXISTS idx_audit_logs_recipient_id ON audit_logs (recipient_id)',
        'CREATE INDEX IF NOT EXISTS idx_audit_logs_action_created_at ON audit_logs (action, created_at)',
    ];

    private static ?PDO $connection = null;

    private function __construct()
    {
    }

    public static function getConnection(?Config $config = null): PDO
    {
        if (self::$connection !== null) {
            return self::$connection;
        }

        $cfg = $config ?? Config::load();
        $driver = strtolower($cfg->getString('DB_DRIVER', 'mysql'));

        $pdo = match ($driver) {
            'mysql', 'mariadb' => self::connectMysql($cfg),
            'sqlite' => self::connectSqlite($cfg),
            default => throw new RuntimeException(sprintf(
                'Unsupported DB_DRIVER "%s". Expected "mysql" or "sqlite".',
                $driver
            )),
        };

        self::$connection = $pdo;

        return $pdo;
    }

    /**
     * Resolves MySQL connection parameters with support for MYSQL_URL,
     * DATABASE_URL (mysql:// / mariadb://), Railway MYSQL* env variables,
     * and standard DB_* settings.
     *
     * @return array{
     *     dsn: string,
     *     host: string,
     *     port: int,
     *     dbname: string,
     *     username: string,
     *     password: string
     * }
     */
    public static function resolveMysqlConfig(Config $config): array
    {
        $mysqlUrl = $config->getString('MYSQL_URL', '');
        if ($mysqlUrl !== '') {
            return self::parseMysqlUrl($mysqlUrl, $config, 'MYSQL_URL');
        }

        $explicitHost = $config->getString('DB_HOST', '');
        if ($explicitHost !== '') {
            return self::buildMysqlConfig(
                $explicitHost,
                self::normalizePort($config->getInt('DB_PORT', self::DEFAULT_MYSQL_PORT)),
                $config->getString('DB_NAME', self::DEFAULT_MYSQL_DATABASE),
                $config->getString('DB_USER', self::DEFAULT_MYSQL_USER),
                $config->getString('DB_PASS', '')
            );
        }

        $databaseUrl = $config->getString('DATABASE_URL', '');
        if ($databaseUrl !== '' && self::isMysqlSchemeUrl($databaseUrl)) {
            return self::parseMysqlUrl($databaseUrl, $config, 'DATABASE_URL');
        }

        $railwayHost = $config->getString('MYSQLHOST', '');
        if ($railwayHost !== '') {
            return self::buildMysqlConfig(
                $railwayHost,
                self::normalizePort($config->getInt('MYSQLPORT', self::DEFAULT_MYSQL_PORT)),
                $config->getString('MYSQLDATABASE', $config->getString('DB_NAME', self::DEFAULT_MYSQL_DATABASE)),
                $config->getString('MYSQLUSER', $config->getString('DB_USER', self::DEFAULT_MYSQL_USER)),
                $config->getString('MYSQLPASSWORD', $config->getString('DB_PASS', ''))
            );
        }

        return self::buildMysqlConfig(
            self::DEFAULT_MYSQL_HOST,
            self::normalizePort($config->getInt('DB_PORT', self::DEFAULT_MYSQL_PORT)),
            $config->getString('DB_NAME', self::DEFAULT_MYSQL_DATABASE),
            $config->getString('DB_USER', self::DEFAULT_MYSQL_USER),
            $config->getString('DB_PASS', '')
        );
    }

    public static function setConnection(?PDO $pdo): void
    {
        self::$connection = $pdo;
    }

    public static function reset(): void
    {
        self::$connection = null;
    }

    public static function logAudit(
        PDO $pdo,
        ?int $recipientId,
        string $action,
        string $details,
        ?string $ipAddress = null,
    ): void {
        $cleanAction = Validator::sanitizeText($action, 100);
        if ($cleanAction === '') {
            $cleanAction = 'unknown_action';
        }

        $cleanDetails = trim($details);
        $cleanIp = $ipAddress !== null ? Validator::sanitizeText($ipAddress, 45) : null;
        if ($cleanIp === '') {
            $cleanIp = null;
        }

        $createdAt = (new DateTimeImmutable())->format('Y-m-d H:i:s');

        $statement = $pdo->prepare(
            'INSERT INTO audit_logs (recipient_id, action, details, ip_address, created_at)
             VALUES (:recipient_id, :action, :details, :ip_address, :created_at)'
        );

        if ($recipientId === null) {
            $statement->bindValue(':recipient_id', null, PDO::PARAM_NULL);
        } else {
            $statement->bindValue(':recipient_id', $recipientId, PDO::PARAM_INT);
        }

        $statement->bindValue(':action', $cleanAction, PDO::PARAM_STR);
        $statement->bindValue(':details', $cleanDetails, PDO::PARAM_STR);

        if ($cleanIp === null) {
            $statement->bindValue(':ip_address', null, PDO::PARAM_NULL);
        } else {
            $statement->bindValue(':ip_address', $cleanIp, PDO::PARAM_STR);
        }

        $statement->bindValue(':created_at', $createdAt, PDO::PARAM_STR);
        $statement->execute();
    }

    private static function connectMysql(Config $config): PDO
    {
        $resolved = self::resolveMysqlConfig($config);

        try {
            return new PDO($resolved['dsn'], $resolved['username'], $resolved['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $exception) {
            error_log(sprintf(
                '[Database] MySQL connection failed for %s@%s:%d/%s: %s',
                $resolved['username'],
                $resolved['host'],
                $resolved['port'],
                $resolved['dbname'],
                $exception->getMessage()
            ));

            throw new RuntimeException(
                'Database connection failed. Please verify the database configuration.',
                0,
                $exception
            );
        }
    }

    private static function connectSqlite(Config $config): PDO
    {
        $sqlitePath = self::resolveSqlitePath($config);

        if ($sqlitePath !== ':memory:') {
            $directory = dirname($sqlitePath);
            if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
                throw new RuntimeException(sprintf(
                    'Unable to create SQLite storage directory: %s',
                    $directory
                ));
            }
        }

        try {
            $pdo = new PDO('sqlite:' . $sqlitePath, null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);

            $pdo->exec('PRAGMA foreign_keys = ON;');
            if ($sqlitePath !== ':memory:') {
                $pdo->exec('PRAGMA journal_mode = WAL;');
                $pdo->exec('PRAGMA busy_timeout = 5000;');
            }

            self::initializeSqliteSchema($pdo);

            return $pdo;
        } catch (PDOException $exception) {
            error_log(sprintf(
                '[Database] SQLite connection failed for %s: %s',
                $sqlitePath,
                $exception->getMessage()
            ));

            throw new RuntimeException(
                'SQLite database initialization failed. Please verify storage directory permissions.',
                0,
                $exception
            );
        }
    }

    private static function initializeSqliteSchema(PDO $pdo): void
    {
        foreach (self::SQLITE_SCHEMA_STATEMENTS as $statement) {
            $pdo->exec($statement);
        }
    }

    private static function resolveSqlitePath(Config $config): string
    {
        $configured = $config->getString('DB_SQLITE_PATH', '');
        if ($configured === '') {
            return $config->rootDir() . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'database.sqlite';
        }

        if ($configured === ':memory:' || self::isAbsolutePath($configured)) {
            return $configured;
        }

        $relative = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($configured, '/\\'));

        return $config->rootDir() . DIRECTORY_SEPARATOR . $relative;
    }

    /**
     * @return array{
     *     dsn: string,
     *     host: string,
     *     port: int,
     *     dbname: string,
     *     username: string,
     *     password: string
     * }
     */
    private static function parseMysqlUrl(string $url, Config $config, string $envKey): array
    {
        $parts = parse_url($url);
        if (!is_array($parts)) {
            throw new RuntimeException(sprintf('Invalid %s connection URL format.', $envKey));
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if ($scheme !== 'mysql' && $scheme !== 'mariadb') {
            throw new RuntimeException(sprintf(
                'Invalid %s scheme "%s". Expected mysql:// or mariadb://.',
                $envKey,
                $scheme
            ));
        }

        $host = isset($parts['host']) ? trim((string) $parts['host']) : '';
        if ($host === '') {
            throw new RuntimeException(sprintf('Invalid %s connection URL: missing host.', $envKey));
        }

        $port = isset($parts['port']) ? self::normalizePort((int) $parts['port']) : self::DEFAULT_MYSQL_PORT;

        $rawPath = isset($parts['path']) ? ltrim((string) $parts['path'], '/') : '';
        $dbName = $rawPath !== ''
            ? rawurldecode($rawPath)
            : $config->getString('DB_NAME', self::DEFAULT_MYSQL_DATABASE);

        $username = isset($parts['user'])
            ? rawurldecode((string) $parts['user'])
            : $config->getString('DB_USER', self::DEFAULT_MYSQL_USER);

        $password = isset($parts['pass'])
            ? rawurldecode((string) $parts['pass'])
            : '';

        return self::buildMysqlConfig($host, $port, $dbName, $username, $password);
    }

    /**
     * @return array{
     *     dsn: string,
     *     host: string,
     *     port: int,
     *     dbname: string,
     *     username: string,
     *     password: string
     * }
     */
    private static function buildMysqlConfig(
        string $host,
        int $port,
        string $dbName,
        string $username,
        string $password,
    ): array {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',
            $host,
            $port,
            $dbName
        );

        return [
            'dsn' => $dsn,
            'host' => $host,
            'port' => $port,
            'dbname' => $dbName,
            'username' => $username,
            'password' => $password,
        ];
    }

    private static function isMysqlSchemeUrl(string $url): bool
    {
        return preg_match('/^(?:mysql|mariadb):\/\//i', trim($url)) === 1;
    }

    private static function normalizePort(int $port): int
    {
        return ($port >= 1 && $port <= 65535) ? $port : self::DEFAULT_MYSQL_PORT;
    }

    private static function isAbsolutePath(string $path): bool
    {
        if ($path === '') {
            return false;
        }

        if ($path[0] === '/' || $path[0] === '\\') {
            return true;
        }

        return preg_match('/^[A-Za-z]:[\/\\\\]/', $path) === 1;
    }
}
