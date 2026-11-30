<?php namespace Yuriy\PriceImporter\Console;

use Illuminate\Console\Command;

class ImportPrices extends Command
{
    protected $signature = 'catalog:import {file : Path to the supplier XLSX file}';

    protected $description = 'Import supplier prices and stock into Shopaholic';

    public function handle(): int
    {
        $this->error('XLSX import is not implemented yet.');

        return self::FAILURE;
    }
}
