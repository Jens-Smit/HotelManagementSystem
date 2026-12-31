<?php
declare(strict_types=1);

namespace App\Tests\Unit\Deployment;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Yaml\Yaml;

/**
 * Prueft die Deployment- und Wartungsworkflows gegen die verbindlichen
 * IONOS-/Sicherheitsvorgaben: Repository Secrets ohne GitHub Environments,
 * Host-Key-Verifikation, CI-Gate, Geheimnisschutz, Persistenz, PHP-CLI.
 */
class DeploymentConfigurationTest extends TestCase
{
    private static function load(string $file): array
    {
        $path = dirname(__DIR__, 3) . '/.github/workflows/' . $file;

        self::assertFileExists($path);

        return Yaml::parseFile($path);
    }

    private static function trigger(array $workflow): array
    {
        return $workflow['true']['on'] ?? $workflow['on'] ?? [];
    }

    public function testCiWorkflowRunsTestsAndSecurityAuditWithoutLegacyDeploy(): void
    {
        $ci = self::load('tests.yml');

        $this->assertSame('Symfony Tests', $ci['name']);
        $this->assertArrayHasKey('tests', $ci['jobs']);
        $this->assertArrayNotHasKey('deploy', $ci['jobs'], 'Deployment muss in deploy.yml liegen.');
        $run = $this->allRunSteps($ci['jobs']['tests']);
        $this->assertStringContainsString('composer validate', $run);
        $this->assertStringContainsString('phpstan analyse', $run);
        $this->assertStringContainsString('bin/phpunit', $run);
        $this->assertStringContainsString('composer audit', $run);
    }

    public function testDeployTriggersOnProductionBranchAndDispatchOnly(): void
    {
        $deploy = self::load('deploy.yml');
        $trigger = self::trigger($deploy);

        $this->assertSame(['main'], $trigger['push']['branches'] ?? null);
        $this->assertArrayHasKey('workflow_dispatch', $trigger);
        $this->assertArrayNotHasKey('pull_request', $trigger, 'Deploy darf bei PRs nicht laufen.');
        $this->assertArrayNotHasKey('workflow_run', $trigger);
    }

    public function testDeployWaitsForSuccessfulCiOfSameCommit(): void
    {
        $deploy = self::load('deploy.yml');
        $steps = $deploy['jobs']['deploy']['steps'];
        $gate = $steps[0] ?? [];

        $this->assertStringContainsString('CI', (string) ($gate['name'] ?? ''));
        $run = (string) ($gate['run'] ?? '');
        $this->assertStringContainsString('Symfony Tests', $run);
        $this->assertStringContainsString('"success"', $run);
        $this->assertStringContainsString('exit 1', $run);
    }

    public function testDeployUsesRepositorySecretsWithoutGithubEnvironment(): void
    {
        $deploy = self::load('deploy.yml');

        $this->assertArrayNotHasKey('environment', $deploy['jobs']['deploy']);
        $this->assertNotEmpty($deploy['concurrency']['group']);
        $this->assertFalse($deploy['concurrency']['cancel-in-progress']);

        $run = $this->allRunSteps($deploy['jobs']['deploy']);
        foreach (['IONOS_SSH_HOST', 'IONOS_SSH_USER', 'IONOS_SSH_PRIVATE_KEY', 'IONOS_SSH_HOST_KEY', 'APP_SECRET', 'DATABASE_URL', 'MAILER_DSN'] as $secret) {
            $this->assertStringContainsString($secret, $run);
        }
    }

    public function testNoWorkflowUsesGithubEnvironments(): void
    {
        foreach (['deploy.yml', 'maintenance.yml', 'tests.yml'] as $file) {
            $raw = (string) file_get_contents(dirname(__DIR__, 3) . '/.github/workflows/' . $file);
            $this->assertStringNotContainsString('environment:', $raw, "$file darf kein GitHub Environment verwenden.");
        }
    }

    public function testDeployWorkflowUsesSshKeyWithVerifiedHostKey(): void
    {
        $deploy = self::load('deploy.yml');
        $run = $this->allRunSteps($deploy['jobs']['deploy']);

        $this->assertStringContainsString('IONOS_SSH_PRIVATE_KEY', $run);
        $this->assertStringContainsString('IONOS_SSH_HOST_KEY', $run);
        $this->assertStringContainsString('StrictHostKeyChecking=yes', $run);
        $this->assertStringContainsString('BatchMode=yes', $run);
        $this->assertStringContainsString('sftp://', $run);
        $this->assertStringContainsString('mirror --reverse', $run);
    }

    public function testDeployWorkflowProtectsPersistentState(): void
    {
        $deploy = self::load('deploy.yml');
        $run = $this->allRunSteps($deploy['jobs']['deploy']);

        foreach (['--exclude-glob .env*', 'config/jwt/', 'public/uploads/', '--exclude var/'] as $protected) {
            $this->assertStringContainsString($protected, $run);
        }
        $this->assertStringContainsString('Deployment-Ziel', $run);
    }

