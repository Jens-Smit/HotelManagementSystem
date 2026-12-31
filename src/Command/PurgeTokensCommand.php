<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\TokenPurgeService;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:purge-tokens',
    description: 'Löscht abgelaufene Gäste-Zugangstokens und verbrauchte oder abgelaufene Admin-Einladungen',
)]
class PurgeTokensCommand extends Command
{
    public function __construct(
        private TokenPurgeService $tokenPurgeService,
        private LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        try {
            $result = $this->tokenPurgeService->purge();
        } catch (\Throwable $e) {
            $this->logger->error('Token-Bereinigung fehlgeschlagen', ['error' => $e->getMessage()]);
            $io->error('Token-Bereinigung fehlgeschlagen: ' . $e->getMessage());

            return Command::FAILURE;
        }

        $io->success(sprintf(
            '%d abgelaufene Gäste-Token(s) und %d verbrauchte/abgelaufene Einladung(en) gelöscht.',
            $result['guest_tokens'],
            $result['invitations'],
        ));

        return Command::SUCCESS;
    }
}
