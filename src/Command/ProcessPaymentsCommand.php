<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\PaymentService;
use App\Service\TemplateService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:process-payments',
    description: 'Verarbeitet fällige Anzahlungen: Zahlungserinnerung mit Löschfrist und automatische Storno bei Nichtzahlung',
)]
class ProcessPaymentsCommand extends Command
{
    public function __construct(
        private PaymentService $paymentService,
        private TemplateService $templateService,
        private ?LockFactory $lockFactory = null,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $io->title('Anzahlungen: Erinnerungen und Stornierungen');

        $lock = $this->lockFactory?->createLock('app-maintenance-process-payments', 600);
        if ($lock !== null && !$lock->acquire()) {
            $io->note('Ein anderer Lauf ist bereits aktiv - nichts zu tun.');
            return Command::SUCCESS;
        }

        try {
            $this->templateService->ensureDefaults();

            $result = $this->paymentService->processDueDeposits();

            $io->text(sprintf(
                '%d Erinnerung(en) versendet, %d Buchung(en) storniert, %d Fehler.',
                $result['reminders'],
                $result['cancellations'],
                $result['errors'],
            ));

            return $result['errors'] > 0 ? Command::FAILURE : Command::SUCCESS;
        } finally {
            $lock?->release();
        }
    }
}
