<?php namespace Yuriy\PriceImporter\Classes;

use Generator;
use InvalidArgumentException;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;

final class ExcelReader
{
    private const HEADER_SEARCH_ROWS = 30;

    private const COLUMNS = [
        'sku' => 'Артикул',
        'name' => 'Номенклатура',
        'stock' => 'Остаток, шт.',
        'opt1' => 'Цена Опт 1, руб.',
        'opt2' => 'Цена Опт 2, руб.',
        'opt3' => 'Цена Опт 3, руб.',
        'rrp' => 'Цена РРЦ, руб.',
    ];

    public function rows(string $path): Generator
    {
        $reader = new Reader(new Options(
            SHOULD_PRESERVE_EMPTY_ROWS: true,
            SHOULD_LOAD_MERGE_CELLS: true,
        ));
        $reader->open($path);

        try {
            foreach ($reader->getSheetIterator() as $sheet) {
                $columnIndexes = null;
                $sectionRows = [];
                $closestColumns = [];
                $closestDuplicates = [];
                $closestRow = null;

                foreach ($sheet->getRowIterator() as $number => $row) {
                    if ($columnIndexes === null) {
                        if ($number > self::HEADER_SEARCH_ROWS) {
                            break;
                        }

                        [$columns, $duplicates] = $this->matchHeaders($row);
                        if (count($columns) > count($closestColumns)) {
                            $closestColumns = $columns;
                            $closestDuplicates = $duplicates;
                            $closestRow = $number;
                        }
                        if (count($columns) !== count(self::COLUMNS)) {
                            continue;
                        }
                        if ($duplicates !== []) {
                            throw new InvalidArgumentException(
                                "Duplicate XLSX headers in row {$number}: " . implode(', ', $duplicates)
                            );
                        }

                        $columnIndexes = $columns;
                        $sectionRows = $this->sectionRows($sheet->getMergeCells(), $columns);
                        continue;
                    }

                    if (isset($sectionRows[$number]) || $row->isEmpty()) {
                        continue;
                    }

                    $cells = [];
                    foreach ($columnIndexes as $field => $index) {
                        $cells[$field] = $row->cells[$index] ?? null;
                    }

                    yield $number => $cells;
                }

                if ($columnIndexes !== null) {
                    return;
                }
                break;
            }

            $message = 'XLSX header not found in the first ' . self::HEADER_SEARCH_ROWS . ' rows of the first worksheet.';
            if ($closestRow !== null) {
                $missing = array_values(array_diff_key(self::COLUMNS, $closestColumns));
                $message .= " Closest match in row {$closestRow}; missing: " . implode(', ', $missing) . '.';
                if ($closestDuplicates !== []) {
                    $message .= ' Duplicates: ' . implode(', ', $closestDuplicates) . '.';
                }
            }
            throw new InvalidArgumentException($message);
        } finally {
            $reader->close();
        }
    }

    private function matchHeaders(Row $row): array
    {
        $expected = [];
        foreach (self::COLUMNS as $field => $label) {
            $expected[$this->normalizeHeader($label)] = $field;
        }

        $columns = [];
        $duplicates = [];
        foreach ($row->cells as $index => $cell) {
            $value = $cell?->getValue();
            if (!is_string($value)) {
                continue;
            }

            $field = $expected[$this->normalizeHeader($value)] ?? null;
            if ($field === null) {
                continue;
            }
            if (isset($columns[$field])) {
                $duplicates[] = self::COLUMNS[$field];
            } else {
                $columns[$field] = $index;
            }
        }

        return [$columns, $duplicates];
    }

    private function normalizeHeader(string $value): string
    {
        return mb_strtolower(trim(preg_replace('/[\p{Z}\s]+/u', ' ', $value) ?? ''));
    }

    private function sectionRows(array $ranges, array $columns): array
    {
        $rows = [];
        $first = min($columns['sku'], $columns['name']);
        $last = max($columns['sku'], $columns['name']);

        foreach ($ranges as $range) {
            if (!preg_match('/^([A-Z]+)(\d+):([A-Z]+)(\d+)$/iD', $range, $matches)) {
                continue;
            }
            if ($this->columnIndex($matches[1]) <= $first && $this->columnIndex($matches[3]) >= $last) {
                $rows[(int) $matches[2]] = true;
            }
        }

        return $rows;
    }

    private function columnIndex(string $letters): int
    {
        $index = 0;
        foreach (str_split(strtoupper($letters)) as $letter) {
            $index = $index * 26 + ord($letter) - ord('A') + 1;
        }

        return $index - 1;
    }
}
