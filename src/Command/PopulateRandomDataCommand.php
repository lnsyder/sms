<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\SmsServiceInterface;
use Exception;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\ProgressBar;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:populate-random-data',
    description: 'Truncate and populate logs_sms table with random data',
)]
final class PopulateRandomDataCommand extends Command
{
    public function __construct(private readonly SmsServiceInterface $smsService)
    {
        parent::__construct();
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Populating logs_sms table with random data');

        $progressBar = null;
        $currentStatus = null;

        try {
            $result = $this->smsService->populateRandomData(
                function (int $current, int $total, int $status) use ($io, $output, &$progressBar, &$currentStatus): void {
                    if ($currentStatus !== $status) {
                        if ($progressBar instanceof ProgressBar) {
                            $progressBar->finish();
                            $output->writeln('');
                        }
                        $currentStatus = $status;
                        $io->section(\sprintf('Inserting %s rows with status=%d...', \number_format($total), $status));
                        $progressBar = new ProgressBar($output, $total);
                        $progressBar->start();
                    }

                    if ($progressBar instanceof ProgressBar) {
                        $progressBar->setProgress($current);
                    }
                },
            );

            if ($progressBar instanceof ProgressBar) {
                $progressBar->finish();
                $output->writeln('');
            }

            $io->success("All data populated! Total time: {$result['elapsed']}s");

            return Command::SUCCESS;
        } catch (Exception $e) {
            $io->error('Error: '.$e->getMessage());

            return Command::FAILURE;
        }
    }
}
