<?php namespace Yuriy\PriceImporter\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Lovata\Shopaholic\Models\Currency;
use Lovata\Shopaholic\Models\PriceType;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Entity\Cell\StringCell;
use OpenSpout\Common\Exception\OpenSpoutException;
use Symfony\Component\Console\Helper\ProgressIndicator;
use Throwable;
use Yuriy\PriceImporter\Classes\ExcelReader;
use Yuriy\PriceImporter\Classes\ExcelRowNormalizer;
use Yuriy\PriceImporter\Classes\ProductBatchImporter;
use Yuriy\PriceImporter\Classes\ProductBatchLookup;

class ImportPrices extends Command
{
    protected $signature = 'catalog:import {file : Path to the supplier XLSX file}';

    protected $description = 'Import supplier prices and stock into Shopaholic';

    public function handle(ExcelReader $reader, ExcelRowNormalizer $normalizer, ProductBatchImporter $importer): int
    {
        $lock = @fopen(storage_path('logs/.catalog-import.lock'), 'c');
        if ($lock === false) {
            $this->error('Could not open the catalog import lock.');

            return self::FAILURE;
        }

        try {
            if (!flock($lock, LOCK_EX | LOCK_NB)) {
                $this->error('Another catalog import is running.');

                return self::FAILURE;
            }

            return $this->runImport($reader, $normalizer, $importer);
        } finally {
            fclose($lock);
        }
    }

    private function runImport(ExcelReader $reader, ExcelRowNormalizer $normalizer, ProductBatchImporter $importer): int
    {
        $file = $this->argument('file');
        $counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'errors' => 0];
        $batch = [];
        $readRows = 0;
        $progress = null;
        $this->info('Импорт начат: ' . basename($file));
        Log::info('Catalog import started.');

        try {
            if (!is_file($file) || !is_readable($file)) {
                throw new InvalidArgumentException('The supplier XLSX file is missing or unreadable.');
            }
            $priceTypeIds = $this->priceTypeIds();
            $progress = new ProgressIndicator($this->output->getOutput());
            $progress->start('Чтение XLSX и сохранение товаров...');
            foreach ($reader->rows($file) as $rowNumber => $cells) {
                $readRows++;
                $progress->advance();
                try {
                    $batch[$rowNumber] = $normalizer->normalize($cells);
                } catch (InvalidArgumentException $exception) {
                    $counts['errors']++;
                    $sku = $cells['sku'] ?? null;
                    Log::warning('Catalog import row rejected.', [
                        'row' => $rowNumber,
                        'sku' => $sku instanceof StringCell || $sku instanceof NumericCell
                            ? mb_substr((string) $sku->getValue(), 0, 255)
                            : null,
                        'reason' => $exception->getMessage(),
                    ]);
                    continue;
                }

                if (count($batch) === ProductBatchLookup::SIZE) {
                    $this->addCounts($counts, $importer->import($batch, $priceTypeIds));
                    $batch = [];
                    $progress->setMessage(sprintf(
                        'Прочитано строк: %d | Обработано товаров: %d | Ошибок: %d',
                        $readRows,
                        $counts['created'] + $counts['updated'] + $counts['unchanged'],
                        $counts['errors']
                    ));
                }
            }
            $this->addCounts($counts, $importer->import($batch, $priceTypeIds));
            $progress->finish(sprintf('Чтение завершено. Прочитано строк: %d.', $readRows));
            $progress = null;
        } catch (InvalidArgumentException $exception) {
            $progress?->finish('Импорт прерван.', '✗');
            return $this->abortImport($exception->getMessage(), $exception);
        } catch (OpenSpoutException $exception) {
            $progress?->finish('Импорт прерван.', '✗');
            return $this->abortImport('OpenSpout could not read the supplier workbook.', $exception);
        } catch (Throwable $exception) {
            $progress?->finish('Импорт прерван.', '✗');
            return $this->abortImport('Catalog import stopped due to a system error.', $exception);
        }

        Log::info('Catalog import finished.', $counts);
        $this->info(sprintf('Created: %d | Updated: %d | Unchanged: %d | Errors: %d', ...array_values($counts)));

        return $counts['errors'] === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function priceTypeIds(): array
    {
        $defaults = Currency::query()->where('active', true)->where('is_default', true)->limit(2)->get();
        if ($defaults->count() !== 1 || $defaults[0]->code !== 'RUB') {
            throw new InvalidArgumentException('RUB must be the single active default currency.');
        }

        $codes = ['opt2', 'opt3', 'rrp'];
        $types = PriceType::query()->whereIn('code', $codes)->get();
        $ids = [];
        foreach ($types as $type) {
            if (!$type->active || (int) $type->currency_id !== (int) $defaults[0]->getKey() || isset($ids[$type->code])) {
                throw new InvalidArgumentException('Each import price type must be unique, active and linked to RUB.');
            }
            $ids[$type->code] = (int) $type->getKey();
        }
        if (array_diff($codes, array_keys($ids)) !== []) {
            throw new InvalidArgumentException('Configure the opt2, opt3 and rrp price types before importing.');
        }

        return $ids;
    }

    private function addCounts(array &$counts, array $batchCounts): void
    {
        foreach ($batchCounts as $key => $count) {
            $counts[$key] += $count;
        }
    }

    private function abortImport(string $message, Throwable $exception): int
    {
        Log::error('Catalog import aborted.', ['reason' => $message, 'exception' => $exception::class]);
        $this->error($message);

        return self::FAILURE;
    }
}
