<?php namespace Yuriy\PriceImporter\Classes;

use InvalidArgumentException;
use OpenSpout\Common\Entity\Cell\ErrorCell;
use OpenSpout\Common\Entity\Cell\FormulaCell;

final class ExcelRowNormalizer
{
    public function normalize(array $cells): array
    {
        $values = [];
        foreach ($cells as $field => $cell) {
            if ($cell instanceof ErrorCell) {
                throw new InvalidArgumentException("$field contains an Excel error.");
            }
            if ($cell instanceof FormulaCell) {
                if (!in_array($field, ['stock', 'opt1', 'opt2', 'opt3', 'rrp'], true)) {
                    throw new InvalidArgumentException("$field must not contain a formula.");
                }

                $computed = $cell->getComputedValue();
                if ((!is_int($computed) && !is_float($computed)) || !is_finite((float) $computed)) {
                    throw new InvalidArgumentException("$field formula has no valid cached numeric result.");
                }
                if ($field === 'stock' && ($computed < 0 || floor((float) $computed) !== (float) $computed || $computed > 2_147_483_647)) {
                    throw new InvalidArgumentException('stock formula must return a non-negative whole number within Offer.quantity range.');
                }

                $values[$field] = $computed;
                continue;
            }
            $values[$field] = $cell?->getValue();
        }

        $sku = $values['sku'] ?? null;
        if (is_int($sku)) {
            $sku = (string) $sku;
        } elseif (is_float($sku) && is_finite($sku) && floor($sku) === $sku) {
            $sku = sprintf('%.0F', $sku);
        }
        $sku = $this->requiredText($sku, 'sku');
        $name = $this->requiredText($values['name'] ?? null, 'name');
        [$stockRaw, $quantity] = $this->normalizeStock($values['stock'] ?? null);

        $prices = [];
        foreach (['opt1', 'opt2', 'opt3', 'rrp'] as $field) {
            $prices[$field] = $this->normalizePrice($values[$field] ?? null, $field);
        }

        return compact('sku', 'name', 'stockRaw', 'quantity', 'prices');
    }

    private function requiredText(mixed $value, string $field): string
    {
        if (!is_string($value) || trim($value) === '' || mb_strlen(trim($value)) > 255) {
            throw new InvalidArgumentException("$field must contain 1 to 255 characters.");
        }

        return trim($value);
    }

    private function normalizeStock(mixed $value): array
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return [null, null];
        }
        if (!is_string($value) && !is_int($value) && !is_float($value)) {
            throw new InvalidArgumentException('stock must be text or a number.');
        }

        $raw = (string) $value;
        if (mb_strlen($raw) > 255) {
            throw new InvalidArgumentException('stock exceeds 255 characters.');
        }

        $digits = trim($raw);
        if (!ctype_digit($digits)) {
            return [$raw, null];
        }

        $quantity = filter_var(ltrim($digits, '0') ?: '0', FILTER_VALIDATE_INT, [
            'options' => ['max_range' => 2_147_483_647],
        ]);
        if ($quantity === false) {
            throw new InvalidArgumentException('stock exceeds the range of Offer.quantity.');
        }

        return [$raw, $quantity];
    }

    private function normalizePrice(mixed $value, string $field): ?string
    {
        if (is_string($value)) {
            $value = trim($value);
            if ($value === '') {
                return null;
            }
            if (!preg_match('/^[0-9]+(?:[.,][0-9]+)?$/D', $value)) {
                throw new InvalidArgumentException("$field must be a non-negative number.");
            }
            $value = (float) str_replace(',', '.', $value);
        }
        if ($value === null) {
            return null;
        }
        if ((!is_int($value) && !is_float($value)) || !is_finite($value) || $value < 0) {
            throw new InvalidArgumentException("$field must be a non-negative number.");
        }

        $price = number_format($value, 2, '.', '');
        if (strlen($price) > 16) {
            throw new InvalidArgumentException("$field exceeds DECIMAL(15,2).");
        }

        return $price;
    }
}
