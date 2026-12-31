<?php
declare(strict_types=1);

namespace App\Command;

use Doctrine\DBAL\Connection;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Process\Process;

/**
 * Erstellt ein gzip-komprimiertes Backup der Produktionsdatenbank per mysqldump.
 *
 * Zugangsdaten werden ueber eine temporäre Defaults-Datei (0600) uebergeben,
 * damit weder Kommandozeile noch Prozessliste das Passwort offenlegen.
 */
#[AsCommand(
    name: 'app:db-backup',
    description: 'Erstellt ein gzip-komprimiertes MySQL/MariaDB-Backup unter var/backups (vor Migrations)',
)]
class BackupDatabaseCommand extends Command
{
    private const DEFAULT_KEEP = 14;

    public function __construct(
        private readonly Connection $connection,
        private readonly string $projectDir,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'keep',
                null,
                InputOption::VALUE_REQUIRED,
                'Anzahl der aufzubewahrenden Backups (aeltere werden geloescht)',
                (string) self::DEFAULT_KEEP,
            )
            ->addOption(
                'output-dir',
                null,
                InputOption::VALUE_REQUIRED,
                'Backup-Verzeichnis (Standard: var/backups, niemals innerhalb von public/)',
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $params = $this->connection->getParams();
        $driver = (string) ($params['driver'] ?? '');
        if (str_contains($driver, 'sqlite')) {
            $io->error(sprintf(
                'Dieser Command unterstuetzt nur MySQL/MariaDB (erforderlich fuer Produktionsbackups), gefunden: %s. '
                . 'Fuer SQLite bitte die Datei direkt kopieren.',
                $driver,
            ));

            return Command::FAILURE;
        }

        $backupDir = (string) ($input->getOption('output-dir') ?: $this->projectDir . '/var/backups');
        if (!str_starts_with($backupDir, '/')) {
            $backupDir = $this->projectDir . '/' . $backupDir;
        }
        if (str_contains($backupDir, '/public/')) {
            $io->error('Backups duerfen nicht im Webroot (public/) abgelegt werden.');

            return Command::FAILURE;
        }
        if (!is_dir($backupDir) && !mkdir($backupDir, 0700, true) && !is_dir($backupDir)) {
            $io->error(sprintf('Backup-Verzeichnis konnte nicht angelegt werden: %s', $backupDir));

            return Command::FAILURE;
        }

        $defaultsFile = tempnam($backupDir, '.my-');
        if ($defaultsFile === false) {
            $io->error('Temporaere Defaults-Datei konnte nicht angelegt werden.');

            return Command::FAILURE;
        }
        chmod($defaultsFile, 0600);

        $host = (string) ($params['host'] ?? '');
        $port = (string) ($params['port'] ?? '3306');
        $user = (string) ($params['user'] ?? '');
        $password = (string) ($params['password'] ?? '');
        $dbname = (string) ($params['dbname'] ?? '');

        if ($host === '' || $user === '' || $dbname === '') {
            $io->error('Datenbank-Zugangsdaten (host, user, dbname) sind unvollstaendig.');

            return Command::FAILURE;
        }

        $written = (bool) file_put_contents(
            $defaultsFile,
            sprintf(
                "[client]\nhost=%s\nport=%s\nuser=%s\npassword=\"%s\"\n",
                $host,
                $port,
                $user,
                str_replace(['\\', '"'], ['\\\\', '\\"'], $password),
            ),
        );
        if (!$written) {
            unlink($defaultsFile);
            $io->error('Defaults-Datei konnte nicht geschrieben werden.');

            return Command::FAILURE;
        }

        $backupName = sprintf('db-%s.sql.gz', (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))->format('Ymd-His'));
        $backupPath = rtrim($backupDir, '/') . '/' . $backupName;

        try {
            $process = new Process([
                'mysqldump',
                '--defaults-extra-file=' . $defaultsFile,
                '--single-transaction',
                '--quick',
                '--routines',
                $dbname,
            ]);
            $process->setTimeout(600);
            $process->run();

            if (!$process->isSuccessful()) {
                $this->logger->error('Datenbankbackup fehlgeschlagen', [
                    'exit_code' => $process->getExitCode(),
                    'stderr' => $process->getErrorOutput(),
                ]);
                $io->error(sprintf(
                    'mysqldump schlug fehl (Exit-Code %d): %s',
                    $process->getExitCode() ?? -1,
                    mb_substr($process->getErrorOutput(), 0, 500),
                ));

                return Command::FAILURE;
            }

            $gzipped = gzencode($process->getOutput(), 9);
            if ($gzipped === false || file_put_contents($backupPath, $gzipped) === false) {
                $io->error(sprintf('Backup konnte nicht geschrieben werden: %s', $backupPath));

                return Command::FAILURE;
            }
            chmod($backupPath, 0600);
        } catch (\Throwable $e) {
            $this->logger->error('Datenbankbackup fehlgeschlagen', ['error' => $e->getMessage()]);
            $io->error('Datenbankbackup fehlgeschlagen: ' . $e->getMessage());

            return Command::FAILURE;
        } finally {
            @unlink($defaultsFile);
        }

        $this->applyRetention($backupDir, max(1, (int) $input->getOption('keep')));

        $io->success(sprintf(
            'Backup erstellt: %s (%.1f KB)',
            $backupPath,
            filesize($backupPath) / 1024,
        ));

        return Command::SUCCESS;
    }

    /**
     * Loescht die aeltesten Backups, bis maximal "keep" uebrig bleiben.
     */
    private function applyRetention(string $backupDir, int $keep): void
    {
        $backups = glob(rtrim($backupDir, '/') . '/db-*.sql.gz') ?: [];
        sort($backups);
        $surplus = count($backups) - $keep;
        for ($i = 0; $i < $surplus; $i++) {
            @unlink($backups[$i]);
        }
    }
}
