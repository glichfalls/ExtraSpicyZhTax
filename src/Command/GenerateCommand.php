<?php

declare(strict_types=1);

namespace App\Command;

use App\Importer\ImporterFactory;
use App\Model\Enum\Canton;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:generate',
    description: 'Generate an eCH-0196 e-Steuerauszug PDF from broker XLSX exports',
)]
class GenerateCommand extends Command
{
    public function __construct(
        private readonly ImporterFactory $importerFactory,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('input', InputArgument::REQUIRED, 'Path to the broker XLSX file')
            ->addOption('broker', 'b', InputOption::VALUE_REQUIRED, 'Broker type (ibkr, swissquote, degiro, schwab)')
            ->addOption('tax-year', 'y', InputOption::VALUE_REQUIRED, 'Tax year (e.g. 2025)')
            ->addOption('canton', 'c', InputOption::VALUE_OPTIONAL, 'Canton abbreviation', 'ZH')
            ->addOption('output', 'o', InputOption::VALUE_OPTIONAL, 'Output PDF path', null)
            ->addOption('kursliste', 'k', InputOption::VALUE_OPTIONAL, 'Path to ICTax Kursliste XML or SQLite file')
            ->addOption('xml-only', null, InputOption::VALUE_NONE, 'Output only eCH-0196 XML (no PDF)')
            ->addOption('client-number', null, InputOption::VALUE_REQUIRED, 'Client/account number')
            ->addOption('first-name', null, InputOption::VALUE_OPTIONAL, 'Taxpayer first name')
            ->addOption('last-name', null, InputOption::VALUE_OPTIONAL, 'Taxpayer last name')
        ;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $inputPath = $input->getArgument('input');
        $broker = $input->getOption('broker');
        $taxYear = (int) $input->getOption('tax-year');
        $canton = $input->getOption('canton');

        if (!file_exists($inputPath)) {
            $io->error(sprintf('Input file not found: %s', $inputPath));
            return Command::FAILURE;
        }

        if (!$broker) {
            $io->error('Broker type is required. Use --broker=ibkr|swissquote|degiro|schwab');
            return Command::FAILURE;
        }

        if (!$taxYear) {
            $io->error('Tax year is required. Use --tax-year=2025');
            return Command::FAILURE;
        }

        $io->title('ExtraSpicyZhTax - e-Steuerauszug Generator');
        $io->table(
            ['Setting', 'Value'],
            [
                ['Input file', $inputPath],
                ['Broker', $broker],
                ['Tax year', (string) $taxYear],
                ['Canton', $canton],
            ]
        );

        // 1. Parse broker export
        $io->section('Importing broker data');
        try {
            $importer = $this->importerFactory->create($broker);
        } catch (\InvalidArgumentException $e) {
            $io->error($e->getMessage());
            return Command::FAILURE;
        }

        $statement = $importer->import($inputPath, $taxYear);
        $statement->canton = Canton::from($canton);

        // Override client info if provided
        if ($input->getOption('client-number')) {
            $statement->clients[0]->clientNumber = $input->getOption('client-number');
        }
        if ($input->getOption('first-name')) {
            $statement->clients[0]->firstName = $input->getOption('first-name');
        }
        if ($input->getOption('last-name')) {
            $statement->clients[0]->lastName = $input->getOption('last-name');
        }

        // Print summary
        $totalSecurities = 0;
        $totalPayments = 0;
        $totalTrades = 0;
        foreach ($statement->depots as $depot) {
            $totalSecurities += count($depot->securities);
            foreach ($depot->securities as $security) {
                $totalPayments += count($security->payments);
                $totalTrades += count($security->stocks);
            }
        }

        $io->success(sprintf(
            'Imported: %d securities, %d dividends, %d trades, %d cash accounts',
            $totalSecurities,
            $totalPayments,
            $totalTrades,
            count($statement->bankAccounts),
        ));

        $io->table(
            ['#', 'Security', 'ISIN', 'Category', 'Currency', 'Qty', 'Dividends', 'Trades'],
            array_map(function ($security) {
                return [
                    $security->positionId,
                    $security->securityName,
                    $security->isin ?? '-',
                    $security->securityCategory->value,
                    $security->currency,
                    $security->taxValue?->quantity ?? '-',
                    count($security->payments),
                    count($security->stocks),
                ];
            }, $statement->depots[0]->securities ?? []),
        );

        // TODO: Next pipeline steps
        // 2. Enrich with Kursliste data (official prices, exchange rates, DA-1 rates)
        // 3. Calculate totals (withholding tax, revenue classification)
        // 4. Generate eCH-0196 XML
        // 5. Generate PDF with barcodes (or XML-only output)

        $io->warning('Import complete. XML/PDF generation not yet implemented.');

        return Command::SUCCESS;
    }
}
