<?php namespace Yuriy\PriceImporter\Classes;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Lovata\Shopaholic\Models\Offer;
use Lovata\Shopaholic\Models\Product;
use RuntimeException;

final class ProductImporter
{
    public function save(array $row, ?Product $product, array $priceTypeIds): string
    {
        return DB::transaction(function () use ($row, $product, $priceTypeIds): string {
            $product ??= new Product();
            $created = !$product->exists;
            if ($created) {
                $product->fill(['code' => $row['sku'], 'active' => true]);
            }
            $product->name = $row['name'];
            $productChanged = $product->isDirty();
            if ($productChanged && !$product->save()) {
                throw new RuntimeException('Shopaholic did not save the product.');
            }

            $offers = $product->offer()->where('code', $row['sku'])->limit(2)->get();
            if ($offers->count() > 1) {
                throw new InvalidArgumentException('Multiple offers match the SKU.');
            }

            $offer = $offers->first() ?? new Offer();
            $price = $row['prices']['opt1'];
            if (!$offer->exists) {
                if ($price === null) {
                    throw new InvalidArgumentException('Opt 1 is required for a new offer.');
                }
                $offer->fill([
                    'product_id' => $product->getKey(),
                    'code' => $row['sku'],
                    'name' => $row['name'],
                    'active' => true,
                ]);
            }

            if (isset($row['stockRaw'])) {
                $offer->supplier_stock_raw = $row['stockRaw'];
            }
            if (isset($row['quantity'])) {
                $offer->quantity = $row['quantity'];
            }

            $storedMainPrice = $offer->exists ? $offer->getPriceObject(null) : null;
            $storedPrice = $storedMainPrice?->getRawOriginal('price');
            $priceChanged = $price !== null && $price !== $storedPrice;
            $priceList = $this->changedPriceList($offer, $row['prices'], $priceTypeIds);
            $offerChanged = $offer->isDirty() || $priceChanged || $priceList !== [];
            if ($offerChanged) {
                if (($price ?? $storedPrice) !== null) {
                    $offer->price = $price ?? $storedPrice;
                }
                $oldPrice = $storedMainPrice?->getRawOriginal('old_price');
                if ($oldPrice !== null) {
                    $offer->old_price = $oldPrice;
                }
                if ($priceList !== []) {
                    $offer->price_list = $priceList;
                }
                if (!$offer->save()) {
                    throw new RuntimeException('Shopaholic did not save the offer.');
                }
            }

            if ($created) {
                return 'created';
            }

            return $productChanged || $offerChanged ? 'updated' : 'unchanged';
        });
    }

    private function changedPriceList(Offer $offer, array $prices, array $priceTypeIds): array
    {
        $changed = [];
        foreach (['opt2', 'opt3', 'rrp'] as $code) {
            $price = $prices[$code] ?? null;
            if ($price === null) {
                continue;
            }

            $typeId = $priceTypeIds[$code] ?? null;
            if (!is_int($typeId) || $typeId <= 0) {
                throw new RuntimeException("Price type {$code} is not configured.");
            }

            $storedPrice = $offer->exists ? $offer->getPriceObject($typeId) : null;
            if ($price !== $storedPrice?->getRawOriginal('price')) {
                $changed[$typeId] = [
                    'price' => $price,
                    'old_price' => $storedPrice?->getRawOriginal('old_price'),
                ];
            }
        }

        return $changed;
    }
}
