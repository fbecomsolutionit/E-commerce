<?php

namespace App\Domain\Accounts;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;

/** What one unit costs the shop today, in poisha (null = the owner has not entered it). */
final class ItemCost
{
    public static function of(Product $product, ?ProductVariant $variant = null): ?int
    {
        $own = $variant?->cost_price ?? $product->cost_price;
        if ($own !== null || ! $product->isBundle()) {
            return $own;
        }
        // A bundle without its own cost: the cost of everything in it, if all of it is known.
        $sum = 0;
        foreach ($product->bundleItems as $item) {
            $cost = $item->componentVariant?->cost_price ?? $item->component?->cost_price;
            if ($cost === null) {
                return null;
            }
            $sum += $cost * $item->quantity;
        }

        return $sum ?: null;
    }
}
