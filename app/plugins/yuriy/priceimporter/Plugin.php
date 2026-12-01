<?php namespace Yuriy\PriceImporter;

use System\Classes\PluginBase;
use Yuriy\PriceImporter\Console\ImportPrices;

class Plugin extends PluginBase
{
    public $require = ['Lovata.Shopaholic'];

    public function register(): void
    {
        $this->registerConsoleCommand('catalog:import', ImportPrices::class);
    }

    public function registerSchedule($schedule): void
    {
        $schedule->command('catalog:import', ['/var/www/import/supplier.xlsx'])
            ->dailyAt('03:00')
            ->timezone('Europe/Moscow')
            ->withoutOverlapping();
    }

    public function pluginDetails()
    {
        return [
            'name' => 'Price Importer',
            'description' => 'Imports supplier price lists into Shopaholic.',
            'author' => 'Yuriy',
            'icon' => 'icon-upload',
        ];
    }
}
