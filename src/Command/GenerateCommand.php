<?php

declare(strict_types=1);

namespace App\Command;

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

        // TODO: Pipeline steps
        // 1. Parse XLSX via broker-specific importer
        // 2. Enrich with Kursliste data (official prices, exchange rates, DA-1 rates)
        // 3. Calculate totals (withholding tax, revenue classification)
        // 4. Generate eCH-0196 XML
        // 5. Generate PDF with barcodes (or XML-only output)

        $io->warning('Generation pipeline not yet implemented. Project structure is ready.');

        return Command::SUCCESS;
    }
}
