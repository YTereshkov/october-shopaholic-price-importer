<?php namespace Yuriy\PriceImporter\Classes;

use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use October\Rain\Exception\ValidationException;

final class ProductBatchImporter
{
    private array $seen = [];

    public function __construct(
        private readonly ProductBatchLookup $lookup,
        private readonly ProductImporter $writer,
    ) {
    }

    /** @param array<int, array> $rows Normalized rows keyed by XLSX row number. */
    public function import(array $rows, array $priceTypeIds): array
    {
        $counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'errors' => 0];
        $matches = $this->lookup->find(array_column($rows, 'sku'));
        foreach (array_keys($rows) as $position => $rowNumber) {
            $row = $rows[$rowNumber];
            $match = $matches[$position];
            try {
                if (isset($this->seen[$match['key']])) {
                    throw new InvalidArgumentException("SKU already appeared on row {$this->seen[$match['key']]}.");
                }
                $this->seen[$match['key']] = $rowNumber;
                if (count($match['products']) > 1) {
                    throw new InvalidArgumentException('Multiple products match the SKU.');
                }
                $status = $this->writer->save($row, $match['products'][0] ?? null, $priceTypeIds);
                $counts[$status]++;
            } catch (InvalidArgumentException | ValidationException $exception) {
                $counts['errors']++;
                Log::warning('Catalog import row rejected.', [
                    'row' => $rowNumber,
                    'sku' => $row['sku'],
                    'reason' => $exception instanceof ValidationException
                        ? 'Shopaholic validation failed.'
                        : $exception->getMessage(),
                ]);
            }
        }

        return $counts;
    }
}
