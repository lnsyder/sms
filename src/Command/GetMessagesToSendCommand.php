<?php

declare(strict_types=1);

namespace App\Command;

use App\Service\SmsServiceInterface;
use Exception;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:get-messages-to-send',
    description: 'Retrieve and mark SMS messages ready to be sent',
)]
final class GetMessagesToSendCommand extends Command
{
    private const int MESSAGE_TRUNCATE_LENGTH = 50;

    public function __construct(private readonly SmsServiceInterface $smsService)
    {
        parent::__construct();
    }

    #[Override]
    protected function configure(): void
    {
        $this->addOption(
            'explain',
            null,
            InputOption::VALUE_NONE,
            'Show EXPLAIN output for the query without sending any messages',
        );
    }

    #[Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Getting SMS Messages to Send');

        try {
            return $input->getOption('explain')
                ? $this->handleExplain($io)
                : $this->handleSend($io);
        } catch (Exception $e) {
            $io->error('Error: '.$e->getMessage());

            return Command::FAILURE;
        }
    }

    private function handleExplain(SymfonyStyle $io): int
    {
        $result = $this->smsService->explainPendingQuery();

        if ([] === $result['validTimezones']) {
            $io->warning('No timezones are currently within the 9 AM - 11 PM sending window.');

            return Command::SUCCESS;
        }

        $io->section('EXPLAIN Output');
        $io->comment('Valid timezones: '.\implode(', ', $result['validTimezones']));

        if ([] === $result['explain']) {
            $io->warning('No EXPLAIN data returned.');

            return Command::SUCCESS;
        }

        $io->table(
            \array_keys($result['explain'][0]),
            $result['explain'],
        );

        return Command::SUCCESS;
    }

    private function handleSend(SymfonyStyle $io): int
    {
        $result = $this->smsService->getMessagesToSend();

        if ([] === $result['validTimezones']) {
            $io->warning('No timezones are currently within the 9 AM - 11 PM sending window.');

            return Command::SUCCESS;
        }

        $io->comment('Valid timezones for current time: '.\implode(', ', $result['validTimezones']));

        $rows = $result['rows'];

        if ([] === $rows) {
            $io->warning('No messages found to send.');

            return Command::SUCCESS;
        }

        $count = \count($rows);
        $io->section("Messages to Send ({$count} rows)");
        $io->table(
            ['ID', 'Phone', 'Message', 'Priority', 'Provider', 'TimeZone', 'Send After', 'Created At'],
            \array_map($this->formatRow(...), $rows),
        );

        $io->success("{$count} messages marked as sent.");

        return Command::SUCCESS;
    }

    /**
     * @phpstan-param array<string, mixed> $row
     *
     * @phpstan-return list<mixed>
     */
    private function formatRow(array $row): array
    {
        $message = \is_string($row['message']) ? $row['message'] : '';

        return [
            $row['id'],
            $row['phone'],
            \strlen($message) > self::MESSAGE_TRUNCATE_LENGTH
                ? \substr($message, 0, self::MESSAGE_TRUNCATE_LENGTH).'...'
                : $message,
            $row['priority'],
            $row['provider'],
            $row['time_zone'],
            $row['send_after'],
            $row['created_at'],
        ];
    }
}