    public function testDeployRunsPreflightBackupMigrationEnvHealthcheck(): void
    {
        $deploy = self::load('deploy.yml');
        $run = $this->allRunSteps($deploy['jobs']['deploy']);

        $this->assertStringContainsString('PHP-Erweiterungen', $run);
        $this->assertSame('${{ vars.IONOS_PHP_BIN || \'php\' }}', $deploy['env']['IONOS_PHP_BIN'] ?? $deploy['env']['PHP_BIN'] ?? null);
        $this->assertStringContainsString('.env.local', $run);
        $this->assertStringContainsString('app:db-backup', $run);
        $this->assertStringContainsString('doctrine:migrations:migrate', $run);
        $this->assertStringContainsString('cache:clear', $run);
        $this->assertStringContainsString('cache:warmup', $run);
        $this->assertStringContainsString('/health', $run);
        $this->assertStringContainsString('composer install --prefer-dist --no-dev', $run);
        $this->assertStringContainsString('asset-map:compile', $run);
        $this->assertStringContainsString('deployments.log', $run);
    }

    public function testDeployFailsOnMissingMandatorySecretsWithoutLeakingValues(): void
    {
        $deploy = self::load('deploy.yml');
        $steps = $deploy['jobs']['deploy']['steps'];
        $check = null;
        foreach ($steps as $step) {
            if (str_contains((string) ($step['name'] ?? ''), 'Pflicht-Konfiguration')) {
                $check = $step;
            }
        }
        $this->assertNotNull($check, 'Pflichtwert-Pruefung muss vorhanden sein.');
        $run = (string) $check['run'];
        $this->assertStringContainsString('exit 1', $run);
        $this->assertStringNotContainsString('${{ secrets.', $run);
    }

    public function testNoSecretIsPrintedInWorkflowLogs(): void
    {
        foreach (['deploy.yml', 'maintenance.yml'] as $file) {
            $content = (string) file_get_contents(dirname(__DIR__, 3) . '/.github/workflows/' . $file);
            $this->assertSame(
                0,
                preg_match_all('/echo[^"\n]*\$\{\{\s*secrets\./', $content),
                "In $file duerfen Secrets nie per echo ausgegeben werden."
            );
        }
    }

    public function testMaintenanceWorkflowSchedulesAndTasks(): void
    {
        $maintenance = self::load('maintenance.yml');

        $cron = array_map(
            static fn (array $e): string => (string) $e['cron'],
            self::trigger($maintenance)['schedule'] ?? []
        );
        $this->assertContains('*/15 * * * *', $cron);
        $this->assertContains('35 3 * * *', $cron);

        $this->assertSame('ionos-maintenance', $maintenance['concurrency']['group']);
        $this->assertFalse($maintenance['concurrency']['cancel-in-progress']);

        $jobs = array_keys($maintenance['jobs']);
        $expectedCommands = [
            'sync-calendars' => 'app:sync-calendars',
            'process-payments' => 'app:process-payments',
            'purge-tokens' => 'app:purge-tokens',
            'healthcheck' => '/health',
        ];
        foreach ($expectedCommands as $task => $command) {
            $this->assertContains($task, $jobs);
            $job = $maintenance['jobs'][$task];
            $this->assertArrayNotHasKey('environment', $job);
            $this->assertStringContainsString($command, $this->allRunSteps($job));
        }
    }

    public function testMaintenanceHealthcheckRunsEvery15Minutes(): void
    {
        $maintenance = self::load('maintenance.yml');
        $if = (string) $maintenance['jobs']['healthcheck']['if'];

        $this->assertStringContainsString("github.event.schedule == '*/15 * * * *'", $if);
    }

    public function testMaintenanceDispatchSupportsSingleTaskSelection(): void
    {
        $maintenance = self::load('maintenance.yml');
        $dispatch = self::trigger($maintenance)['workflow_dispatch'];
        $options = $dispatch['inputs']['task']['options'] ?? [];

        $this->assertSame(['all', 'sync-calendars', 'process-payments', 'purge-tokens', 'healthcheck'], $options);

        foreach (['sync-calendars', 'process-payments', 'purge-tokens', 'healthcheck'] as $task) {
            $if = (string) $maintenance['jobs'][$task]['if'];
            $this->assertStringContainsString("github.event.inputs.task == '" . $task . "'", $if);
        }
    }

    private function allRunSteps(array $job): string
    {
        $runs = [];
        foreach ($job['steps'] ?? [] as $step) {
            if (isset($step['run'])) {
                $runs[] = (string) $step['run'];
            }
        }

        return implode("\n", $runs);
    }
}
