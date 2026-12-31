<?php
declare(strict_types=1);

namespace App\Tests\Unit\Command;

use App\Command\BackupDatabaseCommand;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\Console\Tester\CommandTester;

class BackupDatabaseCommandTest extends TestCase
{
    private string $tmpDir;

    private string $binDir;

    protected function setUp(): void
    {
        $this->tmpDir = sys_get_temp_dir() . '/db-backup-test-' . uniqid();
        $this->binDir = $this->tmpDir . '/bin';
        mkdir($this->binDir, 0777, true);
        putenv('PATH=' . $this->binDir . ':' . getenv('PATH'));
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->tmpDir));
        putenv('PATH=' . preg_replace('~^' . preg_quote($this->binDir, '~') . ':~', '', getenv('PATH')));
    }

    public function testBackupCreatesGzipFileAndAppliesRetention(): void
    {
        $this->createFakeMysqldump('#!/bin/sh' . "\n" . 'echo "-- fake dump";');

        $backupDir = $this->tmpDir . '/backups';
        mkdir($backupDir);
        file_put_contents($backupDir . '/db-20250101-000000.sql.gz', 'old');
        file_put_contents($backupDir . '/db-20250102-000000.sql.gz', 'older');

        $command = $this->createCommand([
            'driver' => 'pdo_mysql',
            'host' => 'db.example.com',
            'port' => '3306',
            'user' => 'u',
            'password' => 'p"ass',
            'dbname' => 'fewo',
        ]);
        $tester = new CommandTester($command);
        $tester->execute(['--keep' => '2', '--output-dir' => $backupDir]);

        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());
        $this->assertStringContainsString('Backup erstellt', $tester->getDisplay());

        $files = glob($backupDir . '/db-*.sql.gz') ?: [];
        // Retention: 2 alte + 1 neues Backup, keep=2 -> aeltestes geloescht
        $this->assertCount(2, $files);
        $this->assertStringNotContainsString('20250101', implode(' ', $files));
        $newest = $files[count($files) - 1];
        $this->assertStringNotContainsString('2025', basename($newest));
        $content = gzdecode((string) file_get_contents($newest));
        $this->assertSame('-- fake dump' . "\n", $content);
        // Kein Defaults-File (Passwort) bleibt zurueck
        $this->assertSame([], glob($backupDir . '/.my-*') ?: []);
    }

    public function testFailsForSqliteDriver(): void
    {
        $command = $this->createCommand(['driver' => 'pdo_sqlite']);
        $tester = new CommandTester($command);
        $tester->execute([]);

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('unterstuetzt nur MySQL/MariaDB', $tester->getDisplay());
    }

    public function testFailsWhenMysqldumpErrors(): void
    {
        $this->createFakeMysqldump('#!/bin/sh' . "\n" . 'echo "boom" >&2; exit 1;');

        $command = $this->createCommand([
            'driver' => 'pdo_mysql',
            'host' => 'db.example.com',
            'user' => 'u',
            'password' => 'p',
            'dbname' => 'fewo',
        ]);
        $tester = new CommandTester($command);
        $tester->execute([]);

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('mysqldump schlug fehl', $tester->getDisplay());
    }

    public function testFailsForPublicOutputDir(): void
    {
        $this->createFakeMysqldump('#!/bin/sh' . "\n" . 'echo x;');

        $command = $this->createCommand(['driver' => 'pdo_mysql']);
        $tester = new CommandTester($command);
        $tester->execute(['--output-dir' => $this->tmpDir . '/public/backups']);

        $this->assertSame(1, $tester->getStatusCode());
        $this->assertStringContainsString('nicht im Webroot', $tester->getDisplay());
    }

    private function createCommand(array $params): BackupDatabaseCommand
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('getParams')->willReturn($params);

        return new BackupDatabaseCommand($connection, $this->tmpDir, new NullLogger());
    }

    private function createFakeMysqldump(string $script): void
    {
        file_put_contents($this->binDir . '/mysqldump', $script);
        chmod($this->binDir . '/mysqldump', 0777);
    }
}
