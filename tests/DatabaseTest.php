<?php

declare(strict_types=1);

namespace Tests;

use App\Config;
use App\Database;
use App\OtpService;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class DatabaseTest extends TestCase
{
    /** @var list<string> */
    private array $tempPaths = [];

    protected function tearDown(): void
    {
        Database::reset();
        Config::reset();

        foreach ($this->tempPaths as $path) {
            foreach ([$path, $path . '-wal', $path . '-shm'] as $candidate) {
                if (is_file($candidate)) {
                    @unlink($candidate);
                }
            }
            $dir = dirname($path);
            if (is_dir($dir) && str_contains($dir, 'sak_db_test_')) {
                @rmdir($dir);
            }
        }
        $this->tempPaths = [];

        parent::tearDown();
    }

    public function testResolveMysqlConfigParsesMysqlUrlWithEncodedCredentials(): void
    {
        $config = Config::fromArray([
            'MYSQL_URL' => 'mysql://sak_user%40app:P%40ss%23word%21@mysql.railway.internal:3307/sak_prod',
            'DB_HOST' => 'ignored.example.com',
        ], dirname(__DIR__));

        $resolved = Database::resolveMysqlConfig($config);

        self::assertSame('mysql.railway.internal', $resolved['host']);
        self::assertSame(3307, $resolved['port']);
        self::assertSame('sak_prod', $resolved['dbname']);
        self::assertSame('sak_user@app', $resolved['username']);
        self::assertSame('P@ss#word!', $resolved['password']);
        self::assertSame(
            'mysql:host=mysql.railway.internal;port=3307;dbname=sak_prod;charset=utf8mb4',
            $resolved['dsn']
        );
    }

    public function testResolveMysqlConfigSupportsDatabaseUrlMariadbAndIgnoresPostgres(): void
    {
        $mariadbConfig = Config::fromArray([
            'DATABASE_URL' => 'mariadb://registrar:secret123@db.cloud.local/certs_db',
        ], dirname(__DIR__));

        $resolved = Database::resolveMysqlConfig($mariadbConfig);
        self::assertSame('db.cloud.local', $resolved['host']);
        self::assertSame(3306, $resolved['port']);
        self::assertSame('certs_db', $resolved['dbname']);
        self::assertSame('registrar', $resolved['username']);
        self::assertSame('secret123', $resolved['password']);

        // Non-MySQL DATABASE_URL should be ignored so Railway MYSQL* fallback kicks in
        $postgresIgnored = Config::fromArray([
            'DATABASE_URL' => 'postgres://pguser:pgpass@pg.internal:5432/pgdb',
            'MYSQLHOST' => 'railway.mysql.internal',
            'MYSQLPORT' => '3308',
            'MYSQLDATABASE' => 'railway_certs',
            'MYSQLUSER' => 'rail_user',
            'MYSQLPASSWORD' => 'rail_pass',
        ], dirname(__DIR__));

        $fallback = Database::resolveMysqlConfig($postgresIgnored);
        self::assertSame('railway.mysql.internal', $fallback['host']);
        self::assertSame(3308, $fallback['port']);
        self::assertSame('railway_certs', $fallback['dbname']);
        self::assertSame('rail_user', $fallback['username']);
        self::assertSame('rail_pass', $fallback['password']);
    }

    public function testResolveMysqlConfigRespectsExplicitDbHostPrecedenceAndDefaults(): void
    {
        $explicitConfig = Config::fromArray([
            'DB_HOST' => '10.0.0.5',
            'DB_PORT' => '3309',
            'DB_NAME' => 'custom_db',
            'DB_USER' => 'custom_user',
            'DB_PASS' => 'custom_pass',
            'DATABASE_URL' => 'mysql://other:other@other.host:3306/other_db',
            'MYSQLHOST' => 'railway.ignored',
        ], dirname(__DIR__));

        $explicit = Database::resolveMysqlConfig($explicitConfig);
        self::assertSame('10.0.0.5', $explicit['host']);
        self::assertSame(3309, $explicit['port']);
        self::assertSame('custom_db', $explicit['dbname']);
        self::assertSame('custom_user', $explicit['username']);
        self::assertSame('custom_pass', $explicit['password']);

        $defaultConfig = Config::fromArray([], dirname(__DIR__));
        $defaults = Database::resolveMysqlConfig($defaultConfig);
        self::assertSame('127.0.0.1', $defaults['host']);
        self::assertSame(3306, $defaults['port']);
        self::assertSame('sak_cert_distributor', $defaults['dbname']);
        self::assertSame('root', $defaults['username']);
        self::assertSame('', $defaults['password']);
    }

    public function testResolveMysqlConfigRejectsInvalidMysqlUrlWithoutLeakingSecret(): void
    {
        $secret = 'TopSecretPass!999';
        $config = Config::fromArray([
            'MYSQL_URL' => 'https://user:' . $secret . '@example.com/db',
        ], dirname(__DIR__));

        try {
            Database::resolveMysqlConfig($config);
            self::fail('Expected RuntimeException for invalid MYSQL_URL scheme.');
        } catch (RuntimeException $e) {
            self::assertStringContainsString('MYSQL_URL', $e->getMessage());
            self::assertStringNotContainsString($secret, $e->getMessage());
        }
    }

    public function testUnsupportedDbDriverThrowsRuntimeException(): void
    {
        $config = Config::fromArray([
            'DB_DRIVER' => 'oracle',
        ], dirname(__DIR__));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unsupported DB_DRIVER');
        Database::getConnection($config);
    }

    public function testSqliteInMemoryAutoInitializesSchemaConstraintsAndForeignKeys(): void
    {
        $config = Config::fromArray([
            'DB_DRIVER' => 'sqlite',
            'DB_SQLITE_PATH' => ':memory:',
        ], dirname(__DIR__));

        $pdo = Database::getConnection($config);

        // Verify foreign_keys pragma is enabled
        self::assertSame(1, (int) $pdo->query('PRAGMA foreign_keys')->fetchColumn());

        // Verify all 3 tables exist
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name")
            ->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame(['audit_logs', 'otp_verifications', 'recipients'], $tables);

        // Verify all 7 named indexes exist
        $indexes = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'index' AND name LIKE 'idx_%' ORDER BY name")
            ->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame([
            'idx_audit_logs_action_created_at',
            'idx_audit_logs_recipient_id',
            'idx_otp_email_created_at',
            'idx_otp_email_expires_at',
            'idx_recipients_created_at',
            'idx_recipients_status',
            'idx_recipients_student_id',
        ], $indexes);

        // Insert recipient, log audit, and verify OTP roundtrip
        $insert = $pdo->prepare(
            'INSERT INTO recipients (student_id, full_name, email, award_title, event_date, certificate_code, status)
             VALUES (:sid, :name, :email, :award, :date, :code, :status)'
        );
        $insert->execute([
            ':sid' => '2026-0001',
            ':name' => 'Ma. Peñalosa Niño',
            ':email' => 'ma.penalosa@sak.edu.ph',
            ':award' => 'Academic Excellence',
            ':date' => '2026-12-10',
            ':code' => 'SAK-2026-SQLITE01',
            ':status' => 'pending',
        ]);
        $recipientId = (int) $pdo->lastInsertId();

        Database::logAudit($pdo, $recipientId, 'sqlite_test', 'Verified SQLite schema', '127.0.0.1');

        $otpService = new OtpService($pdo, $config);
        $issued = $otpService->issueOtp('ma.penalosa@sak.edu.ph');
        $verified = $otpService->verifyOtp('ma.penalosa@sak.edu.ph', $issued['otp']);
        self::assertTrue($verified['valid']);

        // Verify status CHECK constraint rejects invalid status
        try {
            $insert->execute([
                ':sid' => '2026-0002',
                ':name' => 'Bad Status',
                ':email' => 'bad.status@sak.edu.ph',
                ':award' => 'Award',
                ':date' => '2026-12-10',
                ':code' => 'SAK-2026-BADSTAT1',
                ':status' => 'invalid_status',
            ]);
            self::fail('Expected PDOException for invalid status CHECK constraint.');
        } catch (PDOException) {
            $this->addToAssertionCount(1);
        }

        // Verify ON DELETE SET NULL foreign key on audit_logs
        $del = $pdo->prepare('DELETE FROM recipients WHERE id = :id');
        $del->execute([':id' => $recipientId]);

        $auditRow = $pdo->query("SELECT recipient_id, action FROM audit_logs WHERE action = 'sqlite_test' LIMIT 1")->fetch();
        self::assertIsArray($auditRow);
        self::assertNull($auditRow['recipient_id']);
    }

    public function testSqliteFileModeCreatesDirectoryEnablesWalAndPersists(): void
    {
        $tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'sak_db_test_' . bin2hex(random_bytes(4));
        $dbFile = $tempDir . DIRECTORY_SEPARATOR . 'portal.sqlite';
        $this->tempPaths[] = $dbFile;

        $config = Config::fromArray([
            'DB_DRIVER' => 'sqlite',
            'DB_SQLITE_PATH' => $dbFile,
        ], dirname(__DIR__));

        $pdo = Database::getConnection($config);
        self::assertFileExists($dbFile);
        self::assertSame('wal', strtolower((string) $pdo->query('PRAGMA journal_mode')->fetchColumn()));

        Database::logAudit($pdo, null, 'persist_check', 'WAL mode persistence test', '127.0.0.1');

        // Reconnect from scratch and verify persisted row
        Database::reset();
        $pdo2 = Database::getConnection($config);
        $count = (int) $pdo2->query("SELECT COUNT(*) FROM audit_logs WHERE action = 'persist_check'")->fetchColumn();
        self::assertSame(1, $count);
    }
}
