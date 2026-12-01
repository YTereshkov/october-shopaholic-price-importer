<?php namespace Yuriy\PriceImporter\Classes;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Lovata\Shopaholic\Models\Product;

final class ProductBatchLookup
{
    public const SIZE = 500;

    /**
     * @param list<string> $skus
     * @return array<int, array{key: string, products: list<Product>}> Results by zero-based input position.
     */
    public function find(array $skus): array
    {
        if ($skus === []) {
            return [];
        }
        if (count($skus) > self::SIZE) {
            throw new InvalidArgumentException('A lookup batch may contain at most ' . self::SIZE . ' SKUs.');
        }

        $input = DB::query()->fromRaw(
            "JSON_TABLE(?, '$[*]' COLUMNS (sku_position FOR ORDINALITY, sku TEXT PATH '$')) AS batch_input",
            [json_encode($skus, JSON_THROW_ON_ERROR)]
        );
        $product = new Product();
        $table = $product->getTable();
        $products = $product->newQuery()->select("{$table}.*")
            ->whereIn("{$table}.code", $skus)
            ->toBase();
        $sku = 'CONVERT(incoming.sku USING utf8mb4) COLLATE utf8mb4_unicode_ci';
        $rows = DB::query()->fromSub($input, 'incoming')
            ->select('matching.*', 'incoming.sku_position')
            ->selectRaw("SHA2(WEIGHT_STRING({$sku} AS CHAR(255)), 256) AS sku_key")
            ->leftJoinSub($products, 'matching', fn ($join) => $join->whereRaw("matching.code = {$sku}"))
            ->get();

        $matches = [];
        foreach ($rows as $row) {
            $position = $row->sku_position - 1;
            $matches[$position] ??= ['key' => $row->sku_key, 'products' => []];
            unset($row->sku_position, $row->sku_key);
            if ($row->{$product->getKeyName()} !== null) {
                $matches[$position]['products'][] = $product->newFromBuilder((array) $row);
            }
        }

        return $matches;
    }
}
